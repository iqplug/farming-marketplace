<?php

namespace IqpBox\Services;

/**
 * Homepage numbers, counted from the database. A number below `stats_min_display` (default 10) is returned as null
 * so the page shows an invitation instead of a tiny or invented figure. Cached for 5 minutes.
 */
final class StatsService
{
    private const SELLER_ROLES = "'farmer','wholesaler','seller'";

    /** The counts as they are, uncached. */
    public static function raw(): array
    {
        $n = fn(string $sql) => (int)(\DB::fetch($sql)['n'] ?? 0);
        $out = [
            'sellers' => $n("SELECT COUNT(DISTINCT u.id) n FROM users u JOIN products p ON p.seller_id=u.id AND p.status='active'
                             WHERE LOWER(u.status)='active' AND u.role IN (" . self::SELLER_ROLES . ")"),
            'products' => $n("SELECT COUNT(*) n FROM products WHERE status='active'"),
            'paid_orders' => $n("SELECT COUNT(*) n FROM orders WHERE payment_status='paid'"),
            'states' => 0,
        ];
        if (dbTableExists('world_stalls') && dbTableExists('world_cities')) {
            $out['states'] = $n("SELECT COUNT(DISTINCT c.region_code) n FROM world_stalls s JOIN world_markets m ON m.id=s.market_id JOIN world_cities c ON c.id=m.city_id WHERE c.region_code IS NOT NULL");
        }
        return $out;
    }

    public static function homepage(bool $fresh = false): array
    {
        $calc = function (): array {
            $floor = (int)(\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='stats_min_display'")['v'] ?? 10);
            $floor = max(1, $floor ?: 10);
            return array_map(fn($v) => $v >= $floor ? $v : null, self::raw());
        };
        return $fresh ? $calc() : CacheService::instance()->remember('home_stats_v1', 300, $calc);
    }
}
