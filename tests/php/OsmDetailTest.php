<?php
// v15.5: Farm World building detail from OpenStreetMap, fetched on the server and saved as a static file per city.
use IqpBox\Services\OsmDetailService as O;
if (!function_exists('ot_eq')) {
    function ot_eq($a, $b, string $m = 'value') { t_equal($a, $b, $m); }
    function ot_t($c, string $m = 'expected true') { t_assert((bool)$c, $m); }
    function ot_f($c, string $m = 'expected false') { t_assert(!$c, $m); }
}

if (!function_exists('osm_scratch')) {
    function osm_scratch(): string {
        $d = sys_get_temp_dir() . '/osm-' . bin2hex(random_bytes(4)); mkdir($d . '/world/tiles', 0777, true);
        file_put_contents($d . '/world/tiles/testville.json', json_encode(['origin' => [7.4, 3.9], 'radius' => 2000, 'roads' => [], 'buildings' => []]));
        file_put_contents($d . '/world/tiles/index.json', json_encode(['tiles' => ['testville', 'other']]));
        O::$root = $d; return $d;
    }
    function osm_sample(): string {
        $sq = fn($la, $lo, $s) => [['lat' => $la, 'lon' => $lo], ['lat' => $la, 'lon' => $lo + $s], ['lat' => $la + $s, 'lon' => $lo + $s], ['lat' => $la + $s, 'lon' => $lo], ['lat' => $la, 'lon' => $lo]];
        return json_encode(['elements' => [
            ['type' => 'way', 'tags' => ['building' => 'apartments', 'building:levels' => '5', 'roof:shape' => 'flat', 'name' => 'Cocoa House', 'roof:colour' => '#A0522D'], 'geometry' => $sq(7.4, 3.9, 0.0002)],
            ['type' => 'way', 'tags' => ['building' => 'yes', 'amenity' => 'place_of_worship', 'religion' => 'muslim', 'height' => '12 m'], 'geometry' => $sq(7.401, 3.901, 0.0001)],
            ['type' => 'way', 'tags' => ['building' => 'house'], 'geometry' => [['lat' => 7.4, 'lon' => 3.9], ['lat' => 7.4, 'lon' => 3.9001], ['lat' => 7.4, 'lon' => 3.9]]],
            ['type' => 'node', 'lat' => 7.3995, 'lon' => 3.9005],
            ['type' => 'node', 'lat' => 7.401, 'lon' => 3.899, 'tags' => ['amenity' => 'bank', 'name' => 'First Bank']],
        ]]);
    }
}

return [
    'converts buildings to tile metres with their type, storeys, height, roof and name' => function () {
        $o = O::convert(json_decode(osm_sample(), true)['elements'], 7.4, 3.9);
        ot_eq(count($o['buildings']), 2, 'two drawable buildings (the 2-point one is skipped)');
        $a = $o['buildings'][0];
        ot_eq($a['t'], 'apartments'); ot_eq($a['l'], 5); ot_eq($a['r'], 'flat'); ot_eq($a['n'], 'Cocoa House'); ot_eq($a['rc'], '#a0522d');
        ot_eq(count($a['p']), 4, 'closed ring stored without the repeated point');
        ot_eq($a['p'][0], [0.0, 0.0]); ot_t(abs($a['p'][1][0] - 22.1) < 0.2, 'east is +x'); ot_t($a['p'][2][1] < 0, 'north is -z');
        ot_eq($o['buildings'][1]['t'], 'mosque'); ot_eq($o['buildings'][1]['h'], 12.0);
        ot_eq(count($o['trees']), 1); ot_eq($o['places'][0]['n'], 'First Bank'); ot_eq($o['places'][0]['k'], 'amenity:bank');
    },
    'ensure fetches once, saves a static file and reports its address' => function () {
        $d = osm_scratch(); $calls = 0;
        O::$http = function (string $q) use (&$calls) { $calls++; ot_t(str_contains($q, 'around:2000,7.4,3.9'), 'query uses the tile origin and radius'); return osm_sample(); };
        $s = O::ensure('testville'); ot_t($s['ready']); ot_t(str_starts_with($s['url'], 'world/tiles/live/testville.json?v='));
        O::ensure('testville'); ot_eq($calls, 1, 'second call serves the saved file');
        $j = json_decode(file_get_contents($d . '/world/tiles/live/testville.json'), true); ot_eq(count($j['buildings']), 2);
        O::$http = null; O::$root = null;
    },
    'a failed fetch is not retried for an hour, and bad slugs are refused' => function () {
        osm_scratch(); $calls = 0;
        O::$http = function () use (&$calls) { $calls++; return null; };
        ot_f(O::ensure('testville')['ready']); ot_f(O::ensure('testville')['ready']); ot_eq($calls, 1);
        ot_f(O::ensure('nowhere')['ready'], 'a city without a tile has no detail');
        $threw = false; try { O::ensure('../etc'); } catch (\InvalidArgumentException $e) { $threw = true; } ot_t($threw);
        O::$http = null; O::$root = null;
    },
    'the daily list holds cities that are missing or old' => function () {
        $d = osm_scratch(); O::$http = fn() => osm_sample(); O::refresh('testville');
        ot_eq(O::stale(5), ['other']);
        touch($d . '/world/tiles/live/testville.json', time() - 31 * 86400); ot_eq(O::stale(5), ['other', 'testville'], 'missing first, then the oldest');
        O::$http = null; O::$root = null;
    },
];
