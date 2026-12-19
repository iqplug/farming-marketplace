<?php
// Every 10 minutes (cPanel → Cron Jobs):  */10 * * * * php /home/USER/public_html/cron/reconcile_payments.php
// Re-checks card payments still pending after 10 minutes (missed webhooks, closed tabs), expires stale ones after 48 h,
// and releases unpaid ad holds.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once dirname(__DIR__) . '/config/helpers.php';
$r = (new \IqpBox\Services\PaymentGatewayService())->reconcile();
echo date('c') . ' ' . json_encode($r) . "\n";
// Stage 1: cancel unpaid orders older than order_expiry_hours (stock comes back) and release escrow milestones whose
// auto-release time (escrow_auto_release_days after shipping) has passed, unless disputed.
try {
    $exp = \IqpBox\Services\OrderLifecycleService::expireUnpaid();
    $rel = \IqpBox\Services\OrderLifecycleService::autoReleaseDue();
    echo date('c') . ' ' . json_encode(['orders_expired' => $exp, 'milestones_auto_released' => $rel]) . "\n";
} catch (\Throwable $e) { error_log('order lifecycle cron: ' . $e->getMessage()); echo "lifecycle error (see log)\n"; }

// v15.0 IQP Rider: reopen deliveries not picked up within 2 hours, cancel those of cancelled orders, pay photo-only drops
try { echo date('c') . ' rider ' . json_encode(\IqpBox\Services\RiderService::settle()) . "\n"; }
catch (\Throwable $e) { error_log('cron rider settle: ' . $e->getMessage()); }
try { echo date('c') . ' dispatch ' . json_encode(\IqpBox\Services\RiderDispatchService::tick(true)) . "\n"; }
catch (\Throwable $e) { error_log('rider cron: ' . $e->getMessage()); }

// v15.1 push notifications that could not be sent straight away (push service busy or the page ended early)
try { echo date('c') . ' push sent to ' . \IqpBox\Services\PushService::flush() . " device(s)\n"; }
catch (\Throwable $e) { error_log('push cron: ' . $e->getMessage()); }

// v12: close group buys past their deadline (orders for successful groups, notices for missed ones)
try { echo date('c') . ' group buys ' . json_encode(\IqpBox\Services\GroupBuyService::closeDue()) . "\n"; }
catch (\Throwable $e) { error_log('group buys cron: ' . $e->getMessage()); }

// v12: close auctions that have ended (the top bidder gets an unpaid order). The product page also closes them when viewed.
try { echo date('c') . ' auctions ' . json_encode(\IqpBox\Services\AuctionService::closeDue()) . "\n"; }
catch (\Throwable $e) { error_log('auctions cron: ' . $e->getMessage()); }

// v13: repeat baskets that are due go into the cart (never charged), and low-stock alerts
try { echo date('c') . ' baskets ' . \IqpBox\Services\BasketService::runDue() . ' low_stock ' . \IqpBox\Services\SellerToolsService::runLowStock() .  ' price_alerts ' . \IqpBox\Services\PriceAlertService::runDue() . "\n"; }
catch (\Throwable $e) { error_log('v13 cron: ' . $e->getMessage()); }

cronMark('reconcile_payments');
