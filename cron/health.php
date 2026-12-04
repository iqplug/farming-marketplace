<?php
// Health watch (v12). cPanel → Cron Jobs, every 10 minutes:
//   */10 * * * * php /home/USER/public_html/cron/health.php >/dev/null 2>&1
// Alerts the admin once when something breaks and once when it is fixed. See app/Services/HealthService.php.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/helpers.php';

try {
    \DB::fetch('SELECT 1');
} catch (\Throwable $e) {
    // Database down: health_checks cannot be written, so throttle with a marker file (one alert an hour).
    $mark = dirname(__DIR__) . '/logs/.health_db_down';
    if (!is_file($mark) || filemtime($mark) < time() - 3600) {
        @touch($mark);
        $to = getenv('ADMIN_EMAIL') ?: getenv('SUPPORT_EMAIL');
        if ($to) @mail($to, 'IQP Farms problem: database', 'The website cannot reach its database (checked ' . date('Y-m-d H:i') . '). Check MySQL in cPanel.');
    }
    error_log('health: database unreachable: ' . $e->getMessage());
    echo date('c') . " database unreachable\n";
    exit(1);
}
$mark = dirname(__DIR__) . '/logs/.health_db_down';
if (is_file($mark)) { @unlink($mark); \IqpBox\Services\HealthService::sendAlert('IQP Farms fixed: database', 'The database is answering again.'); }

$r = \IqpBox\Services\HealthService::run();
echo date('c') . ' ' . json_encode(array_map(fn($c) => $c['key'] . '=' . $c['status'] . ($c['alerted'] ? '(' . $c['alerted'] . ')' : ''), $r)) . "\n";
cronMark('health');
