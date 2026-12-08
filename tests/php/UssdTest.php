<?php
// USSD (v12 Later): an Africa's Talking callback. OFF unless USSD_ENABLED=1 and USSD_CALLBACK_TOKEN are set. Menu: prices,
// and the latest orders of the account whose phone number is verified and matches the caller.
use IqpBox\Services\UssdService as U;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$on = ['USSD_ENABLED' => '1', 'USSD_CALLBACK_TOKEN' => 'tok_123456789012'];
return [
    'off without both settings, and a wrong token is refused' => function () use ($env, $on) {
        t_assert(!$env(['USSD_ENABLED' => '1', 'USSD_CALLBACK_TOKEN' => null], fn() => U::enabled()), 'no token');
        t_assert($env($on, fn() => U::tokenOk('tok_123456789012')), 'right token');
        t_assert(!$env($on, fn() => U::tokenOk('nope')), 'wrong token');
    },
    'main menu, then prices' => function () use ($env, $on) {
        $r = $env($on, fn() => U::handle('+2348000000000', ''));
        t_assert(str_starts_with($r, 'CON ') && str_contains($r, '1. Market prices') && str_contains($r, '2. My orders'), $r);
        $r = $env($on, fn() => U::handle('+2348000000000', '1'));
        t_assert(str_starts_with($r, 'END ') && str_contains($r, '₦') === false && str_contains($r, 'N'), 'plain-text naira for feature phones: ' . $r);
        t_assert(strlen($r) <= 182, 'fits one USSD screen: ' . strlen($r));
    },
    'orders only for a verified phone that matches the caller' => function () use ($env, $on) {
        $i = t_db_reset_fixture();
        \DB::run('UPDATE users SET phone=?, phone_verified_at=NULL WHERE id=?', ['+2348099990000', $i['buyer']]);
        t_assert(str_contains($env($on, fn() => U::handle('+2348099990000', '2')), 'No account'), 'unverified phone');
        \DB::run('UPDATE users SET phone_verified_at=NOW() WHERE id=?', [$i['buyer']]);
        $ref = 'T-USSD-' . random_int(10000, 99999);
        \DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,1000,0,1010,'processing','paid')", [$ref, $i['buyer']]);
        $r = $env($on, fn() => U::handle('+2348099990000', '2'));
        t_assert(str_starts_with($r, 'END ') && str_contains($r, $ref) && str_contains($r, 'paid'), $r);
        t_assert(str_contains($env($on, fn() => U::handle('08099990000', '2')), $ref), 'local number format also matches');
        \DB::run('UPDATE users SET phone=NULL, phone_verified_at=NULL WHERE id=?', [$i['buyer']]);
    },
    'v13: a farmer sees their own listings and open orders by USSD' => function () use ($env, $on) {
        $i = t_db_reset_fixture();
        \DB::run('UPDATE users SET phone=?, phone_verified_at=NOW() WHERE id=?', ['+2348077770000', $i['sellerA']]);
        $r = $env($on, fn() => U::handle('08077770000', '3'));
        t_assert(str_starts_with($r, 'END Your listings') && str_contains($r, 'Orders to send:') && strlen($r) <= 182, $r);
        \DB::run('UPDATE users SET phone=NULL, phone_verified_at=NULL WHERE id=?', [$i['sellerA']]);
    },
];
