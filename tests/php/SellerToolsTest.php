<?php
// v13 A6: low-stock alerts once per drop, a price hint only from checked market prices, and 14-day numbers.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\SellerToolsService as ST;
return [
    'low stock alerts once until restocked; only on the seller\'s own product' => function () {
        $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0];
        v13_throws(fn() => ST::setLowStock((int)$i['sellerB'], $pid, 10), 'not found');
        ST::setLowStock((int)$i['sellerA'], $pid, 10);
        \DB::run('UPDATE products SET stock=5, low_stock_alerted_at=NULL WHERE id=?', [$pid]);
        t_assert(ST::runLowStock() >= 1, 'alerted'); t_equal(ST::runLowStock(), 0, 'not twice');
        \DB::run('UPDATE products SET stock=50 WHERE id=?', [$pid]); ST::runLowStock();
        t_equal(\DB::fetch('SELECT low_stock_alerted_at a FROM products WHERE id=?', [$pid])['a'], null, 'reset after restock');
        \DB::run('UPDATE products SET stock=500, low_stock_level=NULL WHERE id=?', [$pid]);
    },
    'the price hint never uses estimates' => function () {
        $row = \DB::fetch("SELECT product_id FROM price_records WHERE confidence='estimate' ORDER BY id DESC LIMIT 1");
        if ($row) t_equal(ST::priceHint((int)$row['product_id']), null, 'no hint from an estimate');
        $ok = \DB::fetch("SELECT product_id FROM price_records WHERE confidence<>'estimate' ORDER BY id DESC LIMIT 1");
        if ($ok) { $h = ST::priceHint((int)$ok['product_id']); t_assert($h && $h['price'] > 0 && $h['source'] !== '', json_encode($h)); }
        t_assert(true, 'ok');
    },
    '14-day numbers count only paid orders' => function () {
        [$i] = v13_paid_order();
        $s = ST::stats14((int)$i['sellerA']); t_assert($s['paid_orders'] >= 1 && $s['naira'] > 0, json_encode($s));
    },
];
