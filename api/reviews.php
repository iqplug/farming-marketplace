<?php
// Verified reviews (v12, app/Services/ReviewService.php).
// GET  ?action=eligible            the signed-in buyer's delivered items not yet reviewed
// GET  ?action=seller              reviews of the signed-in seller's products
// POST action=create (multipart, CSRF token, order_item_id, rating 1-5, comment, optional photo "photo")
// POST action=reply  (CSRF token, review_id, text)   the seller's one reply
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\ReviewService as RV;
use IqpBox\Security\RateLimiter;
header('Content-Type: application/json');
header('Cache-Control: no-store');
$action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0);
    if ($action === 'eligible') $out(['success' => true, 'items' => RV::eligible($uid)]);
    if ($action === 'seller') $out(['success' => true, 'reviews' => RV::forSeller($uid)]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!RateLimiter::hit('reviews:' . $action, (string)$uid, 30, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour. Try again later.'], 429);
    if ($action === 'create') {
        $photo = null;
        if (!empty($_FILES['photo']['name'])) {
            $photo = uploadImage($_FILES['photo'], 'reviews');
            if (!$photo) $out(['success' => false, 'message' => 'The photo was not accepted. Use a JPG, PNG or WebP under 5 MB.'], 422);
        }
        try {
            $id = RV::create($uid, (int)($_POST['order_item_id'] ?? 0), (int)($_POST['rating'] ?? 0), (string)($_POST['comment'] ?? ''), $photo);
        } catch (\Throwable $e) {
            if ($photo) @unlink(dirname(__DIR__) . '/' . ltrim($photo, '/'));
            throw $e;
        }
        $out(['success' => true, 'id' => $id, 'message' => 'Thank you. Your review is on the product page.']);
    }
    if ($action === 'reply') {
        RV::reply($uid, (int)($_POST['review_id'] ?? 0), (string)($_POST['text'] ?? ''));
        $out(['success' => true, 'message' => 'Reply posted.']);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('reviews api: ' . $e->getMessage());
    $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
