<?php

namespace IqpBox\Repositories;

use IqpBox\Services\CacheService;

final class MarketReadRepository
{
    private const CACHE_LATEST = 'market_latest_prices';
    private const CACHE_CROPS = 'market_crops_list';

    public function latestPricesCached(int $ttl = 120): array
    {
        return CacheService::instance()->remember(self::CACHE_LATEST, $ttl, fn (): array => $this->latestPrices());
    }

    public function cropsCached(int $ttl = 300): array
    {
        return CacheService::instance()->remember(self::CACHE_CROPS, $ttl, fn (): array => $this->crops());
    }

    public static function bustCache(): void
    {
        $cache = CacheService::instance();
        $cache->delete(self::CACHE_LATEST);
        $cache->delete(self::CACHE_CROPS);
    }

    /** Latest admin-entered price per crop (table market_prices: crop, price, change_amt, trend, volume, recorded_at). */
    public function latestPrices(): array
    {
        if (!dbTableExists('market_prices')) {
            return [];
        }
        $rows = \DB::fetchAll(
            'SELECT m1.crop, m1.price, m1.change_amt AS `change`, m1.trend, m1.volume, m1.recorded_at, m1.source
             FROM market_prices m1
             INNER JOIN (SELECT crop, MAX(id) AS mid FROM market_prices GROUP BY crop) m2 ON m1.id = m2.mid
             ORDER BY m1.crop ASC
             LIMIT 120'
        );
        // Every price says where it came from and when; older than 7 days is marked stale.
        $cut = time() - 7 * 86400;
        foreach ($rows as &$r) {
            $r['stale'] = strtotime((string)$r['recorded_at']) < $cut;
            // v15.26: what the crop sells for on IQP right now (median of 3+ live listings sold by the kg), beside the market price
            $r['iqp_now'] = \IqpBox\Services\MarketPriceFeed::listingMedian((string)$r['crop']);
            $r['per'] = preg_match('/crate/i', (string)$r['crop']) ? 'crate' : (preg_match('/litre/i', (string)$r['crop']) ? 'litre' : 'kg');
        }
        return $rows;
    }

    public function crops(): array
    {
        if (!dbTableExists('market_prices')) {
            return [];
        }
        return \DB::fetchAll('SELECT DISTINCT crop FROM market_prices ORDER BY crop ASC');
    }
}
