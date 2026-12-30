<?php
// v15.4: buyers pay the listed price; IQP takes its commission (1% by default) from the seller's share when escrow
// releases it, never from refunded money. The admin dashboard shows it as IQP's revenue.
require_once __DIR__ . '/RiderTest.php';
use IqpBox\Services\EscrowService as E;
use IqpBox\Services\PayoutService as PO;
use IqpBox\Repositories\OrderRepository;

if (!function_exists('cm_paid_order')) {
    function cm_paid_order(array $i): array {
        \DB::run('DELETE FROM cart WHERE user_id=?', [$i['buyer']]);
        \DB::run('INSERT INTO cart (user_id,product_id,qty) VALUES (?,?,2)', [$i['buyer'], $i['products']['sellerA'][0]]);
        $o = (new OrderRepository())->createFromCart((int)$i['buyer'], ['name' => 'B', 'email' => 'b@test.local', 'address' => 'x'], 'paystack');
        $row = \DB::fetch('SELECT * FROM orders WHERE id=?', [$o['order_id']]);
        \IqpBox\Services\PaymentVerifyService::settle($row, 'paystack', 'CM-' . $o['order_ref']);
        return [(int)$o['order_id'], $o['order_ref'], (float)$row['subtotal'], (float)$row['total']];
    }
}

return [
    'the buyer pays the listed price, nothing on top' => function () {
        [$i] = rider_fixture(); [, , $sub, $total] = cm_paid_order($i);
        t_equal($total, $sub, 'total = items');
    },
    'on release the seller gets 99% and IQP 1%, recorded as COMMISSION' => function () {
        [$i] = rider_fixture(); $A = (int)$i['sellerA'];
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('commission_percent','1')");
        $before = PO::balance($A); $cBefore = PO::commissionPaid($A);
        [$oid, , $sub] = cm_paid_order($i);
        $w = \DB::fetch('SELECT id FROM escrow_wallets WHERE order_id=? AND seller_id=?', [$oid, $A]);
        E::releaseWallet((int)$w['id'], 1);
        t_equal(round(PO::balance($A) - $before, 2), round($sub * 0.99, 2), 'seller balance grows by 99%');
        t_equal(round(PO::commissionPaid($A) - $cBefore, 2), round($sub * 0.01, 2), 'commission 1%');
        $c = (int)\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='COMMISSION' AND order_id=?", [$oid])['k'];
        t_equal($c, (int)round($sub * 100 * 0.01), 'ledger entry in kobo');
        try { E::releaseWallet((int)$w['id'], 1); } catch (\Throwable $e) { /* already released: refused */ }
        t_equal((int)\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='COMMISSION' AND order_id=?", [$oid])['k'], $c, 'not charged twice');
    },
    'refunded money carries no commission' => function () {
        [$i] = rider_fixture(); [$oid] = cm_paid_order($i);
        $w = \DB::fetch('SELECT id FROM escrow_wallets WHERE order_id=?', [$oid]);
        E::refundWallet((int)$w['id'], 1);
        t_equal((int)\DB::fetch("SELECT COUNT(*) n FROM wallet_ledger WHERE entry_type='COMMISSION' AND order_id=?", [$oid])['n'], 0, 'none');
    },
    'staff can change the rate; it is capped at 20%' => function () {
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('commission_percent','2.5')");
        t_equal(E::commissionPercent(), 2.5, 'set');
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('commission_percent','80')");
        t_equal(E::commissionPercent(), 20.0, 'capped');
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('commission_percent','1')");
    },
    'the admin dashboard shows the commission as IQP revenue' => function () {
        [$i] = rider_fixture(); [$oid, , $sub] = cm_paid_order($i);
        $w = \DB::fetch('SELECT id FROM escrow_wallets WHERE order_id=?', [$oid]); E::releaseWallet((int)$w['id'], 1);
        $k = (int)\DB::fetch("SELECT COALESCE(SUM(amount_kobo),0) k FROM wallet_ledger WHERE entry_type='COMMISSION'")['k'];
        $s = (new \IqpBox\Repositories\DashboardStatsRepository())->get()['stats'];
        t_equal(round((float)$s['commission'], 2), round($k / 100, 2), 'IQP commission = all COMMISSION entries'); // both as money with 2 decimals (26 and 26.0 are the same amount)
        t_assert($s['commission'] > 0 && isset($s['commission_due']), 'shown with what is still to come');
    },
];
