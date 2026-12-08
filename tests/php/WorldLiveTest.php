<?php
// v13 Phase B data: one city payload with checked prices (never estimates), auctions and group buys placed at stalls,
// live stalls, and open haulage loads for the motor park (no phone numbers).
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\WorldLiveService as WL;
return [
    'the city payload has each feature, placed at real stalls, with no private details' => function () {
        $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0];
        \DB::run("UPDATE products SET stock=500, status='active' WHERE id=?", [$pid]);
        \DB::run("UPDATE auctions SET status='cancelled' WHERE product_id=? AND status='open'", [$pid]);
        \DB::run("UPDATE group_buys SET status='cancelled' WHERE product_id=? AND status='open'", [$pid]);
        $aid = \IqpBox\Services\AuctionService::create((int)$i['sellerA'], $pid, 10, 800, 50, date('Y-m-d H:i:s', time() + 3600));
        $p = \DB::fetch('SELECT price FROM products WHERE id=?', [$pid]);
        \IqpBox\Services\GroupBuyService::create((int)$i['sellerA'], $pid, round((float)$p['price'] * 0.9, 2), 20, 2, date('c', time() + 86400));
        $city = \DB::fetch('SELECT c.id, c.name FROM world_stalls s JOIN world_markets m ON m.id=s.market_id JOIN world_cities c ON c.id=m.city_id WHERE s.seller_id=? LIMIT 1', [$i['sellerA']]);
        \DB::run("UPDATE haulage_loads SET status='cancelled' WHERE status='open' AND cargo LIKE 'WL test%'");
        \IqpBox\Services\HaulageService::post((int)$i['buyer'], ['from_place' => $city['name'], 'to_place' => 'Lagos', 'cargo' => 'WL test garri', 'weight_kg' => 1000, 'pickup_date' => date('Y-m-d', time() + 86400)]);
        $d = WL::forCity((int)$city['id'], null);
        $a = array_values(array_filter($d['auctions'], fn($x) => (int)$x['id'] === $aid));
        t_assert($a && (int)$a[0]['stall_id'] > 0, 'auction placed at a stall');
        $g = array_values(array_filter($d['group_buys'], fn($x) => (int)$x['product_id'] === $pid));
        t_assert($g && (int)$g[0]['stall_id'] > 0 && (float)$g[0]['target'] === 20.0, 'group buy placed at a stall');
        $l = array_values(array_filter($d['loads'], fn($x) => str_starts_with($x['cargo'], 'WL test')));
        t_assert($l && !isset($l[0]['phone']) && !str_contains(json_encode($l), '+234'), 'load listed without phone');
        foreach ($d['prices'] as $r) t_assert($r['confidence'] !== 'estimate', 'no estimates on the board');
        t_assert(isset($d['live_stalls']), 'live stalls key');
    },
];
