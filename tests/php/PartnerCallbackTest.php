<?php
// v13 A7: a partner can receive each request as signed JSON and answer through a signed callback instead of email.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\PartnerService as PS;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$CA = ['PARTNER_CASH_ADVANCE_NAME' => 'Hook Lender', 'PARTNER_CASH_ADVANCE_EMAIL' => 'l@lender.test', 'PARTNER_CASH_ADVANCE_WEBHOOK' => 'https://lender.test/iqp', 'PARTNER_CASH_ADVANCE_SECRET' => 'sec_1234567890abcdef'];
return [
    'the request is posted signed; a signed callback records the answer; a bad signature is refused' => function () use ($env, $CA) {
        $i = t_db_reset_fixture(); $s = (int)$i['sellerA'];
        \DB::run('DELETE FROM partner_requests WHERE user_id=?', [$s]);
        \DB::run("DELETE FROM wallet_ledger WHERE note='PCB release'"); ledgerEntry('RELEASE', 0, (int)$i['buyer'], $s, 200000, 'PCB release');
        $sent = []; PS::$http = function ($url, $body, $headers) use (&$sent) { $sent[] = [$url, $body, $headers]; return 200; };
        try { $id = $env($CA, fn() => PS::request($s, 'cash_advance', ['amount' => 20000, 'consent' => '1'])); } finally { PS::$http = null; }
        t_equal($sent[0][0], 'https://lender.test/iqp', 'posted');
        t_equal($sent[0][2]['X-IQP-Signature'], 'sha256=' . hash_hmac('sha256', $sent[0][1], 'sec_1234567890abcdef'), 'signed');
        $raw = json_encode(['request_id' => $id, 'kind' => 'cash_advance', 'status' => 'approved', 'note' => 'Paid to bank']);
        t_equal($env($CA, fn() => PS::callback($raw, 'sha256=bad'))[0], 401, 'bad signature');
        t_equal($env($CA, fn() => PS::callback($raw, 'sha256=' . hash_hmac('sha256', $raw, 'sec_1234567890abcdef')))[0], 200, 'accepted');
        t_equal(\DB::fetch('SELECT status, staff_note FROM partner_requests WHERE id=?', [$id]), ['status' => 'approved', 'staff_note' => 'Paid to bank'], 'recorded');
        $other = json_encode(['request_id' => $id, 'kind' => 'pay_later', 'status' => 'declined']);
        t_equal($env($CA + ['PARTNER_PAY_LATER_SECRET' => 'other_secret_123456'], fn() => PS::callback($other, 'sha256=' . hash_hmac('sha256', $other, 'other_secret_123456')))[0], 404, 'a partner cannot answer another kind\'s request');
    },
];
