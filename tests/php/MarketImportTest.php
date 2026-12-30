<?php
use IqpBox\Services\MarketImportService as MI;
// v14: markets from OpenStreetMap are added as "to be confirmed", never duplicated, and keep a link to their source.
return [
    'OpenStreetMap markets are added unverified with their source; names already listed are skipped' => function () {
        $c = \DB::fetch("SELECT id, lat, lng FROM world_cities WHERE slug='ibadan'");
        \DB::run("DELETE FROM world_markets WHERE city_id=? AND source IN ('osm_node','osm_way')", [$c['id']]);
        $existing = \DB::fetch('SELECT name FROM world_markets WHERE city_id=? LIMIT 1', [$c['id']])['name'];
        MI::$http = function ($url, $body) use ($existing) {
            t_assert(str_contains($url, 'overpass') && str_contains($body, 'amenity"="marketplace') && str_contains($body, 'around:15000'), 'asks Overpass for named marketplaces near the city');
            return json_encode(['elements' => [
                ['type' => 'node', 'id' => 9000000001, 'lat' => 7.41, 'lon' => 3.90, 'tags' => ['amenity' => 'marketplace', 'name' => 'Test Oja Market']],
                ['type' => 'way', 'id' => 9000000002, 'center' => ['lat' => 7.42, 'lon' => 3.91], 'tags' => ['amenity' => 'marketplace', 'name' => 'Test Way Market']],
                ['type' => 'node', 'id' => 9000000003, 'lat' => 7.43, 'lon' => 3.92, 'tags' => ['amenity' => 'marketplace', 'name' => $existing]],
                ['type' => 'node', 'id' => 9000000004, 'lat' => 7.44, 'lon' => 3.93, 'tags' => ['amenity' => 'marketplace']],
            ]]); };
        try {
            $r = MI::fromOsm((int)$c['id']);
            t_equal([$r['found'], $r['added'], $r['skipped']], [4, 2, 2], 'two new, one already listed, one without a name');
            $rows = \DB::fetchAll("SELECT name, verified, active, source, osm_id, lat FROM world_markets WHERE city_id=? AND source IN ('osm_node','osm_way') ORDER BY osm_id", [$c['id']]);
            t_equal(array_column($rows, 'name'), ['Test Oja Market', 'Test Way Market'], 'names as mapped');
            t_assert(array_sum(array_map('intval', array_column($rows, 'verified'))) === 0, 'to be confirmed until staff verify');
            t_equal((float)$rows[1]['lat'], 7.42, 'a way uses its centre');
            t_equal(MI::osmUrl($rows[1]['source'], $rows[1]['osm_id']), 'https://www.openstreetmap.org/way/9000000002', 'link to the source');
            t_equal(MI::fromOsm((int)$c['id'])['added'], 0, 'running it again adds nothing');
        } finally { MI::$http = null; \DB::run("DELETE FROM world_markets WHERE city_id=? AND source IN ('osm_node','osm_way')", [$c['id']]); }
    },
    'no answer from OpenStreetMap is an error, not an empty success' => function () {
        MI::$http = fn($u, $b) => null; $c = \DB::fetch("SELECT id FROM world_cities WHERE slug='ibadan'");
        $msg = '';
        try { MI::fromOsm((int)$c['id']); } catch (\RuntimeException $e) { $msg = $e->getMessage(); } finally { MI::$http = null; }
        t_assert(str_contains($msg, 'did not answer'), 'error says OpenStreetMap did not answer');
    },
    'a city sends every active market, the first four forming the square' => function () {
        $c = \DB::fetch("SELECT id FROM world_cities WHERE slug='ibadan'");
        \DB::run("DELETE FROM world_markets WHERE city_id=? AND slug LIKE 'v14-grid-%'", [$c['id']]);
        for ($k = 0; $k < 7; $k++) \DB::run("INSERT INTO world_markets (city_id, slug, name, kind, market_days, slots, active, verified, source) VALUES (?,?,?,'open_market','Daily',12,1,0,'test')", [$c['id'], 'v14-grid-' . $k, 'Grid Test Market ' . $k]);
        try {
            $city = (new \IqpBox\Services\WorldService())->city('ibadan');
            $n = (int)\DB::fetch("SELECT COUNT(*) n FROM world_markets WHERE city_id=? AND active=1 AND kind <> 'grand'", [$c['id']])['n'];  // the Grand Market is shown on its own (v15.18)
            t_equal(count($city['markets']), min($n, \IqpBox\Services\WorldService::MAX_MARKETS), 'all active markets');
            t_equal(array_sum(array_column($city['markets'], 'square')), 4, 'four in the square');
            t_assert((int)$city['markets'][0]['claimed'] >= (int)end($city['markets'])['claimed'], 'markets with stalls come first');
        } finally { \DB::run("DELETE FROM world_markets WHERE city_id=? AND slug LIKE 'v14-grid-%'", [$c['id']]); }
    },
];
