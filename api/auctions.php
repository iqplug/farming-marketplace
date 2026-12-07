<?php
// Auctions and live selling at stalls (v12, app/Services/AuctionService.php, LiveStallService.php).
// GET  ?action=product&product_id=N        the running auction on a product (anyone)
// GET  ?action=mine                        a seller's auctions and live session
// POST action=bid (id, amount)                                              buyers
// POST action=create (product_id, qty, start_price, min_step, ends_at) | cancel (id)   sellers
// POST action=live_start (note, product_id, video_url, minutes) | live_stop             stall owners
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\AuctionService as AU;
use IqpBox\Services\LiveStallService as LS;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
$num = fn(string $k) => (float)str_replace(',', '', (string)($_POST[$k] ?? '0'));
try {
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    $u = isLoggedIn() ? auth() : null; $uid = (int)($u['id'] ?? 0);
    if ($action === 'product') {
        $pid = (int)($_GET['product_id'] ?? 0);
        if (\DB::fetch("SELECT id FROM auctions WHERE product_id=? AND status='open' AND ends_at <= NOW() LIMIT 1", [$pid])) AU::closeDue();
        $out(['success' => true, 'auction' => AU::forProduct($pid, $uid ?: null)]);
    }
    if (!$u) $out(['success' => false, 'message' => 'Sign in to bid.', 'signin' => true], 401);
    $seller = in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true);
    if ($action === 'mine') {
        if (!$seller) $out(['success' => false, 'message' => 'For sellers.'], 403);
        $out(['success' => true, 'auctions' => AU::forSeller($uid), 'live' => LS::mine($uid),
            'has_stall' => (bool)\DB::fetch('SELECT id FROM world_stalls WHERE seller_id=? LIMIT 1', [$uid])]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('auctions:' . $action, (string)$uid, $action === 'bid' ? 120 : 30, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour. Try again later.'], 429);
    if ($action === 'bid') {
        $r = AU::bid($uid, (int)($_POST['id'] ?? 0), $num('amount'));
        $out(['success' => true, 'message' => 'You are the top bidder.' . ($r['extended'] ? ' The clock moved to 2 minutes so others can answer.' : '') . ' Nothing is charged unless you win; then you get an order to pay.']);
    }
    if (!$seller) $out(['success' => false, 'message' => 'For sellers.'], 403);
    if ($action === 'create') {
        AU::create($uid, (int)($_POST['product_id'] ?? 0), (int)($_POST['qty'] ?? 0), $num('start_price'), $num('min_step'), (string)($_POST['ends_at'] ?? ''));
        $out(['success' => true, 'message' => 'Auction is running. It shows on the product page and in Farm World.']);
    }
    if ($action === 'cancel') { AU::cancel($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'Auction cancelled.']); }
    if ($action === 'live_start') {
        LS::start($uid, (string)($_POST['note'] ?? ''), (int)($_POST['product_id'] ?? 0) ?: null, (string)($_POST['video_url'] ?? ''), (int)($_POST['minutes'] ?? 60));
        $out(['success' => true, 'message' => 'You are live. Farm World shows it at your stall.']);
    }
    if ($action === 'live_stop') { LS::stop($uid); $out(['success' => true, 'message' => 'You are no longer live.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/auctions: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
