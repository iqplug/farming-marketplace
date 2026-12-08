<?php
// v13 measurement: Farm World events and the Farm World vs 2D results (section 9 of the v13 prompt).
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\WorldEventService as WE;
return [
    'only known events are kept, with a valid session; no IP address column' => function () {
        t_assert(WE::record('abcdef0123456789', null, 1, 'world_enter', null) === true, 'kept');
        t_assert(WE::record('abcdef0123456789', null, 1, 'hack', null) === false, 'unknown event dropped');
        t_assert(WE::record('short', null, 1, 'world_enter', null) === false, 'bad session dropped');
        $cols = array_column(\DB::fetchAll('SHOW COLUMNS FROM world_events'), 'Field');
        t_assert(!array_intersect(['ip', 'ip_address', 'user_agent'], $cols), 'no IP stored');
    },
    'a paid order counts as from Farm World only when its product was added to cart in the world first' => function () {
        [$i, $oid, $ref] = v13_paid_order();
        $pid = (int)$i['products']['sellerA'][0];
        \DB::run('DELETE FROM world_events WHERE user_id=? AND event="add_to_cart"', [$i['buyer']]);
        t_assert(!WE::isWorldOrder($oid), 'not before');
        WE::record('abcdef0123456789', (int)$i['buyer'], 1, 'add_to_cart', $pid, 'site');
        \DB::run('UPDATE world_events SET created_at = NOW() - INTERVAL 1 MINUTE WHERE user_id=?', [$i['buyer']]);
        \DB::run('UPDATE orders SET created_at = NOW() WHERE id=?', [$oid]);
        t_assert(!WE::isWorldOrder($oid), 'a site cart add does not count');
        WE::record('abcdef0123456789', (int)$i['buyer'], 1, 'add_to_cart', $pid);
        \DB::run('UPDATE world_events SET created_at = NOW() - INTERVAL 1 MINUTE WHERE user_id=?', [$i['buyer']]);
        t_assert(WE::isWorldOrder($oid), 'counted');
        $r = WE::results(30); t_assert($r['world']['orders'] >= 1 && isset($r['site']['orders'], $r['events']['add_to_cart']), json_encode($r));
    },
];
