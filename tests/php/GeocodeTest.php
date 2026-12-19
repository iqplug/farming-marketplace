<?php
// v15.6: address search for the delivery-place and pickup-point maps (Nominatim through the server, cached).
use IqpBox\Services\GeocodeService as G;

return [
    'searches within the country, returns names and coordinates, and caches the answer' => function () {
        $d = sys_get_temp_dir() . '/geo-' . bin2hex(random_bytes(4)); G::$cacheDir = $d; $calls = 0; $seen = '';
        G::$http = function (string $url) use (&$calls, &$seen) { $calls++; $seen = $url;
            return json_encode([['display_name' => 'Bodija Market, Ibadan North, Oyo State, Nigeria', 'lat' => '7.4352000', 'lon' => '3.9133000'], ['display_name' => 'x']]); };
        $r = G::search('  Bodija   market ');
        t_equal(count($r), 1, 'rows without coordinates are skipped');
        t_equal($r[0], ['name' => 'Bodija Market, Ibadan North, Oyo State, Nigeria', 'lat' => 7.4352, 'lng' => 3.9133], 'first result');
        t_assert(str_contains($seen, 'countrycodes=ng') && str_contains($seen, 'q=Bodija+market'), $seen);
        G::search('bodija MARKET'); t_equal($calls, 1, 'same search (any case) comes from the cache');
        G::$http = null; G::$cacheDir = null;
    },
    'too-short searches and a silent service give clear messages' => function () {
        G::$cacheDir = sys_get_temp_dir() . '/geo-' . bin2hex(random_bytes(4)); G::$http = fn() => null;
        $m = ''; try { G::search('ab'); } catch (\DomainException $e) { $m = $e->getMessage(); } t_assert(str_contains($m, 'at least 3'), $m);
        $m = ''; try { G::search('Mokola roundabout'); } catch (\RuntimeException $e) { $m = $e->getMessage(); } t_assert(str_contains($m, 'Tap the map'), $m);
        G::$http = null; G::$cacheDir = null;
    },
];
