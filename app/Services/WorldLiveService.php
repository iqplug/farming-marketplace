<?php

namespace IqpBox\Services;

/**
 * v13 Phase B: what Farm World shows of the live market in one city, refreshed by api/world_live.php every 15 seconds.
 * prices      checked market prices (never estimates) for produce sold at this city's stalls, else the latest checked ones
 * auctions    running auctions, each placed at the seller's stall
 * group_buys  open group buys with pledged and target quantity, placed at the seller's stall
 * live_stalls stall owners who are live now
 * loads       open haulage loads that start or end in this city, without contact details
 */
final class WorldLiveService
{
    public static function forCity(int $cityId, ?int $viewerId): array
    {
        $c = \DB::fetch('SELECT id, name FROM world_cities WHERE id=?', [$cityId]);
        if (!$c) return ['prices' => [], 'auctions' => [], 'group_buys' => [], 'live_stalls' => [], 'loads' => [], 'halls' => [], 'inspection' => null, 'season' => [], 'farms' => []];
        $stallOf = "(SELECT s.id FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE s.seller_id=%s AND m.city_id=" . (int)$cityId . " ORDER BY s.id LIMIT 1)";
        $auctions = \DB::fetchAll("SELECT a.id, a.qty, a.ends_at, a.start_price, a.min_step, p.name AS product, p.unit, p.slug, " . sprintf($stallOf, 'a.seller_id') . " AS stall_id,
                (SELECT MAX(b.amount) FROM auction_bids b WHERE b.auction_id=a.id) AS top, (SELECT COUNT(*) FROM auction_bids b WHERE b.auction_id=a.id) AS bids
            FROM auctions a JOIN products p ON p.id=a.product_id JOIN users u ON u.id=a.seller_id AND u.status='active'
            WHERE a.status='open' AND a.ends_at > NOW() HAVING stall_id IS NOT NULL ORDER BY a.ends_at LIMIT 20");
        foreach ($auctions as &$a) { $a['top'] = $a['top'] !== null ? (float)$a['top'] : null; $a['bids'] = (int)$a['bids']; $a['start_price'] = (float)$a['start_price']; $a['min_step'] = (float)$a['min_step']; $a['seconds_left'] = max(0, strtotime((string)$a['ends_at']) - time()); $a['min_next'] = $a['top'] !== null ? (float)$a['top'] + (float)$a['min_step'] : (float)$a['start_price']; }
        unset($a);
        $groups = \DB::fetchAll("SELECT g.id, g.product_id, g.group_price, g.target_qty AS target, g.min_pledge, g.deadline, p.name AS product, p.unit, p.slug, " . sprintf($stallOf, 'g.seller_id') . " AS stall_id,
                (SELECT COALESCE(SUM(qty),0) FROM group_buy_pledges x WHERE x.group_buy_id=g.id AND x.status='pledged') AS pledged
            FROM group_buys g JOIN products p ON p.id=g.product_id WHERE g.status='open' AND g.deadline > NOW() HAVING stall_id IS NOT NULL ORDER BY g.deadline LIMIT 20");
        $sellerIds = array_map('intval', array_column(\DB::fetchAll('SELECT DISTINCT s.seller_id FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE m.city_id=? AND s.seller_id IS NOT NULL', [$cityId]), 'seller_id'));
        $all = PriceRecordService::latest(false);
        $all = array_values(array_filter($all, fn($r) => ($r['confidence'] ?? '') !== 'estimate'));
        $local = $sellerIds ? array_values(array_filter($all, fn($r) => in_array($r['product_id'], array_map('intval', array_column(\DB::fetchAll('SELECT id FROM products WHERE seller_id IN (' . implode(',', $sellerIds) . ')'), 'id')), false))) : [];
        $prices = array_map(fn($r) => ['name' => $r['name'], 'price' => (float)$r['market_price'], 'unit' => $r['unit'], 'date' => $r['source_date'], 'source' => $r['source_title'], 'url' => $r['source_url'], 'confidence' => $r['confidence'], 'region' => $r['region']],
            array_slice($local ?: $all, 0, 8));
        $loads = array_map(fn($l) => array_diff_key($l, array_flip(['yours', 'my_quote'])) + ['my_quote' => $l['my_quote']], array_slice(HaulageService::board($viewerId, (string)$c['name']), 0, 8));
        foreach ($groups as &$g) { foreach (['target', 'pledged', 'group_price', 'min_pledge'] as $k) $g[$k] = (float)$g[$k]; } unset($g);
        // v13 Phase C: cooperative halls, the quality corner (only with an inspection partner), crops in season, sellers with a farm page
        $season = array_map(fn($r) => ['crop' => $r['crop'], 'region' => $r['region'], 'keywords' => array_values(array_filter(explode(',', (string)$r['keywords']))), 'url' => $r['source_url']], dbTableExists('harvest_calendar') ? HarvestService::inSeason() : []);
        $farms = $sellerIds && dbTableExists('farm_profiles') ? array_map('intval', array_column(\DB::fetchAll('SELECT seller_id FROM farm_profiles WHERE seller_id IN (' . implode(',', $sellerIds) . ')'), 'seller_id')) : [];
        return ['prices' => $prices, 'auctions' => $auctions, 'group_buys' => $groups, 'live_stalls' => LiveStallService::forCity($cityId), 'loads' => $loads,
            'halls' => dbTableExists('cooperatives') ? CooperativeService::hallsForCity($cityId) : [], 'inspection' => PartnerService::enabled()['inspection'] ?? null,
            'season' => $season, 'farms' => $farms];
    }
}
