<?php

namespace IqpBox\Services;

/**
 * Farm World Trade Desk: the bulk-buying (RFQ) flow inside the world.
 * Request → quotes → accept (order at the quoted price, api/rfq.php) → pay into escrow (api/pay.php) → seller marks it
 * dispatched with a waybill number or photo → buyer confirms delivery (escrow released) or reports a problem (a dispute
 * is opened and the escrow is held: auto-release skips it until staff decide).
 */
final class TradeService
{
    public const UNITS = ['MT', 'kg', 'bags', 'crates', 'tonnes', 'litres', 'pieces', 'cartons'];

    /** Open requests: this town's (or its state's) first, then everywhere else. Public fields only. */
    public static function board(int $cityId, ?int $viewerId = null): array
    {
        $city = $cityId > 0 ? \DB::fetch('SELECT c.id, c.name, r.name AS state FROM world_cities c LEFT JOIN world_regions r ON r.code = c.region_code WHERE c.id = ?', [$cityId]) : null;
        $rows = \DB::fetchAll(
            "SELECT r.id, r.title, r.quantity, r.unit, r.target_price, r.delivery_state, r.expires_at, r.city_id, r.buyer_id, r.created_at,
                    (SELECT COUNT(*) FROM rfq_quotes q WHERE q.rfq_id = r.id) AS quotes
             FROM rfqs r WHERE r.status = 'open' AND (r.expires_at IS NULL OR r.expires_at > NOW())
             ORDER BY r.created_at DESC LIMIT 80");
        $state = $city && $city['state'] ? mb_strtolower(preg_replace('/\s+state$/i', '', (string)$city['state'])) : null;
        $local = []; $other = [];
        foreach ($rows as $r) {
            $item = ['id' => (int)$r['id'], 'title' => $r['title'], 'qty' => (float)$r['quantity'], 'unit' => $r['unit'] ?: 'MT',
                'target' => $r['target_price'] !== null ? (float)$r['target_price'] : null, 'state' => $r['delivery_state'],
                'until' => $r['expires_at'] ? date('j M', strtotime($r['expires_at'])) : null, 'quotes' => (int)$r['quotes'],
                'mine' => $viewerId !== null && (int)$r['buyer_id'] === $viewerId];
            $here = ($cityId > 0 && (int)$r['city_id'] === $cityId) || ($state && $r['delivery_state'] && str_contains(mb_strtolower((string)$r['delivery_state']), $state));
            if ($here) $local[] = $item; else $other[] = $item;
        }
        return ['city' => $city ? $city['name'] : null, 'state' => $city['state'] ?? null, 'local' => $local, 'other' => array_slice($other, 0, 30)];
    }

    /** Posts a request from the world. Returns the new id. */
    public static function post(int $buyerId, int $cityId, array $in): int
    {
        $title = trim((string)($in['title'] ?? ''));
        $qty = (float)($in['qty'] ?? 0);
        $unit = in_array($in['unit'] ?? '', self::UNITS, true) ? $in['unit'] : 'MT';
        $state = mb_substr(trim((string)($in['state'] ?? '')), 0, 60);
        $days = max(1, min(30, (int)($in['days'] ?? 7)));
        $target = isset($in['target']) && $in['target'] !== '' ? max(0, (float)$in['target']) : null;
        if (mb_strlen($title) < 4 || mb_strlen($title) > 140) throw new \DomainException('Say what you need in 4 to 140 characters.');
        if ($qty <= 0 || $qty > 1e7) throw new \DomainException('Enter the quantity you need.');
        if ($state === '') throw new \DomainException('Say which state to deliver to.');
        \DB::run("INSERT INTO rfqs (buyer_id, title, description, quantity, unit, target_price, delivery_state, expires_at, status, city_id, created_at)
                  VALUES (?,?,?,?,?,?,?, NOW() + INTERVAL ? DAY, 'open', ?, NOW())",
            [$buyerId, $title, mb_substr(trim((string)($in['details'] ?? '')), 0, 2000), $qty, $unit, $target, $state, $days, $cityId > 0 ? $cityId : null]);
        $id = (int)(\DB::fetch('SELECT LAST_INSERT_ID() AS id')['id'] ?? 0);
        if ($cityId > 0) RealtimeService::publish($cityId, ['t' => 'trade']);
        return $id;
    }

    /** Open requests a seller could quote on: same category as one of their live products (or no category), newest first. */
    public static function matching(int $sellerId): array
    {
        return array_map(fn($r) => ['id' => (int)$r['id'], 'title' => $r['title'], 'qty' => (float)$r['quantity'], 'unit' => $r['unit'] ?: 'MT',
            'state' => $r['delivery_state'], 'target' => $r['target_price'] !== null ? (float)$r['target_price'] : null, 'quoted' => (int)$r['quoted'] > 0],
            \DB::fetchAll(
                "SELECT r.id, r.title, r.quantity, r.unit, r.delivery_state, r.target_price,
                        (SELECT COUNT(*) FROM rfq_quotes q WHERE q.rfq_id = r.id AND q.seller_id = ?) AS quoted
                 FROM rfqs r WHERE r.status = 'open' AND (r.expires_at IS NULL OR r.expires_at > NOW()) AND r.buyer_id <> ?
                   AND (r.category_id IS NULL OR r.category_id IN (SELECT DISTINCT category_id FROM products WHERE seller_id = ? AND status = 'active'))
                 ORDER BY r.created_at DESC LIMIT 25", [$sellerId, $sellerId, $sellerId]));
    }

    private static function order(string $ref): ?array
    {
        return \DB::fetch('SELECT id, order_ref, buyer_id, status, payment_status FROM orders WHERE order_ref = ?', [$ref]) ?: null;
    }

    /** Seller marks their goods dispatched with a waybill number and/or a photo; starts the auto-release clock. */
    public static function dispatch(string $ref, int $sellerId, string $waybill, ?string $photo): void
    {
        $o = self::order($ref);
        if (!$o || !\DB::fetch('SELECT 1 FROM order_items WHERE order_id = ? AND seller_id = ? LIMIT 1', [$o['id'], $sellerId])) throw new \DomainException('Order not found.');
        if ($o['payment_status'] !== 'paid') throw new \DomainException('This order is not paid yet. Wait for the payment before you dispatch.');
        $waybill = mb_substr(trim($waybill), 0, 80);
        if ($waybill === '' && !$photo) throw new \DomainException('Add the waybill number or a photo of the dispatch.');
        OrderLifecycleService::markShipped((int)$o['id'], ['id' => $sellerId]);
        \DB::run("INSERT INTO order_events (order_id, actor_id, event_type, old_status, new_status, payload_json) VALUES (?, ?, 'dispatched', NULL, 'shipped', ?)",
            [(int)$o['id'], $sellerId, json_encode(['waybill' => $waybill !== '' ? $waybill : null, 'photo' => $photo])]);
        if (function_exists('createNotification')) createNotification((int)$o['buyer_id'], 'order', 'Your order is on its way',
            'Order ' . $o['order_ref'] . ' was dispatched' . ($waybill !== '' ? ' (waybill ' . $waybill . ')' : '') . '. Check the goods when they arrive, then confirm delivery or report a problem.', '/orders/' . rawurlencode($o['order_ref']));
        RealtimeService::publishUser((int)$o['buyer_id'], ['t' => 'order', 'ref' => $o['order_ref']]);
    }

    /** Buyer reports a problem: opens a dispute and holds every escrow of the order until IQP staff decide. */
    public static function reportProblem(string $ref, int $buyerId, string $reason): int
    {
        $o = self::order($ref);
        if (!$o || (int)$o['buyer_id'] !== $buyerId) throw new \DomainException('Order not found.');
        if ($o['payment_status'] !== 'paid') throw new \DomainException('This order is not paid, so there is no escrow to hold.');
        $reason = trim($reason);
        if (mb_strlen($reason) < 10) throw new \DomainException('Say what went wrong (at least 10 characters).');
        $held = \DB::fetchAll("SELECT id, seller_id FROM escrow_wallets WHERE order_id = ? AND status IN ('holding','partial_release')", [(int)$o['id']]);
        if (!$held) throw new \DomainException('The escrow for this order has already been released or refunded.');
        $sellerId = (int)$held[0]['seller_id'];
        \DB::run("INSERT INTO disputes (order_id, opened_by, against_user_id, category, subject, description, status, created_at) VALUES (?,?,?,?,?,?, 'open', NOW())",
            [(int)$o['id'], $buyerId, $sellerId, 'delivery', 'Problem with order ' . $o['order_ref'], mb_substr($reason, 0, 2000)]);
        $id = (int)(\DB::fetch('SELECT LAST_INSERT_ID() AS id')['id'] ?? 0);
        \DB::run("UPDATE escrow_wallets SET status = 'disputed' WHERE order_id = ? AND status IN ('holding','partial_release')", [(int)$o['id']]);
        \DB::run("INSERT INTO order_events (order_id, actor_id, event_type, old_status, new_status, payload_json) VALUES (?, ?, 'dispute_opened', NULL, NULL, ?)", [(int)$o['id'], $buyerId, json_encode(['dispute' => $id])]);
        foreach ($held as $w) if (function_exists('createNotification')) createNotification((int)$w['seller_id'], 'order', 'A buyer reported a problem',
            'The buyer of order ' . $o['order_ref'] . ' reported a problem. The escrow is on hold while IQP staff look at it with you both.', '/orders/' . rawurlencode($o['order_ref']));
        if (function_exists('notifyAdmin')) notifyAdmin('Dispute opened', $o['order_ref'] . ': ' . mb_substr($reason, 0, 200));
        return $id;
    }

    /** Where an order is: payment, each seller's escrow, dispatch details, dispute. Buyer or a seller in the order. */
    public static function stages(string $ref, int $userId): ?array
    {
        $o = self::order($ref);
        if (!$o) return null;
        $isSeller = (bool)\DB::fetch('SELECT 1 FROM order_items WHERE order_id = ? AND seller_id = ? LIMIT 1', [$o['id'], $userId]);
        if ((int)$o['buyer_id'] !== $userId && !$isSeller) return null;
        $escrow = \DB::fetchAll("SELECT w.seller_id, w.status, w.amount_total AS amount, u.name AS seller,
                                        (SELECT MIN(m.auto_release_at) FROM escrow_milestones m WHERE m.escrow_wallet_id = w.id AND m.status IN ('pending','approved')) AS auto_at
                                 FROM escrow_wallets w LEFT JOIN users u ON u.id = w.seller_id WHERE w.order_id = ?", [(int)$o['id']]);
        $evr = \DB::fetch("SELECT payload_json, created_at FROM order_events WHERE order_id = ? AND event_type = 'dispatched' ORDER BY id DESC LIMIT 1", [(int)$o['id']]);
        $ev = $evr ? (json_decode((string)$evr['payload_json'], true) ?: []) + ['created_at' => $evr['created_at']] : null;
        $dispute = \DB::fetch("SELECT id, status FROM disputes WHERE order_id = ? ORDER BY id DESC LIMIT 1", [(int)$o['id']]);
        return ['ref' => $o['order_ref'], 'status' => $o['status'], 'payment' => $o['payment_status'], 'role' => (int)$o['buyer_id'] === $userId ? 'buyer' : 'seller',
            'escrow' => array_map(fn($w) => ['seller' => $w['seller'] ?: 'Seller', 'status' => $w['status'], 'amount' => (float)$w['amount'], 'auto_release' => $w['auto_at']], $escrow),
            'dispatch' => $ev ? ['waybill' => $ev['waybill'] ?? null, 'photo' => !empty($ev['photo']) ? '/' . ltrim($ev['photo'], '/') : null, 'at' => $ev['created_at']] : null,
            'dispute' => $dispute ? ['id' => (int)$dispute['id'], 'status' => $dispute['status']] : null];
    }

    /** Wholesalers with a stall in this town (for the warehouse markers). */
    public static function wholesalers(int $cityId): array
    {
        return array_map(fn($r) => ['stall_id' => (int)$r['id'], 'name' => $r['title'], 'seller' => $r['seller']],
            \DB::fetchAll("SELECT s.id, s.title, u.name AS seller FROM world_stalls s JOIN world_markets m ON m.id = s.market_id JOIN users u ON u.id = s.seller_id
                           WHERE m.city_id = ? AND u.role = 'wholesaler' AND u.status = 'active' LIMIT 50", [$cityId]));
    }
}
