<?php
// v13 C4: a gift order can be paid by card in USD/GBP/EUR/CAD through Flutterwave; other orders cannot.
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\PaymentGatewayService as PG;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
return [
    'gift orders get a card charge in the chosen currency at the dated rate plus the margin; others are refused' => function () use ($env) {
        $i = t_db_reset_fixture(); $u = \DB::fetch('SELECT * FROM users WHERE id=?', [$i['buyer']]);
        $ref = 'T-GP-' . random_int(100000, 999999);
        $oid = (int)\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,135800,0,135800,'pending','unpaid')", [$ref, $i['buyer']]);
        \DB::run("DELETE FROM app_settings WHERE setting_key='fx_rates'");
        $on = ['PAYMENTS_FAKE_GATEWAY' => '1', 'GIFT_FX_MARGIN' => '3'];
        $threw = false; try { $env($on, fn() => (new PG())->start($u, 'order', $oid, 'card_fx', 0, '', 'USD')); } catch (\InvalidArgumentException $e) { $threw = str_contains($e->getMessage(), 'gift'); }
        t_assert($threw, 'not a gift yet');
        \IqpBox\Services\GiftService::attach((int)$i['buyer'], $ref, ['recipient_name' => 'Mama Ngozi', 'recipient_phone' => '08031234567', 'recipient_address' => '12 Ogui Road, Enugu']);
        $r = $env($on, fn() => (new PG())->start($u, 'order', $oid, 'card_fx', 0, '', 'USD'));
        $m = json_decode((string)\DB::fetch('SELECT meta FROM payment_intents WHERE reference=?', [$r['reference']])['meta'], true);
        t_equal([\DB::fetch('SELECT gateway FROM payment_intents WHERE reference=?', [$r['reference']])['gateway'], $m['charge_currency'], (float)$m['charge_amount']], ['flutterwave', 'USD', 103.0], 'charge in dollars');
        $threw = false; try { $env($on, fn() => (new PG())->start($u, 'order', $oid, 'card_fx', 0, '', 'JPY')); } catch (\InvalidArgumentException $e) { $threw = true; } t_assert($threw, 'other currencies refused');
    },
];
