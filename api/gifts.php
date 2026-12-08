<?php
// v13 C4 diaspora gifting (app/Services/GiftService.php). Signed in.
// GET ?action=quote&ref=REF&currency=USD|GBP|EUR|CAD | ?action=get&ref=REF      POST action=attach ref recipient_name recipient_phone recipient_address message
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\GiftService as GF;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    $ref = (string)($_POST['ref'] ?? ($_GET['ref'] ?? ''));
    $flw = \IqpBox\Services\PaymentGatewayService::secret('flutterwave') !== '' || \IqpBox\Services\PaymentGatewayService::fake();
    if ($action === 'quote') $out(['success' => true, 'card_abroad' => $flw] + GF::quote($ref, $uid, (string)($_GET['currency'] ?? 'USD')));
    if ($action === 'get') {
        $g = \DB::fetch('SELECT g.recipient_name, g.message, g.notified_at FROM gift_orders g JOIN orders o ON o.id=g.order_id WHERE o.order_ref=? AND o.buyer_id=?', [$ref, $uid]);
        $out(['success' => true, 'gift' => $g ?: null, 'card_abroad' => $flw, 'currencies' => GF::CURRENCIES]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if ($action === 'attach') { GF::attach($uid, $ref, $_POST); $out(['success' => true, 'message' => 'Gift details saved. The recipient gets a text with the handover code once you pay.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/gifts: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
