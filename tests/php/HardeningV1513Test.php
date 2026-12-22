<?php
// v15.13 security checklist fixes: double checkout, wallet credit all-or-nothing, photos re-saved without hidden data.
return [
    'a second checkout right after the first makes no second order' => function () {
        $f = t_db_reset_fixture();
        $pa = (int)$f['products']['sellerA'][0];
        \DB::run('DELETE FROM cart WHERE user_id=?', [$f['buyer']]);
        $svc = new \IqpBox\Services\MarketplaceService();
        $svc->addToCart((int)$f['buyer'], $pa, 1);
        $ship = ['name' => 'T Buyer', 'email' => 'b@test.local', 'address' => '1 Test Road, Ibadan', 'phone' => ''];
        $before = (int)\DB::fetch('SELECT COUNT(*) n FROM orders WHERE buyer_id=?', [$f['buyer']])['n'];
        $r = $svc->checkout((int)$f['buyer'], $ship, 'wallet');
        $msg = '';
        try { $svc->checkout((int)$f['buyer'], $ship, 'wallet'); } catch (\InvalidArgumentException $e) { $msg = $e->getMessage(); }
        t_assert(str_contains($msg, (string)$r['order_ref']) && str_contains($msg, 'already placed'), 'second tap is told about the first order: ' . $msg);
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM orders WHERE buyer_id=?', [$f['buyer']])['n'], $before + 1, 'one order only');
        t_equal((int)(\DB::fetch('SELECT IS_USED_LOCK(?) l', ['iqp_checkout_' . $f['buyer']])['l'] ?? 0), 0, 'the lock is released');
    },
    'a wallet credit writes the ledger and the balance together, once' => function () {
        $f = t_db_reset_fixture();
        $uid = (int)$f['buyer'];
        $bal = \IqpBox\Services\WalletService::balance($uid);
        $ref = 'T-W-' . mt_rand(100000, 999999);
        t_assert(\IqpBox\Services\WalletService::credit($uid, 150, 'refund', $ref, 'test'), 'credited');
        t_assert(!\IqpBox\Services\WalletService::credit($uid, 150, 'refund', $ref, 'test'), 'the same credit twice does nothing');
        t_equal(round(\IqpBox\Services\WalletService::balance($uid) - $bal, 2), 150.0, 'balance up by 150 once');
        // inside a caller's transaction that rolls back, neither the ledger row nor the balance stays
        $pdo = \DB::conn(); $pdo->beginTransaction();
        \IqpBox\Services\WalletService::credit($uid, 99, 'refund', $ref . 'b', 'test');
        $pdo->rollBack();
        t_equal(\DB::fetch('SELECT id FROM wallet_transactions WHERE reference=?', [$ref . 'b']), null, 'ledger row rolled back');
        t_equal(round(\IqpBox\Services\WalletService::balance($uid) - $bal, 2), 150.0, 'balance rolled back too');
    },
    'small uploaded photos are saved again, without their hidden data' => function () {
        if (!function_exists('imagecreatetruecolor')) { t_assert(true, 'GD not installed'); return; }
        $f = tempnam(sys_get_temp_dir(), 'img') . '.png';
        $im = imagecreatetruecolor(40, 30); imagepng($im, $f); imagedestroy($im);
        // add a proper PNG text chunk standing for photo data (place, camera), just before the end chunk
        $data = "GPS\0" . '6.5244 3.3792'; $chunk = pack('N', strlen($data)) . 'tEXt' . $data . pack('N', crc32('tEXt' . $data));
        $png = file_get_contents($f); $pos = strrpos($png, 'IEND') - 4;
        file_put_contents($f, substr($png, 0, $pos) . $chunk . substr($png, $pos));
        t_assert(str_contains(file_get_contents($f), 'GPS'), 'the test picture carries the data');
        t_assert(\IqpBox\Security\ImageOptimizer::optimize($f), 'saved again');
        t_assert(!str_contains(file_get_contents($f), 'GPS'), 'the hidden data is gone');
        @unlink($f);
    },
];
