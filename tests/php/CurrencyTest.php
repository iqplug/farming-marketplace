<?php
// Currencies and mobile money (v12 Next): rates carry a source and date; prices stay in naira; mobile money is off by
// default and, when on, the buyer is charged in their currency and only that currency and amount are accepted.
use IqpBox\Services\CurrencyService as CS;
use IqpBox\Services\PaymentGatewayService as GW;
use IqpBox\Services\WalletService;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$reset = fn() => \DB::run("DELETE FROM app_settings WHERE setting_key='fx_rates'");
return [
    'built-in rates are dated and sourced; staff can change and remove them' => function () use ($reset) {
        $reset(); $r = CS::rates();
        t_equal($r['USD']['rate'], 1358.0, 'NFEM dollar'); t_equal($r['USD']['date'], '2026-12-04', 'dated'); t_assert(!isset($r['GHS']), 'no cedi rate until staff set one');
        $sid = t_db_reset_fixture()['superadmin'];
        CS::setRate('GHS', 92.5, 'Flutterwave rate today', $sid); t_equal(CS::rates()['GHS']['rate'], 92.5, 'set');
        CS::setRate('USD', 0, '', $sid); t_assert(!isset(CS::rates()['USD']), 'removed');
        foreach ([['XYZ', 5, 'x src'], ['GHS', 90, ''], ['NGN', 1, 'CBN']] as $bad) {
            $threw = false; try { CS::setRate($bad[0], $bad[1], $bad[2], $sid); } catch (\InvalidArgumentException $e) { $threw = true; } t_assert($threw, json_encode($bad));
        }
        $reset();
    },
    'naira converts at the rate; currencies without a rate give nothing' => function () use ($reset) {
        $reset(); t_equal(CS::convert(13580, 'USD'), 10.0, 'dollars'); t_equal(CS::convert(1000, 'KES'), null, 'no rate'); t_equal(CS::convert(5, 'NGN'), 5.0, 'naira');
    },
    'the mobile-money charge adds the margin and rounds up in whole units where the currency has no cents' => function () use ($reset, $env) {
        $reset(); $sid = t_db_reset_fixture()['superadmin'];
        CS::setRate('GHS', 100, 'test', $sid); CS::setRate('XOF', 2.5, 'test', $sid);
        t_equal($env(['MOMO_FX_MARGIN' => null], fn() => CS::momoCharge(10000, 'GHS')), 103.0, '10,000 / 100 + 3%');
        t_equal($env(['MOMO_FX_MARGIN' => '0'], fn() => CS::momoCharge(1001, 'XOF')), 401.0, 'CFA has no cents: 400.4 → 401');
        $threw = false; try { CS::momoCharge(1000, 'USD'); } catch (\InvalidArgumentException $e) { $threw = true; } t_assert($threw, 'no mobile money in dollars');
        $reset();
    },
    'mobile money is off unless MOBILE_MONEY=1 and Flutterwave is set up' => function () use ($env, $reset) {
        $reset(); CS::setRate('GHS', 100, 'test', t_db_reset_fixture()['superadmin']);
        t_equal($env(['MOBILE_MONEY' => null, 'FLW_SECRET_KEY' => 'FLWSECK_TEST-x'], fn() => CS::momoCurrencies()), [], 'flag missing');
        t_assert(isset($env(['MOBILE_MONEY' => '1', 'FLW_SECRET_KEY' => 'FLWSECK_TEST-x'], fn() => CS::momoCurrencies())['GHS']), 'on with key and rate');
        $u = \DB::fetch("SELECT * FROM users WHERE email='t-buyer@test.local'");
        $threw = false; try { $env(['MOBILE_MONEY' => null], fn() => (new GW())->start($u, 'wallet_topup', 0, 'momo', 5000, '', 'GHS')); } catch (\InvalidArgumentException $e) { $threw = true; }
        t_assert($threw, 'payment refused when off'); $reset();
    },
    'a mobile-money payment charges cedis and only a matching cedi payment is accepted' => function () use ($env, $reset) {
        $reset(); CS::setRate('GHS', 100, 'test', t_db_reset_fixture()['superadmin']);
        $u = \DB::fetch("SELECT * FROM users WHERE email='t-buyer@test.local'"); $sent = null; $verify = null;
        GW::$http = function ($m, $url, $h, $json) use (&$sent, &$verify) {
            if ($m === 'POST') { $sent = $json; return [200, ['status' => 'success', 'data' => ['link' => 'https://checkout.flutterwave.com/x']]]; }
            return [200, $verify];
        };
        try {
            $r = $env(['MOBILE_MONEY' => '1', 'FLW_SECRET_KEY' => 'FLWSECK_TEST-x', 'MOMO_FX_MARGIN' => '3', 'PAYMENTS_FAKE_GATEWAY' => null],
                fn() => (new GW())->start($u, 'wallet_topup', 0, 'momo', 10000, '', 'GHS'));
            t_equal([$sent['currency'], $sent['amount'], $sent['payment_options']], ['GHS', 103.0, 'mobilemoneyghana'], 'charged in cedis');
            $in = \DB::fetch('SELECT * FROM payment_intents WHERE reference=?', [$r['reference']]);
            t_equal([(float)$in['amount'], $in['gateway']], [10000.0, 'flutterwave'], 'order value stays in naira');
            $before = WalletService::balance((int)$u['id']);
            $verify = ['status' => 'success', 'data' => ['status' => 'successful', 'tx_ref' => $r['reference'], 'currency' => 'NGN', 'amount' => 10000, 'id' => 1]];
            $c = $env(['FLW_SECRET_KEY' => 'FLWSECK_TEST-x', 'PAYMENTS_FAKE_GATEWAY' => null], fn() => (new GW())->confirm($r['reference']));
            t_assert(!$c['ok'], 'a naira payment does not settle a cedi charge');
            $verify['data']['currency'] = 'GHS'; $verify['data']['amount'] = 102;
            t_assert(!$env(['FLW_SECRET_KEY' => 'FLWSECK_TEST-x', 'PAYMENTS_FAKE_GATEWAY' => null], fn() => (new GW())->confirm($r['reference']))['ok'], 'too few cedis refused');
            $verify['data']['amount'] = 103;
            t_assert($env(['FLW_SECRET_KEY' => 'FLWSECK_TEST-x', 'PAYMENTS_FAKE_GATEWAY' => null], fn() => (new GW())->confirm($r['reference']))['ok'], 'matching cedis accepted');
            t_equal(round(WalletService::balance((int)$u['id']) - $before, 2), 10000.0, 'wallet gets the naira value');
        } finally { GW::$http = null; $reset(); }
    },
];
