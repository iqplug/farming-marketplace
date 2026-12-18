<?php
// v13 A3: saved baskets and repeat orders. A due basket goes into the cart with a notice; nothing is ever charged.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\BasketService as BK;
return [
    'save from a past order, then reorder into the cart with price changes shown' => function () {
        [$i, $oid, $ref] = v13_paid_order(3); $b = (int)$i['buyer']; $pid = (int)$i['products']['sellerA'][0];
        \DB::run('DELETE FROM cart WHERE user_id=?', [$b]);
        \DB::run('DELETE FROM saved_baskets WHERE buyer_id=?', [$b]);   // earlier runs' baskets would hit the 20-basket limit
        v13_throws(fn() => BK::fromOrder((int)$i['sellerB'], $ref, 'Weekly'), 'not found');
        $id = BK::fromOrder($b, $ref, 'Weekly garri');
        $old = (float)\DB::fetch('SELECT price FROM products WHERE id=?', [$pid])['price'];
        \DB::run('UPDATE products SET price=? WHERE id=?', [round($old * 1.2, 2), $pid]);
        $r = BK::toCart($b, $id);
        t_equal([(int)\DB::fetch('SELECT qty FROM cart WHERE user_id=? AND product_id=?', [$b, $pid])['qty'], count($r['price_changes'])], [3, 1], 'in cart, change flagged');
        \DB::run('UPDATE products SET price=? WHERE id=?', [$old, $pid]);
        v13_throws(fn() => BK::toCart((int)$i['sellerB'], $id), 'not found');
    },
    'a scheduled basket fills the cart when due and moves to the next date; out of stock is skipped' => function () {
        [$i, $oid, $ref] = v13_paid_order(); $b = (int)$i['buyer']; $pid = (int)$i['products']['sellerA'][0];
        \DB::run('DELETE FROM cart WHERE user_id=?', [$b]);
        \DB::run('DELETE FROM saved_baskets WHERE buyer_id=?', [$b]);   // earlier runs' baskets would hit the 20-basket limit
        $id = BK::fromOrder($b, $ref, 'Fortnightly');
        BK::setSchedule($b, $id, 'biweekly');
        \DB::run('UPDATE saved_baskets SET next_run_at = NOW() - INTERVAL 1 MINUTE WHERE id=?', [$id]);
        \DB::run('UPDATE products SET stock=0 WHERE id=?', [$pid]);
        $ordersBefore = (int)\DB::fetch('SELECT COUNT(*) n FROM orders WHERE buyer_id=?', [$b])['n'];
        $n = BK::runDue(); t_assert($n >= 1, 'ran');
        t_equal(\DB::fetch('SELECT COUNT(*) n FROM cart WHERE user_id=?', [$b])['n'], 0, 'out of stock skipped');
        $days = (int)\DB::fetch('SELECT DATEDIFF(next_run_at, NOW()) d FROM saved_baskets WHERE id=?', [$id])['d'];
        t_assert($days >= 13 && $days <= 14, 'next in 2 weeks: ' . $days);
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM orders WHERE buyer_id=?', [$b])['n'], $ordersBefore, 'no order created');
        \DB::run('UPDATE products SET stock=500 WHERE id=?', [$pid]);
    },
    'spend report groups paid orders by month' => function () {
        [$i] = v13_paid_order();
        $r = BK::spend((int)$i['buyer'], 6);
        t_assert(count($r) >= 1 && isset($r[0]['month'], $r[0]['total']), json_encode($r));
    },
];
