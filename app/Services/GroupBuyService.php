<?php

namespace IqpBox\Services;

/**
 * Group buying (v12 Next phase). A seller offers a lower price if buyers together pledge a target quantity by a
 * deadline. Pledging costs nothing. When the group closes (deadline, or early by the seller once the target is met):
 *  - target met: each buyer gets a normal unpaid order at the group price (stock reserved), paid through the usual
 *    escrow checkout; unpaid orders expire like any other;
 *  - target missed: nothing happens to anyone's money; buyers are told.
 * Closing is done by cron/reconcile_payments.php (every 10 minutes) via closeDue().
 */
final class GroupBuyService
{
    public static function create(int $sellerId, int $productId, float $groupPrice, int $target, int $minPledge, string $deadline): int
    {
        $p = \DB::fetch('SELECT id, price, stock, name FROM products WHERE id=? AND seller_id=? AND status="active"', [$productId, $sellerId]);
        if (!$p) throw new \DomainException('Choose one of your live listings.');
        if (\DB::fetch("SELECT id FROM group_buys WHERE product_id=? AND status='open'", [$productId])) throw new \DomainException('This product already has an open group buy.');
        $groupPrice = round($groupPrice, 2);
        if ($groupPrice <= 0 || $groupPrice >= (float)$p['price']) throw new \DomainException('The group price must be below your normal price (₦' . number_format((float)$p['price']) . ').');
        if ($minPledge < 1) throw new \DomainException('The smallest pledge must be at least 1.');
        if ($target < $minPledge * 2) throw new \DomainException('The target must be at least twice the smallest pledge, so it takes a group.');
        if ($target > (int)$p['stock']) throw new \DomainException('You only have ' . (int)$p['stock'] . ' in stock; lower the target or add stock.');
        $d = strtotime($deadline);
        if (!$d || $d < time() + 3600 || $d > time() + 30 * 86400) throw new \DomainException('The deadline must be between 1 hour and 30 days from now.');
        return (int)\DB::insert('INSERT INTO group_buys (product_id, seller_id, group_price, target_qty, min_pledge, deadline) VALUES (?,?,?,?,?,?)',
            [$productId, $sellerId, $groupPrice, $target, $minPledge, date('Y-m-d H:i:s', $d)]);
    }

    public static function pledge(int $buyerId, int $id, int $qty): void
    {
        $g = self::open($id);
        if ((int)$g['seller_id'] === $buyerId) throw new \DomainException('You cannot pledge on your own group buy.');
        if ($qty < (int)$g['min_pledge']) throw new \DomainException('The smallest pledge is ' . (int)$g['min_pledge'] . '.');
        if ($qty > (int)$g['target_qty']) throw new \DomainException('That is more than the whole group target.');
        \DB::run("INSERT INTO group_buy_pledges (group_buy_id, buyer_id, qty, status) VALUES (?,?,?,'pledged')
                  ON DUPLICATE KEY UPDATE qty=VALUES(qty), status='pledged'", [$id, $buyerId, $qty]);
    }

    public static function withdraw(int $buyerId, int $id): void
    {
        self::open($id);
        \DB::run("UPDATE group_buy_pledges SET status='withdrawn' WHERE group_buy_id=? AND buyer_id=? AND status='pledged'", [$id, $buyerId]);
    }

    /** The open group buy on a product, with progress and (when signed in) this buyer's pledge. */
    public static function forProduct(int $productId, ?int $buyerId): ?array
    {
        $g = \DB::fetch("SELECT id, group_price, target_qty, min_pledge, deadline, seller_id FROM group_buys WHERE product_id=? AND status='open' AND deadline > NOW()", [$productId]);
        if (!$g) return null;
        $s = \DB::fetch("SELECT COALESCE(SUM(qty),0) q, COUNT(*) n FROM group_buy_pledges WHERE group_buy_id=? AND status='pledged'", [$g['id']]);
        $mine = $buyerId ? \DB::fetch("SELECT qty FROM group_buy_pledges WHERE group_buy_id=? AND buyer_id=? AND status='pledged'", [$g['id'], $buyerId]) : null;
        return ['id' => (int)$g['id'], 'group_price' => (float)$g['group_price'], 'target' => (float)$g['target_qty'], 'min_pledge' => (float)$g['min_pledge'],
            'deadline' => $g['deadline'], 'pledged' => (float)$s['q'], 'buyers' => (int)$s['n'], 'my_pledge' => $mine ? (float)$mine['qty'] : null,
            'is_seller' => $buyerId !== null && (int)$g['seller_id'] === $buyerId];
    }

    public static function forSeller(int $sellerId): array
    {
        return \DB::fetchAll("SELECT g.id, g.group_price, g.target_qty, g.min_pledge, g.deadline, g.status, p.name AS product, p.price AS normal_price,
                                     (SELECT COALESCE(SUM(qty),0) FROM group_buy_pledges x WHERE x.group_buy_id=g.id AND x.status IN ('pledged','ordered')) AS pledged,
                                     (SELECT COUNT(*) FROM group_buy_pledges x WHERE x.group_buy_id=g.id AND x.status IN ('pledged','ordered')) AS buyers
                              FROM group_buys g JOIN products p ON p.id=g.product_id WHERE g.seller_id=? ORDER BY g.id DESC LIMIT 50", [$sellerId]);
    }

    /** The seller closes early once the target is met. */
    public static function closeNow(int $sellerId, int $id): array
    {
        $g = \DB::fetch("SELECT * FROM group_buys WHERE id=? AND seller_id=? AND status='open'", [$id, $sellerId]);
        if (!$g) throw new \DomainException('Open group buy not found.');
        $q = (float)\DB::fetch("SELECT COALESCE(SUM(qty),0) q FROM group_buy_pledges WHERE group_buy_id=? AND status='pledged'", [$id])['q'];
        if ($q < (float)$g['target_qty']) throw new \DomainException('The target is not reached yet (' . (int)$q . ' of ' . (int)$g['target_qty'] . ').');
        return self::close($g);
    }

    /** Close every group buy past its deadline (cron). */
    public static function closeDue(): array
    {
        $n = ['succeeded' => 0, 'failed' => 0, 'skipped' => 0, 'orders' => 0];
        foreach (\DB::fetchAll("SELECT * FROM group_buys WHERE status='open' AND deadline <= NOW() ORDER BY id LIMIT 50") as $g) {
            $r = self::close($g); $n[$r['status']]++; $n['orders'] += $r['orders'];
        }
        return $n;
    }

    private static function close(array $g): array
    {
        $id = (int)$g['id'];
        // claim it, so two runs never close the same group twice
        if (\DB::run("UPDATE group_buys SET status='closing' WHERE id=? AND status='open'", [$id]) !== 1) return ['status' => 'skipped', 'orders' => 0];
        $pledges = \DB::fetchAll("SELECT * FROM group_buy_pledges WHERE group_buy_id=? AND status='pledged' ORDER BY id", [$id]);
        $total = array_sum(array_map(fn($p) => (float)$p['qty'], $pledges));
        $p = \DB::fetch('SELECT id, name, unit, image, seller_id FROM products WHERE id=?', [$g['product_id']]);
        if ($total < (float)$g['target_qty']) {
            \DB::run("UPDATE group_buys SET status='failed', closed_at=NOW() WHERE id=?", [$id]);
            foreach ($pledges as $pl) self::tell((int)$pl['buyer_id'], 'Group buy did not reach its target', 'The group buy for ' . $p['name'] . ' ended without enough pledges. Nobody was charged.', '/product/' . self::slug((int)$p['id']));
            return ['status' => 'failed', 'orders' => 0];
        }
        $orders = 0;
        foreach ($pledges as $pl) {
            try {
                $ref = self::order((int)$pl['buyer_id'], $p, (float)$g['group_price'], (int)$pl['qty']);
                \DB::run("UPDATE group_buy_pledges SET status='ordered', order_id=(SELECT id FROM orders WHERE order_ref=?) WHERE id=?", [$ref, $pl['id']]);
                self::tell((int)$pl['buyer_id'], 'Group buy succeeded: pay for your order', 'Order ' . $ref . ': ' . (int)$pl['qty'] . ' ' . $p['unit'] . ' of ' . $p['name'] . ' at ₦' . number_format((float)$g['group_price']) . ' each. Pay from the order page; it is held in escrow until delivery.', '/orders/' . $ref);
                $orders++;
            } catch (\DomainException $e) {
                \DB::run("UPDATE group_buy_pledges SET status='lapsed' WHERE id=?", [$pl['id']]);
                self::tell((int)$pl['buyer_id'], 'Group buy: no order for you', 'The group buy for ' . $p['name'] . ' succeeded but ' . $e->getMessage() . ' Nobody was charged.', '/product/' . self::slug((int)$p['id']));
            }
        }
        \DB::run("UPDATE group_buys SET status='succeeded', closed_at=NOW() WHERE id=?", [$id]);
        self::tell((int)$g['seller_id'], 'Group buy closed: ' . $orders . ' order(s)', 'Buyers were asked to pay. Dispatch each order once it is paid.', '/dashboard#orders');
        return ['status' => 'succeeded', 'orders' => $orders];
    }

    /** One normal unpaid order, the same way a cart checkout makes one (1% platform fee, stock reserved). Also used by auctions. */
    public static function order(int $buyerId, array $p, float $price, int $qty, string $note = 'Group buy'): string
    {
        $last = \DB::fetch('SELECT shipping_name, shipping_email, shipping_phone, shipping_addr FROM orders WHERE buyer_id=? ORDER BY id DESC LIMIT 1', [$buyerId]);
        $u = \DB::fetch('SELECT name, email, phone FROM users WHERE id=?', [$buyerId]);
        $subtotal = round($price * $qty, 2); $fee = round($subtotal * 0.01, 2); $total = $subtotal + $fee; $ref = generateOrderRef();
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            \DB::run('INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status,shipping_name,shipping_email,shipping_phone,shipping_addr,notes) VALUES (?,?,?,0,?,"pending","unpaid",?,?,?,?,?)',
                [$ref, $buyerId, $subtotal, $total, $last['shipping_name'] ?? $u['name'] ?? '', $last['shipping_email'] ?? $u['email'] ?? '', $last['shipping_phone'] ?? $u['phone'] ?? '', $last['shipping_addr'] ?? '', $note]);
            $oid = (int)$pdo->lastInsertId();
            \DB::run('INSERT INTO order_items (order_id,product_id,seller_id,product_name,product_image,unit,price,qty,subtotal) VALUES (?,?,?,?,?,?,?,?,?)',
                [$oid, (int)$p['id'], (int)$p['seller_id'], $p['name'], $p['image'], $p['unit'], $price, $qty, $subtotal]);
            if (\DB::run('UPDATE products SET stock = stock - ? WHERE id=? AND stock >= ?', [$qty, (int)$p['id'], $qty]) !== 1) throw new \DomainException('there was not enough stock left.');
            if (dbTableExists('order_events')) \DB::run('INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,?,?,?,?)', [$oid, null, $note === 'Group buy' ? 'group_buy_order' : 'auction_order', null, 'pending', json_encode(['qty' => $qty, 'price' => $price])]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        return $ref;
    }

    private static function open(int $id): array
    {
        $g = \DB::fetch("SELECT * FROM group_buys WHERE id=? AND status='open' AND deadline > NOW()", [$id]);
        if (!$g) throw new \DomainException('This group buy has closed.');
        return $g;
    }

    private static function tell(int $uid, string $title, string $msg, string $link): void
    {
        if (function_exists('createNotification')) createNotification($uid, 'group_buy', $title, $msg, $link);
    }

    private static function slug(int $pid): string { return (string)(\DB::fetch('SELECT slug FROM products WHERE id=?', [$pid])['slug'] ?? ''); }
}
