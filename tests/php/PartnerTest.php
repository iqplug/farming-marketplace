<?php
// Partner services (v12 Later): pay later, cash advance, storage and inspection are requests that IQP passes to a named
// partner by email, each OFF until that partner's name and email are set. Identity checks (NIN) go through Dojah, OFF
// until its keys are set, and never store the full number.
use IqpBox\Services\PartnerService as PS;
use IqpBox\Services\IdentityService as ID;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$throws = function (callable $f, string $needle) { try { $f(); } catch (\DomainException $e) { t_assert(str_contains($e->getMessage(), $needle), $e->getMessage()); return; } t_assert(false, 'no error for ' . $needle); };
$CA = ['PARTNER_CASH_ADVANCE_NAME' => 'Test Lender Ltd', 'PARTNER_CASH_ADVANCE_EMAIL' => 'loans@lender.test'];
$PL = ['PARTNER_PAY_LATER_NAME' => 'Test BNPL', 'PARTNER_PAY_LATER_EMAIL' => 'bnpl@lender.test'];
return [
    'every partner service is off until its name and email are set' => function () use ($env, $throws, $CA) {
        $i = t_db_reset_fixture();
        t_equal($env(['PARTNER_CASH_ADVANCE_NAME' => null, 'PARTNER_CASH_ADVANCE_EMAIL' => null], fn() => PS::enabled()), [], 'nothing on');
        t_equal(array_keys($env($CA, fn() => PS::enabled())), ['cash_advance'], 'cash advance on');
        $throws(fn() => $env(['PARTNER_STORAGE_NAME' => null], fn() => PS::request((int)$i['sellerA'], 'storage', ['consent' => '1'])), 'not available');
    },
    'cash advance: sellers with released sales, up to half of the last 90 days, with consent, one at a time' => function () use ($env, $throws, $CA) {
        $i = t_db_reset_fixture(); $s = (int)$i['sellerA'];
        \DB::run("DELETE FROM partner_requests WHERE user_id=?", [$s]);
        \DB::run("DELETE FROM wallet_ledger WHERE seller_id=? AND note LIKE 'PT %'", [$s]);
        $throws(fn() => $env($CA, fn() => PS::request((int)$i['buyer'], 'cash_advance', ['amount' => 1000, 'consent' => '1'])), 'sellers');
        $limit = $env($CA, fn() => PS::advanceLimit($s));
        ledgerEntry('RELEASE', 0, (int)$i['buyer'], $s, 200000, 'PT release');
        $limit2 = $env($CA, fn() => PS::advanceLimit($s));
        t_equal(round($limit2 - $limit), 100000.0, 'half of the new ₦200,000 released');
        $throws(fn() => $env($CA, fn() => PS::request($s, 'cash_advance', ['amount' => $limit2 + 1, 'consent' => '1'])), 'up to');
        $throws(fn() => $env($CA, fn() => PS::request($s, 'cash_advance', ['amount' => 50000])), 'agree');
        $id = $env($CA, fn() => PS::request($s, 'cash_advance', ['amount' => 50000, 'consent' => '1', 'purpose' => 'Buy cassava stems']));
        $r = \DB::fetch('SELECT * FROM partner_requests WHERE id=?', [$id]);
        t_equal([$r['kind'], (float)$r['amount'], $r['partner'], $r['status']], ['cash_advance', 50000.0, 'Test Lender Ltd', 'sent'], 'saved');
        $throws(fn() => $env($CA, fn() => PS::request($s, 'cash_advance', ['amount' => 1000, 'consent' => '1'])), 'already');
        PS::staffUpdate($id, 'approved', 'Lender approved, paid to bank', 1);
        t_equal(\DB::fetch('SELECT status FROM partner_requests WHERE id=?', [$id])['status'], 'approved', 'staff update');
    },
    'pay later: only the buyer\'s own unpaid order of at least ₦20,000' => function () use ($env, $throws, $PL) {
        $i = t_db_reset_fixture(); \DB::run("DELETE FROM partner_requests WHERE user_id=?", [$i['buyer']]);
        $ref = 'T-PL-' . random_int(100000, 999999);
        $oid = (int)\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,30000,0,30300,'pending','unpaid')", [$ref, $i['buyer']]);
        $throws(fn() => $env($PL, fn() => PS::request((int)$i['sellerB'], 'pay_later', ['order' => $ref, 'consent' => '1'])), 'Order not found');
        $id = $env($PL, fn() => PS::request((int)$i['buyer'], 'pay_later', ['order' => $ref, 'consent' => '1']));
        t_equal((float)\DB::fetch('SELECT amount FROM partner_requests WHERE id=?', [$id])['amount'], 30300.0, 'amount is the order total');
        \DB::run("UPDATE orders SET total=15000 WHERE id=?", [$oid]); \DB::run("DELETE FROM partner_requests WHERE id=?", [$id]);
        $throws(fn() => $env($PL, fn() => PS::request((int)$i['buyer'], 'pay_later', ['order' => $ref, 'consent' => '1'])), '20,000');
    },
    'identity check: off without keys; stores only the last 4 digits and the result' => function () use ($env, $throws) {
        $i = t_db_reset_fixture(); $oldName = \DB::fetch('SELECT name FROM users WHERE id=?', [$i['sellerA']])['name'];
        \DB::run('DELETE FROM identity_checks WHERE user_id=?', [$i['sellerA']]);
        \DB::run('UPDATE users SET name=? WHERE id=?', ['Amaka Okafor', $i['sellerA']]);
        try {
        $off = ['DOJAH_APP_ID' => null, 'DOJAH_SECRET_KEY' => null];
        t_assert(!$env($off, fn() => ID::enabled()), 'off');
        $on = ['DOJAH_APP_ID' => 'app_test', 'DOJAH_SECRET_KEY' => 'test_sk_x'];
        $throws(fn() => $env($on, fn() => ID::check((int)$i['sellerA'], 'nin', '1234')), '11 digits');
        ID::$http = fn($url, $headers) => [200, ['entity' => ['first_name' => 'AMAKA', 'last_name' => 'OKAFOR', 'middle_name' => 'GRACE']]];
        try { $r = $env($on, fn() => ID::check((int)$i['sellerA'], 'nin', '12345678901')); } finally { ID::$http = null; }
        t_equal($r['result'], 'match', 'names match');
        $row = \DB::fetch('SELECT * FROM identity_checks WHERE user_id=? ORDER BY id DESC LIMIT 1', [$i['sellerA']]);
        t_equal([$row['id_type'], $row['id_last4'], $row['result']], ['nin', '8901', 'match'], 'stored');
        t_assert(!str_contains(json_encode(\DB::fetchAll('SELECT * FROM identity_checks')), '12345678901'), 'full number never stored');
        ID::$http = fn($url, $headers) => [200, ['entity' => ['first_name' => 'BOLA', 'last_name' => 'ADE']]];
        try { $r = $env($on, fn() => ID::check((int)$i['sellerA'], 'nin', '12345678901')); } finally { ID::$http = null; }
        t_equal($r['result'], 'no_match', 'different person');
        // v15.11 other IDs: each goes to its own Dojah lookup; the names are read from that lookup's fields
        \DB::run('DELETE FROM identity_checks WHERE user_id=?', [$i['sellerA']]);
        $seen = [];
        ID::$http = function ($url, $headers) use (&$seen) { $seen[] = $url;
            return str_contains($url, '/dl') ? [200, ['entity' => ['firstName' => 'AMAKA', 'lastName' => 'OKAFOR']]]
                 : (str_contains($url, '/vin') ? [200, ['entity' => ['full_name' => 'OKAFOR AMAKA']]] : [200, ['entity' => ['surname' => 'OKAFOR', 'first_name' => 'AMAKA']]]); };
        try {
            $throws(fn() => $env($on, fn() => ID::check((int)$i['sellerA'], 'passport', 'A12345678')), 'surname');
            t_equal($env($on, fn() => ID::check((int)$i['sellerA'], 'passport', 'a12345678', 'Okafor'))['result'], 'match', 'passport');
            t_equal($env($on, fn() => ID::check((int)$i['sellerA'], 'drivers_licence', 'FKJ494A2133'))['result'], 'match', "driver's licence");
            \DB::run('DELETE FROM identity_checks WHERE user_id=?', [$i['sellerA']]);
            t_equal($env($on, fn() => ID::check((int)$i['sellerA'], 'voters_card', '91F6B1F5BE29535558655586'))['result'], 'match', "voter's card");
            $throws(fn() => $env($on, fn() => ID::check((int)$i['sellerA'], 'national_id', 'X12345')), 'Choose');
        } finally { ID::$http = null; }
        t_assert(str_contains($seen[0], '/api/v1/kyc/passport?passport_number=A12345678&surname=Okafor'), $seen[0]);
        t_assert(str_contains($seen[1], '/api/v1/kyc/dl?license_number=FKJ494A2133'), $seen[1]);
        t_assert(str_contains($seen[2], '/api/v1/kyc/vin?vin=91F6B1F5BE29535558655586'), $seen[2]);
        t_equal(\DB::fetch('SELECT id_type FROM identity_checks WHERE user_id=? ORDER BY id DESC LIMIT 1', [$i['sellerA']])['id_type'], 'voters_card', 'type stored');
        } finally { \DB::run('UPDATE users SET name=? WHERE id=?', [$oldName, $i['sellerA']]); }
    },
];
