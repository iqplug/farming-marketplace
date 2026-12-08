<?php
// v13 B6: shop with a friend. An invite works for an hour, can be revoked, needs sign-in; each person adds their own
// items and moves only their own items to their own cart to pay. Nobody is charged for anyone else.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\SharedCartService as SC;
return [
    'invite, join, add, and each takes only their own items' => function () {
        $i = t_db_reset_fixture(); \DB::run('UPDATE shared_carts SET created_at = created_at - INTERVAL 2 DAY WHERE owner_id=?', [$i['buyer']]); $pid = (int)$i['products']['sellerA'][0]; $pid2 = (int)$i['products']['sellerA'][1];
        \DB::run('UPDATE products SET stock=500, status="active" WHERE id IN (?,?)', [$pid, $pid2]);
        [$cid, $tok] = SC::create((int)$i['buyer']);
        t_assert(strlen($tok) >= 32 && !\DB::fetch('SELECT id FROM shared_carts WHERE token_hash=?', [$tok]), 'token stored as hash only');
        v13_throws(fn() => SC::add((int)$i['sellerB'], $cid, $pid, 1), 'not in this shared cart');
        t_equal(SC::join((int)$i['sellerB'], $tok), $cid, 'joined');
        SC::add((int)$i['buyer'], $cid, $pid, 2); SC::add((int)$i['sellerB'], $cid, $pid2, 3);
        $v = SC::view((int)$i['sellerB'], $cid); t_equal(count($v['items']), 2, 'both see both items'); t_equal(count($v['members']), 2, 'two people');
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['sellerB']]);
        t_equal(SC::takeMine((int)$i['sellerB'], $cid), 1, 'one line moved');
        t_equal(array_map('intval', array_column(\DB::fetchAll('SELECT product_id FROM cart WHERE user_id=?', [$i['sellerB']]), 'product_id')), [$pid2], 'only their own item');
    },
    'an expired or revoked invite cannot be used; only the owner revokes' => function () {
        $i = t_db_reset_fixture(); \DB::run('UPDATE shared_carts SET created_at = created_at - INTERVAL 2 DAY WHERE owner_id=?', [$i['buyer']]);   // earlier runs count toward the daily limit
        [$cid, $tok] = SC::create((int)$i['buyer']);
        v13_throws(fn() => SC::revoke((int)$i['sellerB'], $cid), 'not found');
        SC::revoke((int)$i['buyer'], $cid);
        v13_throws(fn() => SC::join((int)$i['sellerB'], $tok), 'no longer');
        [$cid2, $tok2] = SC::create((int)$i['buyer']);
        \DB::run('UPDATE shared_carts SET invite_expires_at = NOW() - INTERVAL 1 MINUTE WHERE id=?', [$cid2]);
        v13_throws(fn() => SC::join((int)$i['sellerB'], $tok2), 'no longer');
    },
];
