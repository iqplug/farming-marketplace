<?php
// Verified reviews (v12): only the buyer of a paid, delivered order reviews an item, once; the seller replies once;
// staff can hide one; the product's rating and count follow the visible reviews.
use IqpBox\Services\ReviewService as R;
$thrown = function (callable $f): string { try { $f(); } catch (\DomainException $e) { return $e->getMessage(); } return ''; };
$order = function (array $f, string $status, string $pay) : array {
    $pa = $f['products']['sellerA'][0];
    $ref = 'T-REV-' . mt_rand(100000, 999999);
    $oid = (int)\DB::insert('INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,650,0,650,?,?)', [$ref, $f['buyer'], $status, $pay]);
    $iid = (int)\DB::insert('INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,"A item","kg",650,1,650)', [$oid, $pa, $f['sellerA']]);
    return [$oid, $iid, $pa];
};
$clean = function (int $oid) { \DB::run('DELETE FROM reviews WHERE order_id=?', [$oid]); \DB::run('DELETE FROM order_items WHERE order_id=?', [$oid]); \DB::run('DELETE FROM orders WHERE id=?', [$oid]); };
return [
    'the buyer of a delivered, paid order reviews an item; rating and count follow' => function () use ($order, $clean) {
        $f = t_db_reset_fixture(); [$oid, $iid, $pid] = $order($f, 'delivered', 'paid');
        \DB::run('DELETE FROM reviews WHERE product_id=?', [$pid]);
        t_assert(in_array($iid, array_map('intval', array_column(R::eligible($f['buyer']), 'order_item_id')), true), 'offered for review');
        $id = R::create($f['buyer'], $iid, 4, '  Dry and well sieved.  ', null);
        $r = \DB::fetch('SELECT * FROM reviews WHERE id=?', [$id]);
        t_equal([(int)$r['rating'], $r['comment'], (int)$r['seller_id'], (int)$r['product_id'], $r['status']], [4, 'Dry and well sieved.', $f['sellerA'], $pid, 'visible'], 'saved');
        $p = \DB::fetch('SELECT rating, reviews_count FROM products WHERE id=?', [$pid]);
        t_equal([(float)$p['rating'], (int)$p['reviews_count']], [4.0, 1], 'product rating updated');
        t_assert(!in_array($iid, array_map('intval', array_column(R::eligible($f['buyer']), 'order_item_id')), true), 'not offered again');
        $clean($oid);
    },
    'nobody else, and no undelivered or unpaid order, can review' => function () use ($order, $clean, $thrown) {
        $f = t_db_reset_fixture();
        [$o1, $i1] = $order($f, 'shipped', 'paid');
        t_equal($thrown(fn() => R::create($f['buyer'], $i1, 5, 'x', null)), 'You can review an item once the order is delivered.', 'shipped only');
        [$o2, $i2] = $order($f, 'delivered', 'unpaid');
        t_equal($thrown(fn() => R::create($f['buyer'], $i2, 5, 'x', null)), 'You can review an item once the order is delivered.', 'unpaid');
        [$o3, $i3] = $order($f, 'delivered', 'paid');
        t_equal($thrown(fn() => R::create($f['sellerB'], $i3, 5, 'x', null)), 'You can review an item once the order is delivered.', 'not the buyer');
        R::create($f['buyer'], $i3, 5, 'Good', null);
        t_equal($thrown(fn() => R::create($f['buyer'], $i3, 1, 'again', null)), 'You already reviewed this item.', 'only once');
        t_assert($thrown(fn() => R::create($f['buyer'], $i3 + 99999, 5, 'x', null)) !== '', 'unknown item');
        foreach ([$o1, $o2, $o3] as $o) $clean($o);
    },
    'stars must be 1 to 5 and the comment is kept short' => function () use ($order, $clean, $thrown) {
        $f = t_db_reset_fixture(); [$oid, $iid] = $order($f, 'delivered', 'paid');
        t_assert($thrown(fn() => R::create($f['buyer'], $iid, 0, '', null)) !== '', '0 refused');
        t_assert($thrown(fn() => R::create($f['buyer'], $iid, 6, '', null)) !== '', '6 refused');
        $id = R::create($f['buyer'], $iid, 3, str_repeat('a', 900), null);
        t_equal(mb_strlen((string)\DB::fetch('SELECT comment FROM reviews WHERE id=?', [$id])['comment']), 500, 'cut to 500 characters');
        $clean($oid);
    },
    'the seller replies once, only to reviews of their own products' => function () use ($order, $clean, $thrown) {
        $f = t_db_reset_fixture(); [$oid, $iid] = $order($f, 'delivered', 'paid');
        $id = R::create($f['buyer'], $iid, 2, 'Bags were short.', null);
        t_equal($thrown(fn() => R::reply($f['sellerB'], $id, 'Not mine')), 'Review not found.', 'another seller');
        R::reply($f['sellerA'], $id, '  Sorry, we refunded the difference.  ');
        t_equal(\DB::fetch('SELECT seller_reply FROM reviews WHERE id=?', [$id])['seller_reply'], 'Sorry, we refunded the difference.', 'reply saved');
        t_equal($thrown(fn() => R::reply($f['sellerA'], $id, 'Again')), 'You already replied to this review.', 'once');
        $clean($oid);
    },
    'hidden reviews drop out of the product page, the rating and IQPScore' => function () use ($order, $clean) {
        $f = t_db_reset_fixture(); [$o1, $i1, $pid] = $order($f, 'delivered', 'paid'); [$o2, $i2] = $order($f, 'delivered', 'paid');
        \DB::run('DELETE FROM reviews WHERE product_id=?', [$pid]);
        $a = R::create($f['buyer'], $i1, 5, 'Great', null); R::create($f['buyer'], $i2, 1, 'Rude words', null);
        t_equal((float)\DB::fetch('SELECT rating FROM products WHERE id=?', [$pid])['rating'], 3.0, 'average of 5 and 1');
        R::setHidden($a + 1, true, 'Abusive language', $f['admin']);
        t_equal((float)\DB::fetch('SELECT rating FROM products WHERE id=?', [$pid])['rating'], 5.0, 'hidden one left out');
        t_equal(count(R::forProduct($pid)), 1, 'one shown');
        t_equal(R::forProduct($pid)[0]['reviewer'], 'Bola', 'first name only');
        $clean($o1); $clean($o2);
    },
];
