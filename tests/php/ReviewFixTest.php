<?php
use IqpBox\Services\EscrowService;
use IqpBox\Services\OrderLifecycleService;
use IqpBox\Services\PaymentVerifyService;
use IqpBox\Support\StateMachine;
require_once __DIR__ . '/EscrowTest.php';
return [
    'I-1 code passed for one admin does not carry over to another account' => function () {
        $f = t_db_reset_fixture();
        $_SESSION['user'] = ['id' => $f['superadmin'], 'role' => 'superadmin', 'name' => 'S'];
        \IqpBox\Security\TwoFactor::markPassed($f['superadmin']);
        authRefresh(); t_equal(auth()['role'], 'superadmin', 'super passed');
        $_SESSION['user'] = ['id' => $f['admin'], 'role' => 'admin', 'name' => 'A'];   // another account signs in, same session
        authRefresh(); t_equal(auth()['role'], 'buyer', 'second admin still needs a code');
        unset($_SESSION['user'], $_SESSION['2fa_ok']); authRefresh();
    },
    'I-3 a paid order cannot be cancelled (refund instead)' => function () {
        t_assert(!StateMachine::orderStepAllowed('processing', 'cancelled', 'paid'), 'paid cancel refused');
        t_assert(StateMachine::orderStepAllowed('pending', 'cancelled', 'unpaid'), 'unpaid cancel ok');
    },
    'I-3 changeStatus re-checks under lock' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 1]]], 0, 'paid', 'processing');
        try { OrderLifecycleService::changeStatus($oid, 'cancelled', ['id' => $f['superadmin']], 'x'); t_assert(false, 'should refuse'); } catch (\DomainException $e) {}
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'processing', 'unchanged');
    },
    'I-4 admin wallet release credits the seller through the milestones' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]]], 0, 'paid', 'shipped');
        EscrowService::openForOrder($oid);
        $wid = (int)\DB::fetch('SELECT id FROM escrow_wallets WHERE order_id=?', [$oid])['id'];
        EscrowService::releaseWallet($wid, $f['superadmin']);
        $k = (int)\DB::fetch("SELECT SUM(amount_kobo) k FROM wallet_ledger WHERE order_id=? AND entry_type='RELEASE'", [$oid])['k'];
        t_equal($k, 130000, 'ledger');
        t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM escrow_milestones WHERE escrow_wallet_id=? AND status<>'released'", [$wid])['n'], 0, 'milestones');
    },
    'I-5 refunding writes a REFUND entry for what was held' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 2]]], 0, 'paid', 'processing');
        EscrowService::openForOrder($oid);
        OrderLifecycleService::changeStatus($oid, 'refunded', ['id' => $f['superadmin']], 'x');
        t_equal((int)\DB::fetch("SELECT SUM(amount_kobo) k FROM wallet_ledger WHERE order_id=? AND entry_type='REFUND'", [$oid])['k'], 130000, 'refund ledger');
    },
    'I-6 a refunded order cannot be paid again' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 1]]]);
        $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
        PaymentVerifyService::settle($o, 'paystack', 'R1-' . $oid);
        OrderLifecycleService::changeStatus($oid, 'refunded', ['id' => $f['superadmin']], 'x');
        $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
        $r = PaymentVerifyService::settle($o, 'paystack', 'R2-' . $oid);
        t_equal($r['ok'], false, 'refused');
        t_equal(\DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid])['payment_status'], 'refunded', 'still refunded');
    },
    'I-2 wallet payment on an expired order charges nothing and asks for no refund' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 1]]]);
        \DB::run('UPDATE orders SET status="cancelled", expired_at=NOW() WHERE id=?', [$oid]);
        $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
        $r = PaymentVerifyService::settle($o, 'wallet', '');
        t_equal([$r['ok'], $r['reason'] ?? null], [false, 'expired'], 'refused');
        t_assert(str_contains($r['message'], 'nothing was charged'), 'message: ' . $r['message']);
    },
    'expiry uses the database clock' => function () {
        $f = t_db_reset_fixture();
        \DB::run("UPDATE orders SET expired_at=NOW(), stock_returned_at=NOW(), status='cancelled' WHERE buyer_id=? AND payment_status='unpaid' AND expired_at IS NULL", [$f['buyer']]);
        $oid = t_make_order($f, ['sellerA' => [[1, 1]]]);
        \DB::run('UPDATE orders SET created_at = NOW() - INTERVAL 23 HOUR WHERE id=?', [$oid]);
        $tz = date_default_timezone_get(); date_default_timezone_set('Pacific/Kiritimati');   // PHP 14 h ahead of the database
        OrderLifecycleService::expireUnpaid();
        date_default_timezone_set($tz);
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'pending', 'not expired early');
        \DB::run('UPDATE orders SET created_at = NOW() - INTERVAL 25 HOUR WHERE id=?', [$oid]);
        OrderLifecycleService::expireUnpaid();
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'cancelled', 'expired at 25 h');
    },
];
