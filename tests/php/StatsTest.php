<?php
use IqpBox\Services\StatsService;
$setFloor = fn(int $n) => \DB::run("INSERT INTO app_settings (setting_key,setting_value) VALUES ('stats_min_display',?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)", [(string)$n]);
return [
    'a number below the floor is hidden' => function () use ($setFloor) {
        t_db_reset_fixture();
        $raw = StatsService::raw();
        $setFloor($raw['sellers'] + 1);
        t_equal(StatsService::homepage(true)['sellers'], null, 'hidden');
        $setFloor(10);
    },
    'a number at the floor is shown as counted' => function () use ($setFloor) {
        $raw = StatsService::raw();
        $setFloor(max(1, $raw['products']));
        t_equal(StatsService::homepage(true)['products'], $raw['products'], 'shown');
        $setFloor(10);
    },
    'sellers counts active sellers with at least one live product' => function () {
        $f = t_db_reset_fixture();
        $before = StatsService::raw()['sellers'];
        \DB::run('UPDATE products SET status="inactive" WHERE seller_id=?', [$f['sellerB']]);
        t_equal(StatsService::raw()['sellers'], $before - 1, 'seller without live products not counted');
        t_db_reset_fixture();
    },
    'paid orders counts paid only' => function () {
        $n = (int)\DB::fetch("SELECT COUNT(*) n FROM orders WHERE payment_status='paid'")['n'];
        t_equal(StatsService::raw()['paid_orders'], $n, 'paid orders');
    },
];
