<?php
// Health watch (v12): one alert when a check starts failing, none while it stays failed, one when it recovers.
use IqpBox\Services\HealthService;
$mk = function (bool $backup) {
    $base = sys_get_temp_dir() . '/iqp-health-' . bin2hex(random_bytes(4)); mkdir($base . '/app/logs', 0777, true); mkdir($base . '/iqp-backups');
    if ($backup) mkdir($base . '/iqp-backups/20261204-020000');
    return $base . '/app';
};
$st = fn(array $r, string $k) => array_values(array_filter($r, fn($c) => $c['key'] === $k))[0] ?? null;
return [
    'site down alerts once, stays quiet, then says fixed' => function () use ($mk, $st) {
        \DB::run('DELETE FROM health_checks'); $root = $mk(true); $sent = [];
        $alert = function ($s, $t) use (&$sent) { $sent[] = $s; };
        $r = HealthService::run(fn($u) => 0, $alert, $root);
        t_equal($st($r, 'site')['status'], 'fail', 'site fails'); t_equal(count(array_filter($sent, fn($s) => str_ends_with($s, ': site'))), 1, 'one alert');
        $sent = []; HealthService::run(fn($u) => 0, $alert, $root);
        t_equal(array_values(array_filter($sent, fn($s) => str_ends_with($s, ': site'))), [], 'no repeat');
        $sent = []; $r = HealthService::run(fn($u) => 200, $alert, $root);
        t_equal($st($r, 'site')['alerted'], 'fixed', 'recovery noted');
        t_assert(in_array('IQP Farms fixed: site', $sent, true), 'fixed alert sent');
        $sent = []; HealthService::run(fn($u) => 200, $alert, $root);
        t_equal(array_values(array_filter($sent, fn($s) => str_ends_with($s, ': site'))), [], 'quiet when healthy');
    },
    'a missing backup fails, a fresh one passes' => function () use ($mk, $st) {
        \DB::run('DELETE FROM health_checks');
        t_equal($st(HealthService::run(fn($u) => 200, fn($s, $t) => null, $mk(false)), 'backup')['status'], 'fail', 'none');
        t_equal($st(HealthService::run(fn($u) => 200, fn($s, $t) => null, $mk(true)), 'backup')['status'], 'ok', 'fresh');
    },
    'payments stuck after money was taken is a failure' => function () use ($mk, $st) {
        \DB::run('DELETE FROM health_checks');
        \DB::run("INSERT INTO payment_intents (reference, gateway, purpose, target_id, user_id, amount, currency, status, created_at) VALUES ('HLTH-STUCK','paystack','order',0,0,1000,'NGN','settling', NOW() - INTERVAL 2 HOUR)");
        try { t_equal($st(HealthService::run(fn($u) => 200, fn($s, $t) => null, $mk(true)), 'payments_stuck')['status'], 'fail', 'stuck'); }
        finally { \DB::run("DELETE FROM payment_intents WHERE reference='HLTH-STUCK'"); }
    },
    'the error count reads only the last hour and skips notices' => function () {
        $f = tempnam(sys_get_temp_dir(), 'log'); $now = gmdate('d-M-Y H:i:s'); $old = gmdate('d-M-Y H:i:s', time() - 7200);
        file_put_contents($f, "[$old UTC] PHP Fatal error: old\n[$now UTC] PHP Fatal error: new\n[$now UTC] PHP Notice: minor\n[$now UTC] market api: SQLSTATE refused\nStack trace:\n");
        t_equal(HealthService::logErrorsLastHour($f), 2, 'two recent errors'); unlink($f);
    },
    'a job that ran before but stopped fails; one never set up is not reported' => function () use ($mk, $st) {
        \DB::run('DELETE FROM health_checks'); \DB::run("DELETE FROM app_settings WHERE setting_key LIKE 'cron_last_%'");
        \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('cron_last_reconcile_payments', ?)", [date('Y-m-d H:i:s', time() - 7200)]);
        $r = HealthService::run(fn($u) => 200, fn($s, $t) => null, $mk(true));
        t_equal($st($r, 'cron_reconcile_payments')['status'], 'fail', 'stopped job');
        t_equal($st($r, 'cron_daily'), null, 'never-run job not reported');
        \DB::run("DELETE FROM app_settings WHERE setting_key LIKE 'cron_last_%'");
    },
];
