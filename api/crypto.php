<?php
// Stablecoin payments for the buyer's own unpaid order (v12, app/Services/ForgeLayerService.php).
// GET  ?action=options&order=REF   networks and tokens on offer, and the dollar amount for the order
// POST action=start order=REF chain=ethereum|bsc|tron symbol=USDT|USDC   deposit address, amount, countdown
// GET  ?action=status&order=REF    latest crypto payment and whether the order is paid
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\ForgeLayerService as FL;
use IqpBox\Security\RateLimiter;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!FL::enabled()) $out(['success' => false, 'message' => 'Crypto payments are not switched on.'], 404);
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    $ref = trim((string)($_POST['order'] ?? ($_GET['order'] ?? '')));
    $order = $ref !== '' ? \DB::fetch('SELECT id, total, payment_status FROM orders WHERE order_ref=? AND buyer_id=?', [$ref, $uid]) : null;
    if (!$order) $out(['success' => false, 'message' => 'Order not found.'], 404);
    if ($action === 'options') {
        $opts = [];
        foreach (FL::tokens() as $chain => $syms) $opts[] = ['chain' => $chain, 'network' => FL::CHAINS[$chain], 'symbols' => array_keys($syms)];
        $q = FL::quoteUsd((float)$order['total']);
        $out(['success' => true, 'options' => $opts, 'quote' => $q, 'minutes' => FL::QUOTE_MINUTES]);
    }
    if ($action === 'status') {
        $out(['success' => true, 'payment' => FL::status($uid, $ref), 'order_paid' => $order['payment_status'] === 'paid']);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if ($action === 'start') {
        if (!RateLimiter::hit('crypto:start', (string)$uid, 12, 3600)) $out(['success' => false, 'message' => 'Too many tries in the last hour. Try again later.'], 429);
        $out(['success' => true, 'payment' => FL::start($uid, $ref, (string)($_POST['chain'] ?? ''), (string)($_POST['symbol'] ?? ''))]);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('api/crypto: ' . $e->getMessage());
    $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
