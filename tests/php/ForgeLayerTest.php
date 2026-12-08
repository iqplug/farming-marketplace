<?php
// ForgeLayer stablecoin payments (v12 Later): a unique deposit address per order, a dollar quote at the dated rate,
// and an order paid only by a signed, fresh deposit_confirmed webhook for the right token and at least the amount.
use IqpBox\Services\ForgeLayerService as FL;
$env = function (array $e, callable $f) { $o = []; foreach ($e as $k => $v) { $o[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); } try { return $f(); } finally { foreach ($o as $k => $v) putenv($v === false ? $k : "$k=$v"); } };
$keys = ['FORGELAYER_API_KEY' => 'flk_test_abc', 'FORGELAYER_WEBHOOK_SECRET' => 'whsec_test_123', 'FORGELAYER_FX_MARGIN' => '1', 'PAYMENTS_FAKE_GATEWAY' => null];
$USDT = '0xdac17f958d2ee523a2206206994597c13d831ec7';
$api = function () use ($USDT) {
    $n = 0;
    return function ($method, $url, $body) use ($USDT, &$n) {
        if (str_contains($url, '/tokens')) return [200, ['success' => true, 'data' => ['tokens' => [
            ['symbol' => 'USDT', 'contractAddress' => '0xdAC17F958D2ee523a2206206994597C13D831ec7', 'decimals' => 6, 'enabled' => true],
            ['symbol' => 'PEPE', 'contractAddress' => '0x6982508145454ce325ddbe47a25d4ec3d2311933', 'decimals' => 18, 'enabled' => true]]]]];
        if (str_ends_with($url, '/addresses')) { $n++; return [201, ['success' => true, 'data' => ['id' => 'addr_' . $n, 'address' => '0xAbC000000000000000000000000000000000' . sprintf('%04d', random_int(1000, 9999))]]]; }
        return [404, null];
    };
};
$order = function () {
    $i = t_db_reset_fixture(); $ref = 'T-FL-' . random_int(100000, 999999);
    $id = (int)\DB::insert("INSERT INTO orders (order_ref,buyer_id,subtotal,shipping_cost,total,status,payment_status) VALUES (?,?,135800,0,135800,'pending','unpaid')", [$ref, $i['buyer']]);
    \DB::insert("INSERT INTO order_items (order_id,product_id,seller_id,product_name,unit,price,qty,subtotal) VALUES (?,?,?,'FL test','kg',135800,1,135800)", [$id, $i['products']['sellerA'][0], $i['sellerA']]);
    \DB::run("DELETE FROM app_settings WHERE setting_key IN ('fx_rates','forgelayer_tokens')");
    return [$i, $id, $ref];
};
$hook = function (array $payload, string $secret = 'whsec_test_123', ?string $sig = null) use ($env, $keys) {
    $raw = json_encode($payload);
    return $env($keys, fn() => FL::webhook($raw, ['X-Webhook-Signature' => $sig ?? 'sha256=' . hash_hmac('sha256', $raw, $secret)]));
};
$run = bin2hex(random_bytes(4));   // tx hashes are unique on chain; keep them unique across test runs too
$dep = fn(string $addr, string $amount, string $tx, array $over = []) => ['event' => 'deposit_confirmed', 'createdAt' => gmdate('c'),
    'data' => $over + ['address' => $addr, 'amount' => $amount, 'txHash' => $tx . '-' . $run, 'asset' => '0xdac17f958d2ee523a2206206994597c13d831ec7', 'type' => 'token']];
return [
    'off without both keys; on with them' => function () use ($env, $keys) {
        t_assert(!$env(['FORGELAYER_API_KEY' => 'flk_test_abc', 'FORGELAYER_WEBHOOK_SECRET' => null], fn() => FL::enabled()), 'secret missing');
        t_assert($env($keys, fn() => FL::enabled()), 'on');
    },
    'only USDT/USDC with a contract are offered; the quote is in dollars at the dated rate plus the margin' => function () use ($env, $keys, $api, $order) {
        [$i, $oid, $ref] = $order(); FL::$http = $api();
        try { $q = $env($keys, fn() => FL::start((int)$i['buyer'], $ref, 'ethereum', 'USDT')); } finally { FL::$http = null; }
        t_equal(array_keys($env($keys, fn() => FL::tokens())['ethereum'] ?? []), ['USDT'], 'PEPE not offered');
        t_equal($q['amount'], '101.00', '₦135,800 / ₦1,358 = $100, + 1% = 101.00');
        t_assert(preg_match('/^0xabc0{33}\d{4}$/', $q['address']) === 1, 'address stored lowercase: ' . $q['address']);
        $row = \DB::fetch('SELECT * FROM crypto_payments WHERE order_id=?', [$oid]);
        t_equal([$row['chain'], $row['symbol'], $row['token_contract'], (float)$row['usd_rate']], ['ethereum', 'USDT', '0xdac17f958d2ee523a2206206994597c13d831ec7', 1358.0], 'saved');
    },
    'someone else\'s order, an unknown token or a paid order get no address' => function () use ($env, $keys, $api, $order) {
        [$i, $oid, $ref] = $order(); FL::$http = $api();
        try {
            foreach ([[(int)$i['sellerB'], $ref, 'ethereum', 'USDT'], [(int)$i['buyer'], $ref, 'ethereum', 'DOGE'], [(int)$i['buyer'], $ref, 'solana', 'USDT']] as $a) {
                $threw = false; try { $env($keys, fn() => FL::start(...$a)); } catch (\DomainException $e) { $threw = true; } t_assert($threw, json_encode($a));
            }
        } finally { FL::$http = null; }
    },
    'bad signatures and stale messages are refused' => function () use ($hook, $dep) {
        t_equal($hook($dep('0x1', '1', 'tx'), 'wrong-secret')[0], 401, 'bad signature');
        t_equal($hook($dep('0x1', '1', 'tx'), 'x', '')[0], 401, 'missing signature');
        $old = $dep('0x1', '1', 'tx'); $old['createdAt'] = gmdate('c', time() - 900);
        t_equal($hook($old)[0], 400, 'older than 5 minutes');
        t_equal($hook(['event' => 'address_created', 'createdAt' => gmdate('c')])[1], 'ignored', 'other events acknowledged');
    },
    'a part payment waits, the top-up pays the order and opens escrow; replays count once' => function () use ($env, $keys, $api, $order, $hook, $dep) {
        [$i, $oid, $ref] = $order(); FL::$http = $api();
        try { $q = $env($keys, fn() => FL::start((int)$i['buyer'], $ref, 'ethereum', 'USDT')); } finally { FL::$http = null; }
        $a = strtoupper(substr($q['address'], 2)); $mixed = '0x' . $a;           // ForgeLayer may send checksummed case
        t_equal($hook($dep($mixed, '60', '0xtx1'))[1], 'partial', 'part');
        t_equal($hook($dep($mixed, '60', '0xtx1'))[1], 'duplicate', 'same tx again');
        t_equal(\DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid])['payment_status'], 'unpaid', 'not paid yet');
        t_equal($hook($dep($mixed, '41', '0xtx2'))[1], 'paid', 'top-up');
        $o = \DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid]); t_equal($o['payment_status'], 'paid', 'order paid');
        t_assert((bool)\DB::fetch('SELECT id FROM escrow_wallets WHERE order_id=?', [$oid]), 'escrow opened');
        t_equal(\DB::fetch('SELECT status FROM crypto_payments WHERE order_id=?', [$oid])['status'], 'paid', 'crypto row paid');
        t_equal($hook($dep($mixed, '101', '0xtx3'))[1], 'duplicate_payment', 'a second payment goes to staff');
    },
    'the wrong token or an unknown address never pays an order' => function () use ($env, $keys, $api, $order, $hook, $dep, $run) {
        [$i, $oid, $ref] = $order(); FL::$http = $api();
        try { $q = $env($keys, fn() => FL::start((int)$i['buyer'], $ref, 'ethereum', 'USDT')); } finally { FL::$http = null; }
        t_equal($hook($dep($q['address'], '500', '0xtx9', ['asset' => '0xa0b86991c6218b36c1d19d4a2e9eb0ce3606eb48']))[1], 'asset_mismatch', 'USDC sent to a USDT quote');
        t_equal($hook($dep($q['address'], '500', '0xtx10', ['type' => 'native', 'asset' => '']))[1], 'asset_mismatch', 'ETH sent to a USDT quote');
        t_equal($hook($dep('0x' . str_repeat('9', 32) . $run, '500', '0xtx11'))[1], 'unknown_address', 'not ours');
        t_equal(\DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid])['payment_status'], 'unpaid', 'still unpaid');
    },
    'a payment long after the quote expired goes to staff instead of auto-paying' => function () use ($env, $keys, $api, $order, $hook, $dep) {
        [$i, $oid, $ref] = $order(); FL::$http = $api();
        try { $q = $env($keys, fn() => FL::start((int)$i['buyer'], $ref, 'ethereum', 'USDT')); } finally { FL::$http = null; }
        \DB::run('UPDATE crypto_payments SET expires_at = NOW() - INTERVAL 3 HOUR WHERE order_id=?', [$oid]);
        t_equal($hook($dep($q['address'], '101', '0xtx20'))[1], 'late_review', 'staff review');
        t_equal(\DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid])['payment_status'], 'unpaid', 'not auto-paid');
        $cid = (int)\DB::fetch('SELECT id FROM crypto_payments WHERE order_id=?', [$oid])['id'];
        $env($keys, fn() => FL::staffResolve($cid, 'accept', 1));
        t_equal(\DB::fetch('SELECT payment_status FROM orders WHERE id=?', [$oid])['payment_status'], 'paid', 'staff accepted it');
        $threw = false; try { FL::staffResolve($cid, 'accept', 1); } catch (\DomainException $e) { $threw = true; } t_assert($threw, 'only once');
    },
];
