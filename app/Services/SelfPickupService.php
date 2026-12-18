<?php

namespace IqpBox\Services;

/**
 * v15.2 "I'll collect it myself". At checkout a buyer can choose to collect from a seller's pickup point (the same point
 * IQP Riders use) instead of delivery. On the day, the buyer taps "Start my trip": while their order page or Farm World is
 * open their phone shares its position every ~15 s, and the seller sees them coming on the order page map and as a live
 * figure walking or riding through the Farm World city built on the real streets. At the counter the seller enters the
 * buyer's 6-digit handover code: that marks the goods dispatched and delivered and starts the escrow release as usual.
 * The position is shared only with that seller, only while the trip is on, and only if less than 10 minutes old.
 */
final class SelfPickupService
{
    private const LIVE_MINUTES = 10;

    /** Inside the order's transaction: one collection per chosen seller that has a pickup point. Returns the sellers used. */
    public static function createForOrder(int $orderId, int $buyerId, array $cartSellers, array $chosen, array $exclude = []): array
    {
        $used = [];
        foreach (array_values(array_diff(array_intersect(array_map('intval', $chosen), array_map('intval', $cartSellers)), array_map('intval', $exclude))) as $sid) {
            $p = RiderService::pickupPoint($sid); if (!$p) continue;
            \DB::insert('INSERT INTO self_pickups (order_id, seller_id, buyer_id, pickup_lat, pickup_lng, pickup_address) VALUES (?,?,?,?,?,?)',
                [$orderId, $sid, $buyerId, $p['lat'], $p['lng'], $p['address']]);
            $used[] = $sid;
        }
        return $used;
    }

    private static function row(string $ref, int $sellerId): array
    {
        $r = \DB::fetch('SELECT p.*, o.order_ref, o.payment_status, o.status AS order_status FROM self_pickups p JOIN orders o ON o.id=p.order_id WHERE o.order_ref=? AND p.seller_id=?', [$ref, $sellerId]);
        if (!$r) throw new \DomainException('Collection not found.');
        return $r;
    }

    /** The buyer sets off. Only for a paid order whose goods are not collected yet. */
    public static function start(int $buyerId, string $ref, int $sellerId): void
    {
        $r = self::row($ref, $sellerId);
        if ((int)$r['buyer_id'] !== $buyerId) throw new \DomainException('Collection not found.');
        if ($r['payment_status'] !== 'paid' || in_array($r['order_status'], ['cancelled', 'refunded'], true)) throw new \DomainException('Pay for the order before you go to collect it.');
        if ($r['status'] === 'collected') throw new \DomainException('You already collected this order.');
        \DB::run('UPDATE self_pickups SET status="on_way", started_at=COALESCE(started_at, NOW()) WHERE id=?', [(int)$r['id']]);
        if ($r['status'] !== 'on_way' && function_exists('createNotification')) {
            $name = explode(' ', trim((string)(\DB::fetch('SELECT name FROM users WHERE id=?', [$buyerId])['name'] ?? 'The buyer')))[0];
            createNotification($sellerId, 'order', $name . ' is on the way to collect ' . $ref, 'Open the order to see them coming. Ask for their 6-digit code when you hand over the goods.', '/orders/' . rawurlencode($ref));
        }
    }

    public static function stop(int $buyerId, string $ref, int $sellerId): void
    {
        $r = self::row($ref, $sellerId);
        if ((int)$r['buyer_id'] !== $buyerId) throw new \DomainException('Collection not found.');
        if ($r['status'] === 'on_way') \DB::run('UPDATE self_pickups SET status="waiting", lat=NULL, lng=NULL, loc_at=NULL WHERE id=?', [(int)$r['id']]);
    }

    /** The buyer's phone reports where it is (every ~15 s while the trip is on). */
    public static function ping(int $buyerId, $lat, $lng): int
    {
        if (!is_numeric($lat) || !is_numeric($lng) || abs((float)$lat) > 90 || abs((float)$lng) > 180) throw new \DomainException('No location.');
        return \DB::run('UPDATE self_pickups SET lat=?, lng=?, loc_at=NOW() WHERE buyer_id=? AND status="on_way"', [round((float)$lat, 6), round((float)$lng, 6), $buyerId]);
    }

    /** At the counter: the seller enters the buyer's 6-digit code. */
    public static function collect(int $sellerId, string $ref, string $code): void
    {
        $r = self::row($ref, $sellerId);
        if ($r['status'] === 'collected') throw new \DomainException('Already collected.');
        if ($r['payment_status'] !== 'paid' || in_array($r['order_status'], ['cancelled', 'refunded'], true)) throw new \DomainException('This order is not paid.');
        if (preg_replace('/\D/', '', $code) === '') throw new \DomainException('Enter the buyer\'s 6-digit code.');
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            $sent = (int)\DB::fetch("SELECT COUNT(*) n FROM escrow_milestones m JOIN escrow_wallets w ON w.id=m.escrow_wallet_id WHERE w.order_id=? AND w.seller_id=? AND m.auto_release_at IS NOT NULL", [(int)$r['order_id'], $sellerId])['n'];
            if ($sent === 0) TradeService::dispatch($ref, $sellerId, 'Collected by the buyer at the pickup point', null);
            $how = HandoverService::confirm($ref, $sellerId, $sellerId, $code, null, (float)$r['pickup_lat'], (float)$r['pickup_lng'], null);
            if ($how !== 'code') throw new \DomainException('Enter the buyer\'s 6-digit code.');
            \DB::run('UPDATE self_pickups SET status="collected", collected_at=NOW(), lat=NULL, lng=NULL, loc_at=NULL WHERE id=?', [(int)$r['id']]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    /** Collections on an order, as its buyer or one of its sellers sees them (a seller sees only their own). */
    public static function forOrder(string $ref, int $viewerId, bool $isStaff = false): array
    {
        if (!dbTableExists('self_pickups')) return [];
        $o = \DB::fetch('SELECT id, buyer_id FROM orders WHERE order_ref=?', [$ref]); if (!$o) return [];
        $buyer = (int)$o['buyer_id'] === $viewerId;
        $out = [];
        foreach (\DB::fetchAll('SELECT p.*, u.name AS seller, u.phone AS seller_phone, b.name AS buyer, TIMESTAMPDIFF(SECOND, p.loc_at, NOW()) AS age
                                FROM self_pickups p JOIN users u ON u.id=p.seller_id JOIN users b ON b.id=p.buyer_id WHERE p.order_id=? ORDER BY p.id', [(int)$o['id']]) as $r) {
            $mine = (int)$r['seller_id'] === $viewerId;
            if (!$buyer && !$mine && !$isStaff) continue;
            $live = $r['status'] === 'on_way' && $r['lat'] !== null && (int)$r['age'] <= self::LIVE_MINUTES * 60;
            $row = ['seller_id' => (int)$r['seller_id'], 'seller' => $r['seller'], 'status' => $r['status'], 'address' => $r['pickup_address'],
                'pickup' => ['lat' => (float)$r['pickup_lat'], 'lng' => (float)$r['pickup_lng']], 'buyer' => explode(' ', trim((string)$r['buyer']))[0],
                'seller_phone' => $buyer && $r['status'] !== 'collected' ? $r['seller_phone'] : null, 'collected_at' => $r['collected_at'], 'live' => $live, 'role' => $buyer ? 'buyer' : 'seller'];
            if ($live) {
                $km = RiderService::roadKm((float)$r['lat'], (float)$r['lng'], (float)$r['pickup_lat'], (float)$r['pickup_lng']);
                $row += ['lat' => (float)$r['lat'], 'lng' => (float)$r['lng'], 'seen_seconds' => (int)$r['age'], 'km_left' => $km, 'minutes_left' => max(1, (int)ceil($km / 25 * 60))];
            }
            $out[] = $row;
        }
        return $out;
    }

    /** For Farm World: buyers on their way to this seller (seller view) and the viewer's own trips (buyer view). */
    public static function liveFor(int $userId): array
    {
        if (!dbTableExists('self_pickups')) return [];
        $rows = \DB::fetchAll('SELECT p.id, p.seller_id, p.buyer_id, p.lat, p.lng, p.pickup_lat, p.pickup_lng, p.pickup_address, o.order_ref, b.name AS buyer, s.name AS seller
                               FROM self_pickups p JOIN orders o ON o.id=p.order_id JOIN users b ON b.id=p.buyer_id JOIN users s ON s.id=p.seller_id
                               WHERE p.status="on_way" AND (p.seller_id=? OR p.buyer_id=?) AND p.lat IS NOT NULL AND p.loc_at > NOW() - INTERVAL ' . self::LIVE_MINUTES . ' MINUTE ORDER BY p.id DESC LIMIT 20', [$userId, $userId]);
        return array_map(fn($r) => ['id' => (int)$r['id'], 'ref' => $r['order_ref'], 'role' => (int)$r['buyer_id'] === $userId ? 'buyer' : 'seller',
            'buyer' => explode(' ', trim((string)$r['buyer']))[0], 'seller' => $r['seller'], 'lat' => (float)$r['lat'], 'lng' => (float)$r['lng'],
            'pickup' => ['lat' => (float)$r['pickup_lat'], 'lng' => (float)$r['pickup_lng'], 'address' => $r['pickup_address']],
            'km_left' => RiderService::roadKm((float)$r['lat'], (float)$r['lng'], (float)$r['pickup_lat'], (float)$r['pickup_lng'])], $rows);
    }
}
