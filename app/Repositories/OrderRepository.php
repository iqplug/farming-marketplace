<?php

namespace IqpBox\Repositories;

final class OrderRepository
{
    public function createFromCart(int $buyerId, array $shipping, string $gateway = 'manual'): array
    {
        $items = \DB::fetchAll(
            'SELECT c.qty, p.id AS product_id, p.name, p.price, p.unit, p.image, p.seller_id, p.stock
             FROM cart c
             JOIN products p ON p.id = c.product_id
             WHERE c.user_id = ? AND p.status = "active"',
            [$buyerId]
        );

        if (empty($items)) {
            throw new \InvalidArgumentException('Your cart is empty.');
        }

        $subtotal = 0.0;
        foreach ($items as $item) {
            if ((int)$item['qty'] > (int)$item['stock']) {
                throw new \InvalidArgumentException('Insufficient stock for ' . $item['name']);
            }
            $subtotal += (float)$item['price'] * (int)$item['qty'];
        }

        // v15.0 IQP Rider: the fee for each seller the buyer chose, worked out here from the pickup point and the
        // buyer's location (the page's quote is never trusted). Sellers without a pickup point simply get no rider.
        $riderPlan = \IqpBox\Services\RiderService::planForOrder(
            array_values(array_unique(array_map(fn($i) => (int)$i['seller_id'], $items))),
            array_map('intval', (array)($shipping['rider_sellers'] ?? [])), $shipping['drop_lat'] ?? null, $shipping['drop_lng'] ?? null,
            array_map(fn($l) => \IqpBox\Services\RiderService::loadKg($l), array_reduce($items, function ($a, $i) { $a[(int)$i['seller_id']][] = $i; return $a; }, [])));
        $shippingCost = $riderPlan['fee'];
        // v15.4: buyers pay the listed price; IQP's 1% commission is taken from the seller's share at release (EscrowService)
        $total = $subtotal + $shippingCost;
        $orderRef = generateOrderRef();

        \DB::conn()->beginTransaction();
        try {
            \DB::run(
                'INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status,shipping_name,shipping_email,shipping_phone,shipping_addr,notes)
                 VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                [
                    $orderRef,
                    $buyerId,
                    $subtotal,
                    $shippingCost,
                    $total,
                    'pending',   // becomes 'processing' when PaymentVerifyService settles the payment
                    'unpaid', // SECURITY: an order is only ever marked paid by PaymentVerifyService after money is verified/debited
                    sanitize($shipping['name'] ?? ''),
                    sanitize($shipping['email'] ?? ''),
                    sanitize($shipping['phone'] ?? ''),
                    sanitize($shipping['address'] ?? ''),
                    sanitize($shipping['notes'] ?? ''),
                ]
            );
            $orderId = (int)\DB::conn()->lastInsertId();
            if (is_numeric($shipping['drop_lat'] ?? null) && is_numeric($shipping['drop_lng'] ?? null) && abs((float)$shipping['drop_lat']) <= 90 && abs((float)$shipping['drop_lng']) <= 180) {
                \DB::run('UPDATE orders SET drop_lat=?, drop_lng=? WHERE id=?', [round((float)$shipping['drop_lat'], 6), round((float)$shipping['drop_lng'], 6), $orderId]);
            }
            \IqpBox\Services\RiderService::createJobs($orderId, $riderPlan);
            // v15.2: sellers the buyer will collect from themselves (never the same seller as a rider job)
            if (dbTableExists('self_pickups')) \IqpBox\Services\SelfPickupService::createForOrder($orderId, $buyerId,
                array_values(array_unique(array_map(fn($i) => (int)$i['seller_id'], $items))), (array)($shipping['pickup_sellers'] ?? []), array_column($riderPlan['jobs'], 'seller_id'));

            foreach ($items as $item) {
                $qty = (int)$item['qty'];
                $lineTotal = (float)$item['price'] * $qty;
                \DB::run(
                    'INSERT INTO order_items (order_id,product_id,seller_id,product_name,product_image,unit,price,qty,subtotal)
                     VALUES (?,?,?,?,?,?,?,?,?)',
                    [
                        $orderId,
                        (int)$item['product_id'],
                        (int)$item['seller_id'],
                        $item['name'],
                        $item['image'],
                        $item['unit'],
                        $item['price'],
                        $qty,
                        $lineTotal,
                    ]
                );
                // Atomic, race-safe stock decrement: fails (and rolls the whole order back) if another buyer took the stock first
                if (\DB::run('UPDATE products SET stock = stock - ? WHERE id=? AND stock >= ?', [$qty, (int)$item['product_id'], $qty]) !== 1) {
                    throw new \InvalidArgumentException('Insufficient stock for ' . $item['name']);
                }
            }

            \DB::run('DELETE FROM cart WHERE user_id=?', [$buyerId]);

            if (dbTableExists('order_events')) {
                \DB::run(
                    'INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)',
                    [$orderId, $buyerId, 'order_created', null, 'processing', json_encode(['gateway' => $gateway])]
                );
            }

            \DB::conn()->commit();
        } catch (\Throwable $e) {
            \DB::conn()->rollBack();
            throw $e;
        }

        return [
            'order_id' => $orderId,
            'order_ref' => $orderRef,
            'total' => $total,
            'delivery_fee' => $shippingCost,
            'payment_status' => 'unpaid',
            'payment_required' => true,
            'gateway' => $gateway,
        ];
    }
    public function listForUser(int $userId, bool $isAdmin, string $role, int $limit = 50): array
    {
        if ($isAdmin) {
            return \DB::fetchAll(
                'SELECT o.*, u.name AS buyer_name
                 FROM orders o
                 LEFT JOIN users u ON u.id = o.buyer_id
                 ORDER BY o.created_at DESC
                 LIMIT ?',
                [$limit]
            );
        }

        if (in_array($role, ['farmer', 'wholesaler'], true)) {
            // Security audit (December 2026): a seller's list carries their own part of each order (total and first
            // item), not the whole order, which can include other sellers' lines.
            return \DB::fetchAll(
                'SELECT o.*, u.name AS buyer_name, s.seller_total, s.seller_first_item
                 FROM orders o
                 JOIN (SELECT order_id, SUM(subtotal) AS seller_total, MIN(id) AS seller_first_item
                       FROM order_items WHERE seller_id = ? GROUP BY order_id) s ON s.order_id = o.id
                 LEFT JOIN users u ON u.id = o.buyer_id
                 ORDER BY o.created_at DESC
                 LIMIT ?',
                [$userId, $limit]
            );
        }

        return \DB::fetchAll(
            'SELECT o.*, u.name AS buyer_name
             FROM orders o
             LEFT JOIN users u ON u.id = o.buyer_id
             WHERE o.buyer_id = ?
             ORDER BY o.created_at DESC
             LIMIT ?',
            [$userId, $limit]
        );
    }

    public function findByRefForUser(string $ref, int $userId, bool $isAdmin, string $role): ?array
    {
        $order = getOrderByRef($ref);
        if (!$order) {
            return null;
        }
        if ($isAdmin || (int)$order['buyer_id'] === $userId) {
            return $order;
        }
        if (in_array($role, ['farmer', 'wholesaler'], true)) {
            $seller = \DB::fetch('SELECT 1 FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [(int)$order['id'], $userId]);
            if ($seller) {
                return $order;
            }
        }
        return null;
    }
}
