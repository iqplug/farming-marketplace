<?php
// Every 10 minutes (cPanel → Cron Jobs):  */10 * * * * php /home/USER/public_html/cron/reconcile_payments.php
// Re-checks card payments still pending after 10 minutes (missed webhooks, closed tabs), expires stale ones after 48 h,
// and releases unpaid ad holds.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once dirname(__DIR__) . '/config/helpers.php';
$r = (new \IqpBox\Services\PaymentGatewayService())->reconcile();
echo date('c') . ' ' . json_encode($r) . "\n";
