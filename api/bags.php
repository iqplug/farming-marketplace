<?php
// Bag QR codes (v12, app/Services/BagCodeService.php). Sellers only.
// GET  ?action=mine                       my codes
// POST action=create (product_id, quantity, unit, bags, farm_location, harvested_on, packed_on, batch_label, notes)
// POST action=event  (id, event packed|shipped|note, detail)
// POST action=withdraw (id)
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\BagCodeService as BC;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0);
    if (!in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true)) $out(['success' => false, 'message' => 'Bag codes are for sellers.'], 403);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if ($action === 'mine') $out(['success' => true, 'codes' => BC::mine($uid), 'site' => rtrim(SITE_URL, '/')]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('bags:' . $action, (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour. Try again later.'], 429);
    if ($action === 'create') { $r = BC::create($uid, $_POST); $out(['success' => true, 'message' => 'Code ' . $r['code'] . ' made. Print its labels below.', 'code' => $r['code']]); }
    if ($action === 'event') { BC::addEvent($uid, (int)($_POST['id'] ?? 0), (string)($_POST['event'] ?? ''), (string)($_POST['detail'] ?? '')); $out(['success' => true, 'message' => 'Update added. Anyone who scans the bag sees it.']); }
    if ($action === 'withdraw') { BC::withdraw($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'Code withdrawn. Scans now say so.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('api/bags: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
