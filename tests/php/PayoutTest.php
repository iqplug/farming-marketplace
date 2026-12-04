<?php
// Seller payouts (v12 Next): balance = released escrow minus payouts; accounts are checked with Paystack when a key is
// set; automatic transfers only when PAYOUTS_AUTO=1; Paystack's transfer webhook settles them.
use IqpBox\Services\PayoutService as PO;
use IqpBox\Services\PaymentGatewayService as GW;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$setup = function () {
    $ids = t_db_reset_fixture();
    // a seller of its own, so other tests' released orders do not change the balance
    $s = (int)(\DB::fetch("SELECT id FROM users WHERE email='t-payout@test.local'")['id'] ?? 0)
        ?: (int)\DB::insert("INSERT INTO users (name,email,password,role,status,verified) VALUES ('Pat Payout','t-payout@test.local','x','farmer','active',1)");
    $ids['sellerA'] = $s;
    \DB::run('DELETE FROM seller_payouts WHERE seller_id=?', [$s]); \DB::run('DELETE FROM seller_payout_accounts WHERE seller_id=?', [$s]);
    \DB::run('DELETE FROM wallet_ledger WHERE seller_id=?', [$s]);
    ledgerEntry('RELEASE', 990001, $ids['buyer'], $s, 50000, 'payout-test 1'); ledgerEntry('RELEASE', 990002, $ids['buyer'], $s, 25000.5, 'payout-test 2');
    return $ids;
};
$calls = [];
$fakeHttp = function (array $answers) use (&$calls) {
    $calls = [];
    return function ($method, $url, $headers, $json) use ($answers, &$calls) {
        $calls[] = [$method, $url, $json];
        foreach ($answers as $pat => $ans) if (str_contains($url, $pat)) return $ans;
        return [404, null];
    };
};
return [
    'the balance is released escrow minus payouts that are not rejected' => function () use ($setup, $env) {
        $ids = $setup(); $s = $ids['sellerA'];
        t_equal(PO::balance($s), 75000.5, 'released');
        $env(['PAYSTACK_SECRET_KEY' => null], fn() => PO::saveAccount($s, ['bank_code' => '058', 'account_number' => '0123456789', 'account_name' => 'Amaka SellerA']));
        PO::request($s, 20000);
        t_equal(PO::balance($s), 55000.5, 'requested payout held back');
        \DB::run("UPDATE seller_payouts SET status='rejected' WHERE seller_id=?", [$s]);
        t_equal(PO::balance($s), 75000.5, 'rejected payout returns');
    },
    'requests above the balance, below the minimum or without an account are refused' => function () use ($setup, $env) {
        $ids = $setup(); $s = $ids['sellerA'];
        $msg = function ($f) { try { $f(); } catch (\DomainException $e) { return $e->getMessage(); } return ''; };
        t_assert(str_contains($msg(fn() => PO::request($s, 5000)), 'bank account'), 'no account');
        $env(['PAYSTACK_SECRET_KEY' => null], fn() => PO::saveAccount($s, ['bank_code' => '058', 'account_number' => '0123456789', 'account_name' => 'Amaka SellerA']));
        t_assert(str_contains($msg(fn() => PO::request($s, 999999)), 'more than'), 'over balance');
        t_assert(str_contains($msg(fn() => PO::request($s, 50)), 'at least'), 'under minimum');
    },
    'a bank account must be a 10-digit number at a known bank' => function () use ($setup, $env) {
        $ids = $setup(); $s = $ids['sellerA'];
        foreach ([['bank_code' => '058', 'account_number' => '12345'], ['bank_code' => 'nope', 'account_number' => '0123456789']] as $bad) {
            $threw = false; try { $env(['PAYSTACK_SECRET_KEY' => null], fn() => PO::saveAccount($s, $bad + ['account_name' => 'X Y'])); } catch (\DomainException $e) { $threw = true; }
            t_assert($threw, json_encode($bad));
        }
    },
    'with a Paystack key the account name comes from the bank, not from the seller' => function () use ($setup, $env, $fakeHttp) {
        $ids = $setup(); $s = $ids['sellerA'];
        GW::$http = $fakeHttp(['/bank/resolve' => [200, ['status' => true, 'data' => ['account_name' => 'AMAKA SELLER A', 'account_number' => '0123456789']]]]);
        try { $env(['PAYSTACK_SECRET_KEY' => 'sk_test_x', 'PAYOUTS_AUTO' => null], fn() => PO::saveAccount($s, ['bank_code' => '058', 'account_number' => '0123456789', 'account_name' => 'Someone Else'])); }
        finally { GW::$http = null; }
        $a = \DB::fetch('SELECT account_name, verified_at FROM seller_payout_accounts WHERE seller_id=?', [$s]);
        t_equal($a['account_name'], 'AMAKA SELLER A', 'bank name used'); t_assert($a['verified_at'] !== null, 'verified');
    },
    'automatic payouts are off unless PAYOUTS_AUTO=1 and a key is set' => function () use ($env) {
        t_assert(!$env(['PAYOUTS_AUTO' => null, 'PAYSTACK_SECRET_KEY' => 'sk_test_x'], fn() => PO::autoEnabled()), 'flag missing');
        t_assert(!$env(['PAYOUTS_AUTO' => '1', 'PAYSTACK_SECRET_KEY' => null], fn() => PO::autoEnabled()), 'key missing');
        t_assert($env(['PAYOUTS_AUTO' => '1', 'PAYSTACK_SECRET_KEY' => 'sk_test_x'], fn() => PO::autoEnabled()), 'both set');
        t_equal($env(['PAYOUTS_AUTO' => null], fn() => PO::runAuto())['skipped'], 'off', 'run does nothing when off');
    },
    'the automatic run pays the whole balance once and the webhook marks it paid' => function () use ($setup, $env, $fakeHttp, &$calls) {
        $ids = $setup(); $s = $ids['sellerA'];
        GW::$http = $fakeHttp(['/bank/resolve' => [200, ['status' => true, 'data' => ['account_name' => 'AMAKA SELLER A']]],
            '/transferrecipient' => [201, ['status' => true, 'data' => ['recipient_code' => 'RCP_test1']]],
            '/transfer' => [200, ['status' => true, 'data' => ['status' => 'pending', 'transfer_code' => 'TRF_test1']]]]);
        try {
            $r = $env(['PAYSTACK_SECRET_KEY' => 'sk_test_x', 'PAYOUTS_AUTO' => '1'], function () use ($s) {
                PO::saveAccount($s, ['bank_code' => '058', 'account_number' => '0123456789', 'auto_payout' => true]);
                $a = PO::runAuto(); $b = PO::runAuto(); return [$a, $b];
            });
        } finally { GW::$http = null; }
        t_equal($r[0]['sent'], 1, 'one transfer'); t_equal($r[1]['sent'], 0, 'second run sends nothing');
        $t = array_values(array_filter($calls, fn($c) => str_ends_with($c[1], '/transfer')));
        t_equal(count($t), 1, 'one transfer call'); t_equal($t[0][2]['amount'], 7500050, 'kobo, whole balance'); t_equal($t[0][2]['recipient'], 'RCP_test1', 'recipient');
        $p = \DB::fetch('SELECT * FROM seller_payouts WHERE seller_id=? ORDER BY id DESC LIMIT 1', [$s]);
        t_equal([$p['status'], $p['transfer_code'], (int)$p['auto']], ['processing', 'TRF_test1', 1], 'processing');
        PO::onTransferEvent('transfer.success', ['reference' => $p['reference'], 'transfer_code' => 'TRF_test1']);
        t_equal(\DB::fetch('SELECT status FROM seller_payouts WHERE id=?', [$p['id']])['status'], 'paid', 'paid');
        PO::onTransferEvent('transfer.failed', ['reference' => $p['reference']]);
        t_equal(\DB::fetch('SELECT status FROM seller_payouts WHERE id=?', [$p['id']])['status'], 'paid', 'a late failure cannot undo a paid payout');
    },
    'a failed transfer frees the money and keeps the reason' => function () use ($setup, $env) {
        $ids = $setup(); $s = $ids['sellerA'];
        $env(['PAYSTACK_SECRET_KEY' => null], fn() => PO::saveAccount($s, ['bank_code' => '058', 'account_number' => '0123456789', 'account_name' => 'Amaka']));
        $id = PO::request($s, 30000); \DB::run("UPDATE seller_payouts SET status='processing' WHERE id=?", [$id]);
        $ref = \DB::fetch('SELECT reference FROM seller_payouts WHERE id=?', [$id])['reference'];
        PO::onTransferEvent('transfer.failed', ['reference' => $ref, 'reason' => 'Account closed']);
        $p = \DB::fetch('SELECT status, failure_reason FROM seller_payouts WHERE id=?', [$id]);
        t_equal([$p['status'], $p['failure_reason']], ['rejected', 'Account closed'], 'rejected with reason'); t_equal(PO::balance($s), 75000.5, 'money back');
    },
    '(cleanup)' => function () { $s = (int)(\DB::fetch("SELECT id FROM users WHERE email='t-payout@test.local'")['id'] ?? 0);
        \DB::run('DELETE FROM wallet_ledger WHERE seller_id=?', [$s]); \DB::run('DELETE FROM seller_payouts WHERE seller_id=?', [$s]); \DB::run('DELETE FROM seller_payout_accounts WHERE seller_id=?', [$s]); t_assert(true, ''); },
];
