<?php
// v13 A1 proof of handover (app/Services/HandoverService.php).
// GET  ?ref=REF                     buyer: the handover code and handovers so far; seller: handovers so far
// POST action=confirm ref code [photo file, lat, lng, accuracy, farmer_id (agents)]
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\HandoverService as HO;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $ref = trim((string)($_POST['ref'] ?? ($_GET['ref'] ?? '')));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $o = \DB::fetch('SELECT id, buyer_id FROM orders WHERE order_ref=?', [$ref]);
        if ($o && (int)$o['buyer_id'] === $uid) $out(['success' => true, 'role' => 'buyer'] + HO::buyerView($ref, $uid));
        if ($o && \DB::fetch('SELECT 1 x FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [(int)$o['id'], $uid])) $out(['success' => true, 'role' => 'seller', 'handovers' => HO::forOrder((int)$o['id'])]);
        $out(['success' => false, 'message' => 'Order not found.'], 404);
    }
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('handover', (string)$uid, 30, 3600)) $out(['success' => false, 'message' => 'Too many tries in the last hour.'], 429);
    $photo = !empty($_FILES['photo']['name']) ? uploadImage($_FILES['photo'], 'handover') : null;
    if (!empty($_FILES['photo']['name']) && !$photo) $out(['success' => false, 'message' => 'The photo could not be used. Send a JPG, PNG or WebP under 5 MB.'], 422);
    $num = fn(string $k) => isset($_POST[$k]) && is_numeric($_POST[$k]) ? (float)$_POST[$k] : null;
    $farmer = (int)($_POST['farmer_id'] ?? 0);
    $res = $farmer ? \IqpBox\Services\AgentService::handoverFor($uid, $farmer, $ref, (string)($_POST['code'] ?? ''), $photo, $num('lat'), $num('lng'), isset($_POST['accuracy']) ? (int)$_POST['accuracy'] : null)
                   : HO::confirm($ref, $uid, $uid, (string)($_POST['code'] ?? ''), $photo, $num('lat'), $num('lng'), isset($_POST['accuracy']) ? (int)$_POST['accuracy'] : null);
    $out(['success' => true, 'method' => $res, 'message' => $res === 'code' ? 'Handover recorded. The buyer has 48 hours to report a problem, then you are paid.' : 'Photo recorded. The buyer will be asked to confirm delivery.']);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/handover: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
