<?php

namespace IqpBox\Services;

/**
 * v13 measurement: proves whether Farm World sells. Events come from the world and the site (api/events.php); no IP
 * address or browser fingerprint is kept, only a random session id the browser keeps for 30 days. A paid order counts
 * as "from Farm World" when the buyer added one of its products to the cart inside the world within 7 days before
 * ordering. Admin → Farm World results shows the comparison; section 9 of the v13 prompt holds the go/no-go rule.
 */
final class WorldEventService
{
    public const EVENTS = ['world_enter', 'stall_open', 'product_view', 'add_to_cart', 'bid', 'pledge', 'quote', 'board_tap', 'live_view', 'shared_cart', 'farm_visit'];
    public const ATTRIBUTION_DAYS = 7;

    public static function record(string $session, ?int $userId, ?int $cityId, string $event, ?int $targetId, string $source = 'world'): bool
    {
        if (!preg_match('/^[a-f0-9]{16}$/', $session) || !in_array($event, self::EVENTS, true)) return false;
        \DB::insert('INSERT INTO world_events (session,user_id,city_id,event,target_id,source) VALUES (?,?,?,?,?,?)',
            [$session, $userId ?: null, $cityId ?: null, $event, $targetId ?: null, $source === 'site' ? 'site' : 'world']);
        return true;
    }

    /** True when the buyer added one of this order's products to the cart inside Farm World in the 7 days before ordering. */
    public static function isWorldOrder(int $orderId): bool
    {
        $o = \DB::fetch('SELECT id, buyer_id, created_at FROM orders WHERE id=?', [$orderId]);
        if (!$o) return false;
        return (bool)\DB::fetch("SELECT 1 x FROM world_events e JOIN order_items oi ON oi.product_id=e.target_id AND oi.order_id=?
            WHERE e.user_id=? AND e.event='add_to_cart' AND e.source='world' AND e.created_at <= ? AND e.created_at >= ? - INTERVAL " . self::ATTRIBUTION_DAYS . " DAY LIMIT 1",
            [(int)$o['id'], (int)$o['buyer_id'], $o['created_at'], $o['created_at']]);
    }

    /** Last $days days: paid orders and naira from Farm World vs the rest, visitors, and counts per event. */
    public static function results(int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $paid = \DB::fetchAll("SELECT o.id, o.buyer_id, o.total, o.created_at FROM orders o WHERE o.payment_status='paid' AND o.created_at >= NOW() - INTERVAL $days DAY");
        $w = ['orders' => 0, 'naira' => 0.0]; $s = ['orders' => 0, 'naira' => 0.0];
        foreach ($paid as $o) {
            if (self::isWorldOrder((int)$o['id'])) { $w['orders']++; $w['naira'] += (float)$o['total']; } else { $s['orders']++; $s['naira'] += (float)$o['total']; }
        }
        $ev = [];
        foreach (\DB::fetchAll("SELECT event, COUNT(*) n FROM world_events WHERE source='world' AND created_at >= NOW() - INTERVAL $days DAY GROUP BY event") as $r) $ev[$r['event']] = (int)$r['n'];
        $visitors = (int)\DB::fetch("SELECT COUNT(DISTINCT session) n FROM world_events WHERE event='world_enter' AND created_at >= NOW() - INTERVAL $days DAY")['n'];
        $all = $w['orders'] + $s['orders'];
        return ['days' => $days, 'world' => $w, 'site' => $s, 'events' => $ev, 'world_visitors' => $visitors,
            'world_share' => $all ? round($w['orders'] / $all * 100, 1) : 0.0,
            'go_phase_d' => $all >= 20 && $w['orders'] / max(1, $all) >= 0.10];
    }
}
