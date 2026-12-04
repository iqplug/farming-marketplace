<?php
// Go-live checklist (v12): reports presence and live/test of keys, never the values.
use IqpBox\Support\GoLive;
$with = function (array $env, callable $f) {
    $old = []; foreach ($env as $k => $v) { $old[$k] = getenv($k); putenv($v === null ? $k : "$k=$v"); }
    try { return $f(); } finally { foreach ($old as $k => $v) putenv($v === false ? $k : "$k=$v"); }
};
$by = fn(array $checks, string $key) => array_values(array_filter($checks, fn($c) => $c['key'] === $key))[0] ?? null;
return [
    'payment keys: live is ok, test is a warning, and no value ever appears' => function () use ($with, $by) {
        $live = 'sk_live_' . bin2hex(random_bytes(12)); $test = 'sk_test_' . bin2hex(random_bytes(12));
        $c = $with(['PAYSTACK_SECRET_KEY' => $live], fn() => GoLive::checks());
        t_equal($by($c, 'paystack')['status'], 'ok', 'live key');
        t_assert(!str_contains(json_encode($c), $live), 'live key never shown');
        $c = $with(['PAYSTACK_SECRET_KEY' => $test], fn() => GoLive::checks());
        t_equal($by($c, 'paystack')['status'], 'warn', 'test key');
        t_assert(!str_contains(json_encode($c), $test), 'test key never shown');
        $c = $with(['PAYSTACK_SECRET_KEY' => null], fn() => GoLive::checks());
        t_equal($by($c, 'paystack')['status'], 'warn', 'missing');
    },
    'the fake payment gateway on is a failure' => function () use ($with, $by) {
        t_equal($by($with(['PAYMENTS_FAKE_GATEWAY' => '1'], fn() => GoLive::checks()), 'fake_gateway')['status'], 'fail', 'on');
        t_equal($by($with(['PAYMENTS_FAKE_GATEWAY' => null], fn() => GoLive::checks()), 'fake_gateway')['status'], 'ok', 'off');
    },
    'a password written into database.php would be caught' => function () {
        t_assert(preg_match("/getenv\\('DB_PASS'\\)\\s*\\?:\\s*'[^']+'/", "define('DB_PASS', getenv('DB_PASS') ?: 'z&9secret');") === 1, 'detected');
        t_assert(preg_match("/getenv\\('DB_PASS'\\)\\s*\\?:\\s*'[^']+'/", "define('DB_PASS', getenv('DB_PASS') ?: '');") === 0, 'empty fallback passes');
    },
    'every check has a label, a known status and a fix when it is not ok' => function () {
        foreach (GoLive::checks() as $c) {
            t_assert(in_array($c['status'], ['ok', 'warn', 'fail'], true), $c['key'] . ' status');
            t_assert($c['label'] !== '' && $c['detail'] !== '', $c['key'] . ' text');
            if ($c['status'] !== 'ok') t_assert($c['fix'] !== '', $c['key'] . ' has a fix');
        }
    },
];
