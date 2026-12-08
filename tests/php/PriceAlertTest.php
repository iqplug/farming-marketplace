<?php
use IqpBox\Services\PriceAlertService as PA;
// A price alert fires once when a live product's price reaches the buyer's target, then closes.
return [
    'price alert notifies once when the price reaches the target' => function () {
        $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0]; $buyer = (int)$i['buyer'];
        \DB::run('DELETE FROM price_alerts WHERE user_id=?', [$buyer]);
        $price = (float)\DB::fetch('SELECT price FROM products WHERE id=?', [$pid])['price'];
        \DB::run('INSERT INTO price_alerts (user_id, product_id, target_price, active) VALUES (?,?,?,1)', [$buyer, $pid, $price - 1]);
        $n0 = (int)\DB::fetch("SELECT COUNT(*) n FROM notifications WHERE user_id=? AND title LIKE 'Price alert:%'", [$buyer])['n'];
        PA::runDue();
        t_assert((int)\DB::fetch("SELECT COUNT(*) n FROM notifications WHERE user_id=? AND title LIKE 'Price alert:%'", [$buyer])['n'] === $n0, 'no alert while the price is above the target');
        \DB::run('UPDATE products SET price=? WHERE id=?', [$price - 1, $pid]);
        PA::runDue(); PA::runDue();
        t_assert((int)\DB::fetch("SELECT COUNT(*) n FROM notifications WHERE user_id=? AND title LIKE 'Price alert:%'", [$buyer])['n'] === $n0 + 1, 'exactly one notification');
        t_assert((int)\DB::fetch('SELECT active FROM price_alerts WHERE user_id=? AND product_id=?', [$buyer, $pid])['active'] === 0, 'alert closed after it fires');
        \DB::run('UPDATE products SET price=? WHERE id=?', [$price, $pid]);
    },
];
