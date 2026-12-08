<?php
// v13 Phase B: Farm World's live layer (app/Services/WorldLiveService.php, SharedCartService.php).
// GET  ?city_id=N        prices, auctions, group buys, live stalls, open loads; plus the viewer's shared cart if any
// POST action=share_create | share_join token | share_add cart_id product_id qty | share_take cart_id | share_revoke cart_id
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\SharedCartService as SC;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    $uid = isLoggedIn() ? (int)(auth()['id'] ?? 0) : 0;
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        $city = (int)($_GET['city_id'] ?? 0);
        if (!\IqpBox\Security\RateLimiter::hit('world_live', session_id() ?: ($_SERVER['REMOTE_ADDR'] ?? 'x'), 600, 3600)) $out(['success' => false, 'message' => 'Too many requests.'], 429);
        $out(['success' => true] + \IqpBox\Services\WorldLiveService::forCity($city, $uid ?: null) + ['shared' => $uid ? SC::active($uid) : null]);
    }
    if (!$uid) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('world_share', (string)$uid, 120, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    $action = (string)($_POST['action'] ?? ''); $cid = (int)($_POST['cart_id'] ?? 0);
    if ($action === 'share_create') { [$id, $tok] = SC::create($uid); $out(['success' => true, 'cart_id' => $id, 'token' => $tok, 'shared' => SC::view($uid, $id)]); }
    if ($action === 'share_join') { $id = SC::join($uid, (string)($_POST['token'] ?? '')); $out(['success' => true, 'shared' => SC::view($uid, $id)]); }
    if ($action === 'share_add') { SC::add($uid, $cid, (int)($_POST['product_id'] ?? 0), (int)($_POST['qty'] ?? 1)); $out(['success' => true, 'shared' => SC::view($uid, $cid)]); }
    if ($action === 'share_take') { $n = SC::takeMine($uid, $cid); $out(['success' => true, 'moved' => $n, 'message' => $n . ' item(s) moved to your cart. Pay for them at checkout.']); }
    if ($action === 'share_revoke') { SC::revoke($uid, $cid); $out(['success' => true, 'message' => 'Shared cart ended.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/world_live: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
