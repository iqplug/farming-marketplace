<?php
// v13 A2 quality grades (app/Services/QualityService.php).
// GET  ?action=guides[&category_id=N] | ?action=order&ref=REF (buyer or seller of the order) | ?action=record&seller_id=N
// POST action=grade order_item_id grade photos[] (seller)  |  action=dispute order_item_id reason (buyer)
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\QualityService as Q;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if ($action === 'guides') $out(['success' => true, 'guides' => Q::guides((int)($_GET['category_id'] ?? 0) ?: null)]);
    if ($action === 'record') $out(['success' => true, 'record' => Q::sellerRecord((int)($_GET['seller_id'] ?? 0))]);
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    if ($action === 'order') {
        $o = \DB::fetch('SELECT id, buyer_id FROM orders WHERE order_ref=?', [(string)($_GET['ref'] ?? '')]);
        if (!$o || ((int)$o['buyer_id'] !== $uid && !\DB::fetch('SELECT 1 x FROM order_items WHERE order_id=? AND seller_id=? LIMIT 1', [(int)$o['id'], $uid]))) $out(['success' => false, 'message' => 'Order not found.'], 404);
        $items = \DB::fetchAll('SELECT id, product_name, qty, unit, seller_id FROM order_items WHERE order_id=?', [(int)$o['id']]);
        $out(['success' => true, 'items' => $items, 'grades' => (object)Q::forOrder((int)$o['id'])]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('quality', (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    if ($action === 'grade') {
        $photos = [];
        if (!empty($_FILES['photos']['name']) && is_array($_FILES['photos']['name'])) {
            foreach (array_keys($_FILES['photos']['name']) as $k) {
                if (count($photos) >= 4 || empty($_FILES['photos']['name'][$k])) continue;
                $f = ['name' => $_FILES['photos']['name'][$k], 'type' => $_FILES['photos']['type'][$k], 'tmp_name' => $_FILES['photos']['tmp_name'][$k], 'error' => $_FILES['photos']['error'][$k], 'size' => $_FILES['photos']['size'][$k]];
                if ($p = uploadImage($f, 'grades')) $photos[] = $p;
            }
        }
        Q::grade($uid, (int)($_POST['order_item_id'] ?? 0), (string)($_POST['grade'] ?? ''), $photos, false);
        $out(['success' => true, 'message' => 'Grade saved. The buyer sees it with your photos.']);
    }
    if ($action === 'dispute') { Q::dispute($uid, (int)($_POST['order_item_id'] ?? 0), (string)($_POST['reason'] ?? '')); $out(['success' => true, 'message' => 'Dispute opened. The seller\'s escrow is on hold while staff check.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/quality: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
