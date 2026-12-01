<?php
use IqpBox\Services\WorldService;
return [
    'online counts only real presence rows' => function () {
        $c = \DB::fetch('SELECT id FROM world_cities ORDER BY id LIMIT 1'); $cid = (int)$c['id'];
        \DB::run('DELETE FROM world_presence WHERE city_id=?', [$cid]);
        $w = new WorldService();
        $a = $w->sync('t-pk-a', null, 'Visitor A', ['skin' => 0, 'outfit' => 0, 'hat' => 0], $cid, 0, 0, 0, 0);
        t_equal($a['online'], 1, 'one visitor');
        t_equal(count($a['peers']), 0, 'no other people');
        $b = $w->sync('t-pk-b', null, 'Visitor B', ['skin' => 0, 'outfit' => 0, 'hat' => 0], $cid, 1, 1, 0, 0);
        t_equal($b['online'], 2, 'two visitors');
        t_equal(count($b['peers']), 1, 'one other person');
        \DB::run("DELETE FROM world_presence WHERE pkey IN ('t-pk-a','t-pk-b')");
    },
    'live stall marker needs the real seller present' => function () {
        $f = t_db_reset_fixture();
        $st = \DB::fetch('SELECT s.id, m.city_id FROM world_stalls s JOIN world_markets m ON m.id=s.market_id WHERE s.seller_id=?', [$f['sellerA']]);
        $cid = (int)$st['city_id']; \DB::run('DELETE FROM world_presence WHERE city_id=?', [$cid]);
        $w = new WorldService();
        t_assert(!in_array((int)$st['id'], $w->sync('t-pk-c', null, 'Guest', ['skin' => 0, 'outfit' => 0, 'hat' => 0], $cid, 0, 0, 0, 0)['live_stalls'], true), 'not live without seller');
        t_assert(in_array((int)$st['id'], $w->sync('t-pk-d', $f['sellerA'], 'Amaka', ['skin' => 0, 'outfit' => 0, 'hat' => 0], $cid, 0, 0, 0, 0)['live_stalls'], true), 'live with seller');
        \DB::run("DELETE FROM world_presence WHERE pkey IN ('t-pk-c','t-pk-d')");
    },
];
