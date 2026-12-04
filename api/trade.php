<?php
// Farm World Trade Desk API (see app/Services/TradeService.php).
// GET  ?action=board&city_id=           open requests, this town first (public)
// GET  ?action=wholesalers&city_id=     wholesaler stalls in this town (public)
// GET  ?action=matching                 requests a seller can quote on (seller)
// GET  ?action=stages&ref=              where an order is: payment, escrow, dispatch, dispute (buyer or seller in it)
// POST action=post | dispatch | report  (signed in, CSRF token; dispatch may carry a photo file "photo")
// Quotes, accepting a quote and payment use api/rfq.php and api/pay.php.
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\TradeService;
header('Content-Type: application/json');
$in = $_POST ?: (json_decode((string)file_get_contents('php://input'), true) ?: []);
$action = (string)($in['action'] ?? ($_GET['action'] ?? 'board'));
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
$uid = isLoggedIn() ? (int)(auth()['id'] ?? 0) : 0;
try {
    if ($action === 'board') $out(['success' => true] + TradeService::board((int)($_GET['city_id'] ?? 0), $uid ?: null));
    if ($action === 'wholesalers') $out(['success' => true, 'wholesalers' => TradeService::wholesalers((int)($_GET['city_id'] ?? 0))]);
    if (!$uid) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    if ($action === 'matching') $out(['success' => true, 'requests' => TradeService::matching($uid)]);
    if ($action === 'stages') { $s = TradeService::stages((string)($_GET['ref'] ?? ''), $uid); $s ? $out(['success' => true, 'order' => $s]) : $out(['success' => false, 'message' => 'Order not found.'], 404); }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($in['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('trade:' . $action, (string)$uid, 30, 3600)) $out(['success' => false, 'message' => 'Too many requests. Try again later.'], 429);
    if ($action === 'post') { $id = TradeService::post($uid, (int)($in['city_id'] ?? 0), $in); $out(['success' => true, 'id' => $id, 'message' => 'Request posted. Sellers can now send quotes.']); }
    if ($action === 'dispatch') {
        TradeService::assertCanDispatch((string)($in['ref'] ?? ''), $uid);   // before storing any photo
        $photo = !empty($_FILES['photo']['name']) ? uploadImage($_FILES['photo'], 'dispatch') : null;
        if (!empty($_FILES['photo']['name']) && !$photo) $out(['success' => false, 'message' => 'The photo was not accepted. Use a JPG, PNG or WebP under 5 MB.'], 422);
        TradeService::dispatch((string)($in['ref'] ?? ''), $uid, (string)($in['waybill'] ?? ''), $photo);
        $out(['success' => true, 'message' => 'Marked as dispatched. The buyer has been told.']);
    }
    if ($action === 'report') { $id = TradeService::reportProblem((string)($in['ref'] ?? ''), $uid, (string)($in['reason'] ?? ''), !empty($in['seller_id']) ? (int)$in['seller_id'] : null); $out(['success' => true, 'dispute' => $id, 'message' => 'Problem reported. The payment stays in escrow while IQP staff look at it with you and the seller.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('trade api: ' . $e->getMessage());
    $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
