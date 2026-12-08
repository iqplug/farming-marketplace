<?php
use IqpBox\Services\EscrowService;
use IqpBox\Services\OrderLifecycleService;
use IqpBox\Services\StockService;
require_once __DIR__ . '/EscrowTest.php';  // t_make_order()
$stock = fn(int $pid) => (int)\DB::fetch('SELECT stock FROM products WHERE id=?', [$pid])['stock'];
return [
    'new orders start pending; payment moves them to processing' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 1]]]);
        $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
        \IqpBox\Services\PaymentVerifyService::settle($o, 'wallet_test_ignore', 'T-REF-' . $oid);   // non-wallet gateway name: marks paid
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'processing', 'status');
    },
    'cancel returns stock once' => function () use ($stock) {
        $f = t_db_reset_fixture(); $pid = $f['products']['sellerA'][0];
        $oid = t_make_order($f, ['sellerA' => [[0, 3]]]);
        \DB::run('UPDATE products SET stock=stock-3 WHERE id=?', [$pid]); $before = $stock($pid);
        OrderLifecycleService::changeStatus($oid, 'cancelled', ['id' => $f['superadmin'], 'role' => 'superadmin'], 'test');
        t_equal($stock($pid), $before + 3, 'returned');
        t_equal(StockService::returnForOrder($oid), false, 'second return refused');
        t_equal($stock($pid), $before + 3, 'not twice');
    },
    'unpaid orders expire after 24 hours, not before' => function () use ($stock) {
        $f = t_db_reset_fixture(); $pid = $f['products']['sellerB'][0];
        // earlier test orders would also expire in this window; close them first so only this order counts
        \DB::run("UPDATE orders SET expired_at=NOW(), stock_returned_at=NOW(), status='cancelled' WHERE buyer_id=? AND payment_status='unpaid' AND expired_at IS NULL", [$f['buyer']]);
        $oid = t_make_order($f, ['sellerB' => [[0, 2]]]);
        \DB::run('UPDATE products SET stock=stock-2 WHERE id=?', [$pid]); $before = $stock($pid);
        \DB::run('UPDATE orders SET created_at = NOW() - INTERVAL 1439 MINUTE WHERE id=?', [$oid]);   // 23 h 59 min old
        OrderLifecycleService::expireUnpaid();
        t_equal(\DB::fetch('SELECT status FROM orders WHERE id=?', [$oid])['status'], 'pending', 'still pending at 23h59');
        \DB::run('UPDATE orders SET created_at = NOW() - INTERVAL 1441 MINUTE WHERE id=?', [$oid]);   // 24 h 01 min old
        OrderLifecycleService::expireUnpaid();
        $o = \DB::fetch('SELECT status, expired_at FROM orders WHERE id=?', [$oid]);
        t_assert($o['status'] === 'cancelled' && $o['expired_at'] !== null, 'cancelled at 24h01');
        t_equal($stock($pid), $before + 2, 'stock back');
    },
    'payment after expiry is refused and stock stays' => function () use ($stock) {
        $f = t_db_reset_fixture(); $pid = $f['products']['sellerB'][1];
        $oid = t_make_order($f, ['sellerB' => [[1, 1]]]);
        \DB::run('UPDATE orders SET status="cancelled", expired_at=NOW(), stock_returned_at=NOW() WHERE id=?', [$oid]); $before = $stock($pid);
        $o = \DB::fetch('SELECT * FROM orders WHERE id=?', [$oid]);
        $r = \IqpBox\Services\PaymentVerifyService::settle($o, 'paystack', 'T-LATE-' . $oid);
        t_equal([$r['ok'] ?? null, $r['reason'] ?? null], [false, 'expired'], 'refused');
        t_equal(\DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid])['payment_status'], 'unpaid', 'not paid');
        t_equal($stock($pid), $before, 'stock unchanged');
        t_assert((bool)\DB::fetch("SELECT id FROM order_events WHERE order_id=? AND event_type='payment_after_expiry'", [$oid]), 'event logged');
    },
    'escrow auto-releases 7 days after dispatch, not if disputed' => function () {
        $f = t_db_reset_fixture();
        $oid = t_make_order($f, ['sellerA' => [[0, 1]], 'sellerB' => [[0, 1]]], 0, 'paid', 'processing');
        EscrowService::openForOrder($oid);
        $t0 = 1_900_000_000;
        OrderLifecycleService::markShipped($oid, ['id' => $f['superadmin'], 'role' => 'superadmin'], $t0);
        \DB::run('UPDATE escrow_wallets SET status="disputed" WHERE order_id=? AND seller_id=?', [$oid, $f['sellerB']]);
        OrderLifecycleService::autoReleaseDue($t0 - 86400);   // drain other tests' escrows that fall due before this test's clock
        t_equal(OrderLifecycleService::autoReleaseDue($t0 + 6 * 86400), 0, 'nothing at 6 days');
        OrderLifecycleService::autoReleaseDue($t0 + 7 * 86400 + 1);
        t_equal(\DB::fetch('SELECT status FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $f['sellerA']])['status'], 'released', 'A released');
        t_equal(\DB::fetch('SELECT status FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $f['sellerB']])['status'], 'disputed', 'B held');
    },
];
