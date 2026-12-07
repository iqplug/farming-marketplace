<?php
// Market days in Farm World (v12 Next).
use IqpBox\Services\MarketDayService as MD;
$setup = function () {
    $i = t_db_reset_fixture();
    $m = \DB::fetch('SELECT m.id, m.city_id FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE s.seller_id=? LIMIT 1', [$i['sellerA']]);
    \DB::run("DELETE s FROM market_day_sellers s JOIN market_days d ON d.id=s.market_day_id WHERE d.title LIKE 'TEST %'"); \DB::run("DELETE FROM market_days WHERE title LIKE 'TEST %'");
    return [$i, (int)$m['id'], (int)$m['city_id']];
};
return [
    'staff schedule a market day and sellers with a stall there are told' => function () use ($setup) {
        [$i, $mid, $city] = $setup(); $before = (int)\DB::fetch('SELECT COUNT(*) n FROM notifications WHERE user_id=?', [$i['sellerA']])['n'];
        $id = MD::schedule($i['superadmin'], $mid, 'TEST Garri day', date('Y-m-d H:i', time() + 86400), date('Y-m-d H:i', time() + 86400 + 6 * 3600), 'Fresh garri');
        t_assert($id > 0, 'saved'); t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM notifications WHERE user_id=?', [$i['sellerA']])['n'], $before + 1, 'seller told');
        $c = MD::forCity($city); t_equal($c[0]['title'], 'TEST Garri day', 'shown in the city'); t_assert(!$c[0]['live'], 'not live yet');
    },
    'bad times are refused' => function () use ($setup) {
        [$i, $mid] = $setup(); $now = time();
        foreach ([[$now + 3600, $now], [$now - 7200, $now - 3600], [$now, $now + 5 * 86400]] as [$s, $e]) {
            $threw = false; try { MD::schedule($i['superadmin'], $mid, 'TEST bad', date('Y-m-d H:i', $s), date('Y-m-d H:i', $e)); } catch (\DomainException $x) { $threw = true; }
            t_assert($threw, date('c', $s) . ' → ' . date('c', $e));
        }
    },
    'a running day is live and lists the sellers who joined with their offer' => function () use ($setup) {
        [$i, $mid, $city] = $setup();
        $id = MD::schedule($i['superadmin'], $mid, 'TEST Pepper day', date('Y-m-d H:i', time() - 600), date('Y-m-d H:i', time() + 3600));
        MD::join($i['sellerA'], $id, '5% off 50kg bags'); MD::join($i['sellerA'], $id, '10% off 50kg bags');
        $d = array_values(array_filter(MD::forCity($city), fn($x) => $x['id'] == $id))[0];
        t_assert($d['live'], 'live'); t_equal(count($d['sellers']), 1, 'joined once'); t_equal($d['sellers'][0]['offer'], '10% off 50kg bags', 'offer updated');
        t_assert($d['sellers'][0]['stall_id'] !== null, 'stall to walk to');
        MD::cancel($id); t_equal(array_values(array_filter(MD::forCity($city), fn($x) => $x['id'] == $id)), [], 'cancelled days disappear');
        $threw = false; try { MD::join($i['sellerB'], $id, ''); } catch (\DomainException $x) { $threw = true; } t_assert($threw, 'cannot join a cancelled day');
    },
    '(cleanup)' => function () use ($setup) { $setup(); t_assert(true, ''); },
];
