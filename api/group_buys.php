<?php
// Group buying (v12, app/Services/GroupBuyService.php).
// GET  ?action=product&product_id=N          the open group buy on a product (anyone)
// GET  ?action=mine                          a seller's group buys
// POST action=pledge (id, qty) | withdraw (id)                         buyers
// POST action=create (product_id, group_price, target, min_pledge, deadline) | close (id)   sellers
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\GroupBuyService as GB;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    $u = isLoggedIn() ? auth() : null; $uid = (int)($u['id'] ?? 0);
    if ($action === 'product') $out(['success' => true, 'group' => GB::forProduct((int)($_GET['product_id'] ?? 0), $uid ?: null)]);
    if (!$u) $out(['success' => false, 'message' => 'Sign in to join a group buy.', 'signin' => true], 401);
    $seller = in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true);
    if ($action === 'mine') { if (!$seller) $out(['success' => false, 'message' => 'For sellers.'], 403); $out(['success' => true, 'groups' => GB::forSeller($uid)]); }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('group_buys:' . $action, (string)$uid, 30, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour. Try again later.'], 429);
    if ($action === 'pledge') { GB::pledge($uid, (int)($_POST['id'] ?? 0), (int)($_POST['qty'] ?? 0)); $out(['success' => true, 'message' => 'Pledged. Nothing is charged unless the group reaches its target; then you get an order to pay.']); }
    if ($action === 'withdraw') { GB::withdraw($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'Your pledge was withdrawn.']); }
    if (!$seller) $out(['success' => false, 'message' => 'For sellers.'], 403);
    if ($action === 'create') {
        GB::create($uid, (int)($_POST['product_id'] ?? 0), (float)str_replace(',', '', (string)($_POST['group_price'] ?? '0')), (int)($_POST['target'] ?? 0), (int)($_POST['min_pledge'] ?? 0), (string)($_POST['deadline'] ?? ''));
        $out(['success' => true, 'message' => 'Group buy is open. It shows on the product page.']);
    }
    if ($action === 'close') { $r = GB::closeNow($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'Closed: ' . $r['orders'] . ' order(s) sent to buyers to pay.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/group_buys: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
