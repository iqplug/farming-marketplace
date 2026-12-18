<?php
// Group buying (v12 Next): pledges, no charge if the target is missed, one normal unpaid order per buyer at the group
// price if it is met (paid through the usual escrow checkout).
use IqpBox\Services\GroupBuyService as GB;
$setup = function () {
    $i = t_db_reset_fixture(); $pid = $i['products']['sellerA'][0];
    \DB::run('UPDATE products SET price=650, stock=1000 WHERE id=?', [$pid]);
    foreach (\DB::fetchAll('SELECT id FROM group_buys WHERE product_id=?', [$pid]) as $g) { \DB::run('DELETE FROM group_buy_pledges WHERE group_buy_id=?', [$g['id']]); }
    \DB::run('DELETE FROM group_buys WHERE product_id=?', [$pid]);
    $b2 = (int)(\DB::fetch("SELECT id FROM users WHERE email='t-buyer2@test.local'")['id'] ?? 0)
        ?: (int)\DB::insert("INSERT INTO users (name,email,password,role,status,verified) VALUES ('Bisi Buyer2','t-buyer2@test.local','x','buyer','active',1)");
    return [$i, $pid, $b2];
};
$deadline = fn(int $h = 48) => date('Y-m-d H:i', time() + $h * 3600);
return [
    'only the seller of the product makes a group buy, cheaper than the normal price' => function () use ($setup, $deadline) {
        [$i, $pid] = $setup();
        $id = GB::create($i['sellerA'], $pid, 550, 100, 10, $deadline()); t_assert($id > 0, 'made');
        $bad = [[$i['sellerB'], $pid, 550, 100, 10, $deadline()], [$i['sellerA'], $pid, 700, 100, 10, $deadline()], [$i['sellerA'], $pid, 550, 5, 10, $deadline()],
                [$i['sellerA'], $pid, 550, 100, 10, date('Y-m-d H:i', time() - 60)], [$i['sellerA'], $pid, 550, 5000, 10, $deadline()], [$i['sellerA'], $pid, 540, 100, 10, $deadline()]];
        foreach ($bad as $k => $a) { $threw = false; try { GB::create(...$a); } catch (\DomainException $e) { $threw = true; } t_assert($threw, "case $k refused"); }
    },
    'buyers pledge, change and withdraw; the seller cannot pledge' => function () use ($setup, $deadline) {
        [$i, $pid, $b2] = $setup(); $id = GB::create($i['sellerA'], $pid, 550, 100, 10, $deadline());
        GB::pledge($i['buyer'], $id, 30); GB::pledge($i['buyer'], $id, 40); GB::pledge($b2, $id, 20);
        $v = GB::forProduct($pid, $i['buyer']); t_equal([$v['pledged'], $v['my_pledge'], $v['buyers']], [60.0, 40.0, 2], 'progress');
        GB::withdraw($b2, $id); t_equal(GB::forProduct($pid, null)['pledged'], 40.0, 'withdrawn');
        foreach ([[$i['buyer'], 5], [$i['sellerA'], 20]] as [$who, $q]) { $threw = false; try { GB::pledge($who, $id, $q); } catch (\DomainException $e) { $threw = true; } t_assert($threw, "refused $who $q"); }
    },
    'a missed target closes the group and creates no orders' => function () use ($setup, $deadline) {
        [$i, $pid] = $setup(); $id = GB::create($i['sellerA'], $pid, 550, 100, 10, $deadline());
        GB::pledge($i['buyer'], $id, 30); \DB::run('UPDATE group_buys SET deadline = NOW() - INTERVAL 1 MINUTE WHERE id=?', [$id]);
        $r = GB::closeDue(); t_assert($r['failed'] >= 1, 'failed');
        t_equal(\DB::fetch('SELECT status FROM group_buys WHERE id=?', [$id])['status'], 'failed', 'status');
        t_equal(\DB::fetch('SELECT order_id FROM group_buy_pledges WHERE group_buy_id=?', [$id])['order_id'], null, 'no order');
    },
    'a met target gives each buyer an unpaid order at the group price, stock reserved' => function () use ($setup, $deadline) {
        [$i, $pid, $b2] = $setup(); $id = GB::create($i['sellerA'], $pid, 550, 100, 10, $deadline());
        GB::pledge($i['buyer'], $id, 70); GB::pledge($b2, $id, 40);
        GB::closeNow($i['sellerA'], $id);
        t_equal(\DB::fetch('SELECT status FROM group_buys WHERE id=?', [$id])['status'], 'succeeded', 'succeeded');
        $o = \DB::fetch('SELECT o.*, i.price, i.qty FROM group_buy_pledges g JOIN orders o ON o.id=g.order_id JOIN order_items i ON i.order_id=o.id WHERE g.group_buy_id=? AND g.buyer_id=?', [$id, $i['buyer']]);
        t_equal([(float)$o['price'], (int)$o['qty'], (float)$o['subtotal'], (float)$o['total'], $o['payment_status']], [550.0, 70, 38500.0, 38500.0, 'unpaid'], 'order at group price, no buyer fee (v15.4: sellers pay the commission)');
        t_equal((int)\DB::fetch('SELECT stock FROM products WHERE id=?', [$pid])['stock'], 890, 'stock reserved for both');
        t_equal((float)\DB::fetch('SELECT price FROM products WHERE id=?', [$pid])['price'], 650.0, 'normal price unchanged');
        $threw = false; try { GB::closeNow($i['sellerA'], $id); } catch (\DomainException $e) { $threw = true; } t_assert($threw, 'cannot close twice');
    },
    'the seller cannot close early before the target is met' => function () use ($setup, $deadline) {
        [$i, $pid] = $setup(); $id = GB::create($i['sellerA'], $pid, 550, 100, 10, $deadline()); GB::pledge($i['buyer'], $id, 30);
        $threw = false; try { GB::closeNow($i['sellerA'], $id); } catch (\DomainException $e) { $threw = true; } t_assert($threw, 'refused');
    },
    '(cleanup)' => function () use ($setup) {
        [$i, $pid] = $setup();
        \DB::run("DELETE i FROM order_items i JOIN orders o ON o.id=i.order_id WHERE o.notes='Group buy'"); \DB::run("DELETE FROM orders WHERE notes='Group buy'");
        t_assert(true, '');
    },
];
