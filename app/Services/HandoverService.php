<?php

namespace IqpBox\Services;

/**
 * v13 A1: proof of handover. Each paid order has a 6-digit code that only the buyer sees (worked out from a server
 * secret, never stored). At delivery the seller (or their agent) enters the code the buyer reads out, with a photo and
 * the phone's location. A correct code marks the seller's part delivered and brings its escrow release forward to
 * handover_release_hours (default 48) so the buyer still has time to report a problem. Without the code a photo is
 * recorded and the buyer is asked to confirm; it never moves money. 5 wrong codes in an hour lock it and tell staff.
 */
final class HandoverService
{
    public const MAX_TRIES = 5;

    /** Server secret for codes (APP_KEY, else a stored random one). Also used by RiderService for pickup codes. */
    public static function secret(): string
    {
        $k = (string)getenv('APP_KEY');
        if (strlen($k) >= 16) return $k;
        $r = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='handover_secret'");
        if ($r && strlen((string)$r['v']) >= 32) return (string)$r['v'];
        $s = bin2hex(random_bytes(32));
        \DB::run("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('handover_secret', ?)", [$s]);
        return (string)\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='handover_secret'")['v'];
    }

    public static function code(int $orderId): string
    {
        $n = hexdec(substr(hash_hmac('sha256', 'handover:' . $orderId, self::secret()), 0, 12)) % 1000000;
        return str_pad((string)$n, 6, '0', STR_PAD_LEFT);
    }

    /** The buyer's code and the handovers so far. Only for the buyer of a paid order. */
    public static function buyerView(string $ref, int $buyerId): array
    {
        $o = \DB::fetch('SELECT id, buyer_id, payment_status, status FROM orders WHERE order_ref=?', [$ref]);
        if (!$o || (int)$o['buyer_id'] !== $buyerId || $o['payment_status'] !== 'paid') throw new \DomainException('Order not found.');
        return ['code' => in_array($o['status'], ['cancelled', 'refunded'], true) ? null : self::code((int)$o['id']), 'handovers' => self::forOrder((int)$o['id'])];
    }

    /** $sellerId = whose goods; $byUserId = who is entering it (the seller or their agent). */
    public static function confirm(string $ref, int $sellerId, int $byUserId, string $code, ?string $photo, ?float $lat, ?float $lng, ?int $accuracy): string
    {
        $o = \DB::fetch('SELECT id, order_ref, buyer_id, status, payment_status FROM orders WHERE order_ref=?', [$ref]);
        if (!$o || !\DB::fetch('SELECT 1 x FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [(int)$o['id'], $sellerId])) throw new \DomainException('Order not found.');
        $oid = (int)$o['id'];
        if ($o['payment_status'] !== 'paid' || in_array($o['status'], ['cancelled', 'refunded'], true)) throw new \DomainException('This order is not paid.');
        $sent = \DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=? AND m.auto_release_at IS NOT NULL", [$oid, $sellerId]);
        if ((int)$sent['n'] === 0) throw new \DomainException('Mark the order dispatched first.');
        if (\DB::fetch('SELECT id FROM order_handover WHERE order_id=? AND seller_id=?', [$oid, $sellerId])) throw new \DomainException('This handover is already recorded.');
        if ($lat !== null && (abs($lat) > 90 || abs((float)$lng) > 180)) { $lat = $lng = null; }
        $code = preg_replace('/\D/', '', $code);
        if ($code === '') {
            if (!$photo) throw new \DomainException('Enter the buyer\'s code, or add a photo of the handover if the buyer is not there.');
            self::save($oid, $sellerId, $byUserId, 'photo_only', $photo, $lat, $lng, $accuracy);
            if (function_exists('createNotification')) createNotification((int)$o['buyer_id'], 'order', 'Seller says your order was delivered',
                'The seller added a photo of the handover for ' . $o['order_ref'] . '. Check the goods, then confirm delivery or report a problem before the escrow release date.', '/orders/' . rawurlencode($o['order_ref']));
            return 'photo_only';
        }
        $wrong = (int)\DB::fetch('SELECT COUNT(*) n FROM handover_tries WHERE order_id=? AND seller_id=? AND ok=0 AND created_at > NOW() - INTERVAL 1 HOUR', [$oid, $sellerId])['n'];
        if ($wrong >= self::MAX_TRIES) throw new \DomainException('Too many wrong codes. Try again in an hour, or ask the buyer to confirm delivery in the app.');
        if (!hash_equals(self::code($oid), $code)) {
            \DB::insert('INSERT INTO handover_tries (order_id, seller_id, ok) VALUES (?,?,0)', [$oid, $sellerId]);
            $left = self::MAX_TRIES - $wrong - 1;
            if ($left <= 0 && function_exists('notifyAdmin')) notifyAdmin('Handover code locked', $o['order_ref'] . ': 5 wrong handover codes in an hour.');
            throw new \DomainException('Wrong code. ' . max(0, $left) . ' tries left this hour.');
        }
        \DB::insert('INSERT INTO handover_tries (order_id, seller_id, ok) VALUES (?,?,1)', [$oid, $sellerId]);
        $hours = max(1, (int)(\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='handover_release_hours'")['v'] ?? 48));
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            self::save($oid, $sellerId, $byUserId, 'code', $photo, $lat, $lng, $accuracy);
            \DB::run("UPDATE escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id
                      SET m.auto_release_at = LEAST(m.auto_release_at, NOW() + INTERVAL $hours HOUR)
                      WHERE w.order_id=? AND w.seller_id=? AND m.status IN ('pending','approved') AND w.status IN ('holding','partial_release')", [$oid, $sellerId]);
            $sellers = (int)\DB::fetch('SELECT COUNT(DISTINCT seller_id) n FROM order_items WHERE order_id=?', [$oid])['n'];
            $done = (int)\DB::fetch("SELECT COUNT(*) n FROM order_handover WHERE order_id=? AND method='code'", [$oid])['n'];
            if ($done >= $sellers && \DB::run("UPDATE orders SET status='delivered' WHERE id=? AND status='shipped'", [$oid]) === 1) {
                \DB::run("INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json) VALUES (?,?,'order_status_changed','shipped','delivered',?)", [$oid, $byUserId, json_encode(['by' => 'handover_code'])]);
            }
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        if (function_exists('createNotification')) createNotification((int)$o['buyer_id'], 'order', 'Handover recorded',
            'You gave the handover code for ' . $o['order_ref'] . '. If anything is wrong, report it within ' . $hours . ' hours; after that the seller is paid.', '/orders/' . rawurlencode($o['order_ref']));
        return 'code';
    }

    private static function save(int $oid, int $sellerId, int $by, string $method, ?string $photo, ?float $lat, ?float $lng, ?int $acc): void
    {
        \DB::insert('INSERT INTO order_handover (order_id,seller_id,method,photo,lat,lng,accuracy_m,by_user_id,confirmed_at) VALUES (?,?,?,?,?,?,?,?,NOW())',
            [$oid, $sellerId, $method, $photo, $lat !== null ? round($lat, 6) : null, $lng !== null ? round($lng, 6) : null, $acc !== null ? max(0, min(100000, $acc)) : null, $by]);
        \DB::run("INSERT INTO order_events (order_id,actor_id,event_type,payload_json) VALUES (?,?,'handover',?)", [$oid, $by, json_encode(['seller_id' => $sellerId, 'method' => $method])]);
    }

    public static function forOrder(int $orderId): array
    {
        return \DB::fetchAll('SELECT h.seller_id, h.method, h.photo, h.lat, h.lng, h.accuracy_m, h.confirmed_at, u.name AS seller FROM order_handover h JOIN users u ON u.id=h.seller_id WHERE h.order_id=? ORDER BY h.id', [$orderId]);
    }
}
