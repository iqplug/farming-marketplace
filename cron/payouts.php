<?php
// Automatic seller payouts (v12). Does nothing unless PAYOUTS_AUTO=1 and PAYSTACK_SECRET_KEY are set in .env and
// Paystack has switched on Transfers for your account. cPanel → Cron Jobs, once an hour:
//   15 * * * * php /home/USER/public_html/cron/payouts.php >/dev/null 2>&1
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/config/helpers.php';
$r = \IqpBox\Services\PayoutService::runAuto();
echo date('c') . ' ' . json_encode($r) . "\n";
cronMark('payouts');
