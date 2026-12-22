<?php

namespace IqpBox\Services;

use IqpBox\Repositories\CartRepository;
use IqpBox\Repositories\OrderRepository;
use IqpBox\Repositories\ProductRepository;
use IqpBox\Repositories\WishlistRepository;

final class MarketplaceService
{
    public function __construct(
        private ProductRepository $products = new ProductRepository(),
        private CartRepository $cart = new CartRepository(),
        private WishlistRepository $wishlist = new WishlistRepository(),
        private OrderRepository $orders = new OrderRepository(),
    ) {
    }

    /** @return list<array<string,mixed>> */
    public function listProducts(?string $search = null, ?string $category = null, int $limit = 200, ?string $listingType = null): array
    {
        $rows = $this->products->listActive($limit, $search, $category, $listingType);
        return array_map([$this, 'formatProduct'], $rows);
    }

    /** @return list<array> active products of one category, exact match on the category id */
    public function listProductsInCategory(int $categoryId, int $limit = 200): array
    {
        return array_map([$this, 'formatProduct'], $this->products->listActiveInCategory($categoryId, $limit));
    }

    public function getProduct(int $id): ?array
    {
        $row = $this->products->findDetail($id);
        return $row ? $this->formatProduct($row, true) : null;
    }

    public function getProductBySlug(string $slug): ?array
    {
        $id = $this->products->findIdBySlug($slug);
        return $id ? $this->getProduct($id) : null;
    }

    /** @return array{items:list<array>,subtotal:float,fee:float,total:float,count:int} */
    public function getCart(int $userId): array
    {
        $items = $this->cart->getItems($userId);
        $formatted = [];
        $subtotal = 0.0;
        foreach ($items as $item) {
            $line = $this->formatCartItem($item);
            $formatted[] = $line;
            $subtotal += (float)$line['line_total'];
        }
        $fee = 0.0;   // v15.4: no buyer fee; sellers pay IQP's commission when they are paid
        return [
            'items' => $formatted,
            'subtotal' => $subtotal,
            'fee' => $fee,
            'total' => $subtotal + $fee,
            'count' => $this->cart->countItems($userId),
        ];
    }

    public function addToCart(int $userId, int $productId, int $qty): array
    {
        $product = $this->products->findActive($productId);
        if (!$product || ($product['status'] ?? '') !== 'active') {
            throw new \InvalidArgumentException('Product unavailable.');
        }
        $moq = max(1, (int)$product['moq']);
        $qty = max($moq, $qty);
        if ($qty > (int)$product['stock']) {
            throw new \InvalidArgumentException('Insufficient stock.');
        }
        $this->cart->addOrIncrement($userId, $productId, $qty);
        return $this->getCart($userId);
    }

    public function updateCartQty(int $userId, int $productId, int $qty): array
    {
        if ($qty <= 0) {
            $this->cart->removeItem($userId, $productId);
        } else {
            $product = $this->products->findActive($productId);
            if (!$product) {
                throw new \InvalidArgumentException('Product unavailable.');
            }
            $moq = max(1, (int)$product['moq']);
            if ($qty < $moq) {
                throw new \InvalidArgumentException('Quantity below MOQ (' . $moq . ').');
            }
            if ($qty > (int)$product['stock']) {
                throw new \InvalidArgumentException('Insufficient stock.');
            }
            $this->cart->updateQty($userId, $productId, $qty);
        }
        return $this->getCart($userId);
    }

    /** @return list<int> */
    public function wishlistIds(int $userId): array
    {
        return $this->wishlist->productIdsForUser($userId);
    }

    /** @return array{wishlist:list<int>,message:string} */
    public function toggleWishlist(int $userId, int $productId): array
    {
        if (!dbTableExists('wishlist')) {
            throw new \RuntimeException('Wishlist unavailable.');
        }
        $exists = $this->wishlist->findEntry($userId, $productId);
        if ($exists) {
            $this->wishlist->remove((int)$exists['id']);
            return ['wishlist' => $this->wishlist->productIdsForUser($userId), 'message' => 'Removed from wishlist.'];
        }
        // Full scan (Dec 2026): an unknown product id crashed here (foreign key); say so instead.
        if (!\DB::fetch("SELECT id FROM products WHERE id=? AND status='active'", [$productId])) {
            throw new \InvalidArgumentException('That product is not available.');
        }
        $this->wishlist->add($userId, $productId);
        return ['wishlist' => $this->wishlist->productIdsForUser($userId), 'message' => 'Added to wishlist.'];
    }

    /** @param array<string,string> $shipping */
    public function checkout(int $userId, array $shipping, string $gateway = 'wallet'): array
    {
        // v15.3: a phone is optional for buyers (owner, 18 Dec 2026)
        // v15.13: one checkout per buyer at a time. A double tap waits for the first, then finds the cart empty,
        // so it can never make a second order or hold the stock twice.
        $lock = 'iqp_checkout_' . $userId;
        if ((int)(\DB::fetch('SELECT GET_LOCK(?, 15) l', [$lock])['l'] ?? 0) !== 1) {
            throw new \InvalidArgumentException('Your order is still being placed. Wait a moment, then look in My orders.');
        }
        try {
            $result = $this->orders->createFromCart($userId, $shipping, $gateway);
        } catch (\InvalidArgumentException $e) {
            if ($e->getMessage() === 'Your cart is empty.') {
                $recent = \DB::fetch("SELECT order_ref FROM orders WHERE buyer_id=? AND created_at > NOW() - INTERVAL 2 MINUTE ORDER BY id DESC LIMIT 1", [$userId]);
                if ($recent) throw new \InvalidArgumentException('Your order ' . $recent['order_ref'] . ' was already placed. Look in My orders.');
            }
            throw $e;
        } finally {
            \DB::fetch('SELECT RELEASE_LOCK(?) r', [$lock]);
        }
        \IqpBox\Services\LoggerService::get()->purchase((string)$result['order_ref'], [
            'order_id' => $result['order_id'],
            'buyer_id' => $userId,
            'total' => $result['total'],
            'gateway' => $gateway,
            'payment_status' => $result['payment_status'],
        ]);
        // ── Order-placed notifications: email + in-app + SMS ──
        try {
            $buyerEmail = trim((string)($shipping['email'] ?? ''));
            $buyerPhone = userSmsPhone($userId, (string)($shipping['phone'] ?? ''));
            $ref = (string)$result['order_ref'];
            $total = number_format((float)$result['total'], 2);
            if (function_exists('createNotification')) {
                createNotification($userId, 'order', 'Order placed: ' . $ref, "Your order {$ref} (₦{$total}) was received. Complete payment to begin processing.", '/orders/' . rawurlencode((string)$ref));
            }
            if ($buyerEmail !== '' && function_exists('sendEmail')) {
                $body = '<div style="font-family:Arial,sans-serif;max-width:560px;margin:0 auto;background:#0f1f0f;color:#d1fae5;padding:24px;border-radius:12px">'
                    . '<h2 style="color:#22c55e;margin:0 0 12px">🌿 iQP Farms — Order Received</h2>'
                    . '<p>Thank you for your order.</p>'
                    . '<table style="width:100%;color:#d1fae5;font-size:14px;border-collapse:collapse">'
                    . '<tr><td style="padding:6px 0;color:#86efac">Reference</td><td style="text-align:right;font-weight:bold">' . htmlspecialchars($ref) . '</td></tr>'
                    . '<tr><td style="padding:6px 0;color:#86efac">Total</td><td style="text-align:right;font-weight:bold">₦' . $total . '</td></tr>'
                    . '<tr><td style="padding:6px 0;color:#86efac">Status</td><td style="text-align:right">Awaiting payment</td></tr>'
                    . '</table>'
                    . '<p style="margin-top:14px">Track your order any time: <a href="https://iqpbox.com/?tab=order-detail" style="color:#22c55e">iqpbox.com</a></p>'
                    . '<p style="color:#6b7280;font-size:12px;margin-top:18px">iQP Farms Limited · Ibadan, Oyo State · WhatsApp +234 814 855 9017</p></div>';
                sendEmail($buyerEmail, "Order {$ref} received — iQP Farms", $body, true);
            }
            if ($buyerPhone !== '' && function_exists('sendSms')) {
                sendSms($buyerPhone, "iQP Farms: order {$ref} received (NGN {$total}). Complete payment to begin processing. Track: iqpbox.com");
            }
        } catch (\Throwable $e) { error_log('order notify: ' . $e->getMessage()); }

        return array_merge($result, ['cart' => $this->getCart($userId)]);
    }

    /** @return list<array<string,mixed>> */
    public function listOrders(int $userId, bool $isAdmin, string $role): array
    {
        $rows = $this->orders->listForUser($userId, $isAdmin, $role);
        return array_map([$this, 'formatOrder'], $rows);
    }

    /**
     * v14.5: dashboard totals over ALL the user's orders (the list itself stops at the newest 50).
     * Sellers: orders that include their items, and the paid value of their own lines.
     * Buyers: their orders, and what they have paid. Unpaid, cancelled and refunded orders add no money.
     */
    public function orderStats(int $userId, string $role): array
    {
        if (in_array($role, ['farmer', 'wholesaler', 'seller', 'admin', 'superadmin'], true)) {
            $r = \DB::fetch("SELECT COUNT(DISTINCT i.order_id) AS n,
                                     COALESCE(SUM(CASE WHEN o.payment_status = 'paid' THEN i.subtotal END), 0) AS paid
                              FROM order_items i JOIN orders o ON o.id = i.order_id WHERE i.seller_id = ?", [$userId]);
            return ['kind' => 'seller', 'orders' => (int)($r['n'] ?? 0), 'paid' => round((float)($r['paid'] ?? 0), 2)];
        }
        $r = \DB::fetch("SELECT COUNT(*) AS n, COALESCE(SUM(CASE WHEN payment_status = 'paid' THEN total END), 0) AS paid
                          FROM orders WHERE buyer_id = ?", [$userId]);
        return ['kind' => 'buyer', 'orders' => (int)($r['n'] ?? 0), 'paid' => round((float)($r['paid'] ?? 0), 2)];
    }

    public function getOrder(string $ref, int $userId, bool $isAdmin, string $role): ?array
    {
        $order = $this->orders->findByRefForUser($ref, $userId, $isAdmin, $role);
        if (!$order) {
            return null;
        }
        // Security audit (December 2026): a seller on a shared order sees only their own lines, never what the
        // buyer bought from other sellers or what they paid for it. The buyer and staff see every line.
        $isBuyer = (int)$order['buyer_id'] === $userId;
        $items = ($isAdmin || $isBuyer)
            ? \DB::fetchAll('SELECT * FROM order_items WHERE order_id=?', [(int)$order['id']])
            : \DB::fetchAll('SELECT * FROM order_items WHERE order_id=? AND seller_id=?', [(int)$order['id'], $userId]);
        $formatted = $this->formatOrder($order);
        $formatted['viewer_is_buyer'] = $isBuyer;   // v12: pay later is offered to the buyer only
        // v15.6: what the escrow holds now, for the order page (the viewer's part for a seller)
        $ew = ($isAdmin || $isBuyer)
            ? \DB::fetch('SELECT COALESCE(SUM(amount_total),0) t, COALESCE(SUM(amount_released),0) r, COALESCE(SUM(amount_held),0) h, SUM(status="refunded") rf, COUNT(*) n FROM escrow_wallets WHERE order_id=?', [(int)$order['id']])
            : \DB::fetch('SELECT COALESCE(SUM(amount_total),0) t, COALESCE(SUM(amount_released),0) r, COALESCE(SUM(amount_held),0) h, SUM(status="refunded") rf, COUNT(*) n FROM escrow_wallets WHERE order_id=? AND seller_id=?', [(int)$order['id'], $userId]);
        $formatted['viewer_is_seller'] = !$isBuyer && !$isAdmin;
        $formatted['escrow'] = ((int)($ew['n'] ?? 0)) ? ['total' => (float)$ew['t'], 'released' => (float)$ew['r'], 'held' => (float)$ew['h'],
            'state' => (int)$ew['rf'] ? 'refunded' : ((float)$ew['h'] > 0.009 ? ((float)$ew['r'] > 0.009 ? 'part' : 'held') : 'released')] : null;
        if (!$isAdmin && !$isBuyer) {
            // the summary line and total cover this seller's part only
            $formatted['total'] = (float)array_sum(array_map(static fn(array $i): float => (float)$i['subtotal'], $items));
            if ($items) {
                $formatted['product'] = $items[0]['product_name'];
                $formatted['qty'] = $items[0]['qty'] . ' ' . ($items[0]['unit'] ?? '');
            }
        }
        $formatted['items'] = array_map(static function (array $item): array {
            return [
                'product_name' => $item['product_name'],
                'qty' => (int)$item['qty'],
                'unit' => $item['unit'],
                'price' => (float)$item['price'],
                'subtotal' => (float)$item['subtotal'],
                'image' => $item['product_image'],
            ];
        }, $items);
        return $formatted;
    }

    /** @param array<string,mixed> $row */
    private function formatProduct(array $row, bool $detail = false): array
    {
        $emoji = $row['image'] ?? '🌿';
        if (is_string($emoji) && strlen($emoji) > 4) {
            $emoji = '🌿';
        }
        $cert = $row['cert'] ?? $row['certification'] ?? '';
        $certs = $cert ? array_map('trim', explode(',', (string)$cert)) : [];
        $nafdacOk = ($row['nafdac_status'] ?? 'none') === 'approved';
        // A NAFDAC claim typed by a seller is not shown until an admin has checked the number.
        $certs = array_values(array_filter($certs, fn($c) => $c !== '' && ($nafdacOk || stripos($c, 'nafdac') === false)));
        $reviews = (int)($row['reviews_count'] ?? 0);
        $out = [
            'id' => (int)$row['id'],
            'name' => $row['name'],
            'slug' => (string)($row['slug'] ?? ''),
            'image_srcset' => productImageSrcset($row['image_path'] ?? null),
            'seller' => $row['seller_name'] ?? 'Seller',
            'seller_id' => isset($row['seller_id']) ? (int)$row['seller_id'] : null,   // v13: farm page, grades, export badges
            'price' => (float)$row['price'],
            'unit' => $row['unit'] ?? 'MT',
            'moq' => (float)($row['moq'] ?? 1),
            'origin' => $row['origin'] ?? 'Nigeria',
            'cert' => $certs[0] ?? '',
            'rating' => ($reviews > 0 && $row['rating'] !== null) ? (float)$row['rating'] : null,   // no reviews, no rating
            'reviews' => $reviews,
            'nafdac_badge' => $nafdacOk,
            'nafdac_no' => $nafdacOk ? ($row['nafdac_no'] ?? null) : null,
            'badge' => $row['badge'] ?? '',
            'emoji' => $emoji,
            'listing_type' => $row['listing_type'] ?? 'company',
            'image_path' => (isset($row['image_path']) && is_string($row['image_path']) && $row['image_path'] !== '') ? $row['image_path'] : null,
            'stock' => (int)($row['stock'] ?? 0),
            'cat' => $row['category_name'] ?? 'General',
            'description' => $row['description'] ?? '',
        ];
        if ($detail) {
            $out['delivery_days'] = (int)($row['delivery_days'] ?? 7);
            $out['reviews_list'] = $row['reviews'] ?? [];
            $out['market_price'] = $row['market_price'] ?? null;
        }
        return $out;
    }

    /** @param array<string,mixed> $item */
    private function formatCartItem(array $item): array
    {
        $emoji = $item['image'] ?? '🌿';
        if (is_string($emoji) && strlen($emoji) > 4) {
            $emoji = '🌿';
        }
        $qty = (int)$item['qty'];
        $price = (float)$item['price'];
        return [
            'id' => (int)$item['id'],
            'name' => $item['name'],
            'seller' => $item['seller'] ?? '',
            'price' => $price,
            'unit' => $item['unit'] ?? 'MT',
            'qty' => $qty,
            'moq' => (float)($item['moq'] ?? 1),
            'stock' => (int)($item['stock'] ?? 0),
            'origin' => $item['origin'] ?? '',
            'emoji' => $emoji,
            'image_path' => (isset($item['image_path']) && is_string($item['image_path']) && $item['image_path'] !== '') ? $item['image_path'] : null,
            'line_total' => $price * $qty,
        ];
    }

    /** @param array<string,mixed> $row */
    private function formatOrder(array $row): array
    {
        $items = isset($row['seller_first_item'])
            ? \DB::fetchAll('SELECT product_name, qty, unit FROM order_items WHERE id=?', [(int)$row['seller_first_item']])
            : \DB::fetchAll('SELECT product_name, qty, unit FROM order_items WHERE order_id=? ORDER BY id LIMIT 1', [(int)$row['id']]);
        $first = $items[0] ?? null;
        return [
            'id' => $row['order_ref'] ?? ('ORD-' . $row['id']),
            'order_ref' => $row['order_ref'] ?? ('ORD-' . $row['id']),
            'product' => $first['product_name'] ?? 'Order items',
            'qty' => isset($first['qty']) ? $first['qty'] . ' ' . ($first['unit'] ?? '') : '',
            'total' => (float)($row['seller_total'] ?? $row['total'] ?? 0),
            'status' => $row['status'] ?? 'processing',
            'payment_status' => $row['payment_status'] ?? 'unpaid',
            'date' => isset($row['created_at']) ? date('M j', strtotime((string)$row['created_at'])) : '',
            'created_at' => isset($row['created_at']) ? date('c', strtotime((string)$row['created_at'])) : null,   // v15.4: order page "Order Date"
            'buyer_name' => $row['buyer_name'] ?? '',
        ];
    }
}
