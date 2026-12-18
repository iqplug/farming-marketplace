<?php
// Auctions (v12 Later): a seller auctions a lot of a product with a per-unit start price and step; buyers bid per unit;
// a bid in the last 2 minutes extends the clock; at the end the top bidder gets a normal unpaid order for the lot.
use IqpBox\Services\AuctionService as AU;
$fresh = function () {
    $i = t_db_reset_fixture(); $pid = (int)$i['products']['sellerA'][0];
    \DB::run("UPDATE auctions SET status='cancelled' WHERE product_id=? AND status IN ('open','closing')", [$pid]);
    \DB::run('UPDATE products SET stock=500, price=1000, status="active" WHERE id=?', [$pid]);
    return [$i, $pid];
};
$throws = function (callable $f, string $needle) { try { $f(); } catch (\DomainException $e) { t_assert(str_contains($e->getMessage(), $needle), $e->getMessage()); return; } t_assert(false, 'no error for ' . $needle); };
return [
    'sellers auction only their own stock, with sensible prices and times' => function () use ($fresh, $throws) {
        [$i, $pid] = $fresh();
        $later = date('Y-m-d H:i:s', time() + 3600);
        $throws(fn() => AU::create((int)$i['sellerB'], $pid, 10, 800, 50, $later), 'own');
        $throws(fn() => AU::create((int)$i['sellerA'], $pid, 900, 800, 50, $later), 'stock');
        $throws(fn() => AU::create((int)$i['sellerA'], $pid, 10, 0, 50, $later), 'start');
        $throws(fn() => AU::create((int)$i['sellerA'], $pid, 10, 800, 50, date('Y-m-d H:i:s', time() + 60)), '10 minutes');
        $id = AU::create((int)$i['sellerA'], $pid, 10, 800, 50, $later);
        t_assert($id > 0, 'created');
        $throws(fn() => AU::create((int)$i['sellerA'], $pid, 10, 800, 50, $later), 'already');
    },
    'bids must beat the top bid by the step; the seller cannot bid' => function () use ($fresh, $throws) {
        [$i, $pid] = $fresh();
        $id = AU::create((int)$i['sellerA'], $pid, 10, 800, 50, date('Y-m-d H:i:s', time() + 3600));
        $throws(fn() => AU::bid((int)$i['sellerA'], $id, 900), 'own');
        $throws(fn() => AU::bid((int)$i['buyer'], $id, 799), '800');
        AU::bid((int)$i['buyer'], $id, 800);
        $throws(fn() => AU::bid((int)$i['sellerB'], $id, 820), '850');
        AU::bid((int)$i['sellerB'], $id, 850);
        $v = AU::forProduct($pid, (int)$i['buyer']);
        t_equal([$v['top'], $v['bids'], $v['min_next'], $v['you_lead']], [850.0, 2, 900.0, false], 'view for the outbid buyer');
        $throws(fn() => AU::cancel((int)$i['sellerA'], $id), 'bids');
    },
    'a late bid adds time so nobody is sniped' => function () use ($fresh) {
        [$i, $pid] = $fresh();
        $id = AU::create((int)$i['sellerA'], $pid, 10, 800, 50, date('Y-m-d H:i:s', time() + 3600));
        \DB::run('UPDATE auctions SET ends_at = NOW() + INTERVAL 30 SECOND WHERE id=?', [$id]);
        AU::bid((int)$i['buyer'], $id, 800);
        $left = (int)\DB::fetch('SELECT TIMESTAMPDIFF(SECOND, NOW(), ends_at) s FROM auctions WHERE id=?', [$id])['s'];
        t_assert($left >= 110 && $left <= 121, 'about 2 minutes left now: ' . $left);
    },
    'at the end the top bidder gets an unpaid order for the lot and stock is reserved' => function () use ($fresh) {
        [$i, $pid] = $fresh();
        $id = AU::create((int)$i['sellerA'], $pid, 10, 800, 50, date('Y-m-d H:i:s', time() + 3600));
        AU::bid((int)$i['sellerB'], $id, 800); AU::bid((int)$i['buyer'], $id, 900);
        \DB::run('UPDATE auctions SET ends_at = NOW() - INTERVAL 1 SECOND WHERE id=?', [$id]);
        $n = AU::closeDue(); t_assert($n['sold'] >= 1, json_encode($n));
        $a = \DB::fetch('SELECT * FROM auctions WHERE id=?', [$id]);
        t_equal([$a['status'], (int)$a['winner_id'], (float)$a['win_price']], ['sold', (int)$i['buyer'], 900.0], 'sold to the top bid');
        $o = \DB::fetch('SELECT o.buyer_id, o.subtotal, o.total, o.payment_status, oi.qty, oi.price FROM orders o JOIN order_items oi ON oi.order_id=o.id WHERE o.id=?', [$a['order_id']]);
        t_equal([(int)$o['buyer_id'], (float)$o['subtotal'], (float)$o['total'], $o['payment_status'], (int)$o['qty'], (float)$o['price']], [(int)$i['buyer'], 9000.0, 9000.0, 'unpaid', 10, 900.0], 'order (v15.4: no buyer fee)');
        t_equal((int)\DB::fetch('SELECT stock FROM products WHERE id=?', [$pid])['stock'], 490, 'stock reserved');
        t_equal(AU::closeDue()['sold'], 0, 'closing twice does nothing');
    },
    'an auction with no bids ends unsold' => function () use ($fresh) {
        [$i, $pid] = $fresh();
        $id = AU::create((int)$i['sellerA'], $pid, 10, 800, 50, date('Y-m-d H:i:s', time() + 3600));
        \DB::run('UPDATE auctions SET ends_at = NOW() - INTERVAL 1 SECOND WHERE id=?', [$id]);
        AU::closeDue();
        t_equal(\DB::fetch('SELECT status FROM auctions WHERE id=?', [$id])['status'], 'unsold', 'unsold');
    },
];
