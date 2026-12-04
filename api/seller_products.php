<?php
// Sellers list their own products (see app/Services/SellerProductService.php).
// GET  ?action=mine                 the signed-in seller's products with their review status
// GET  ?action=categories           categories to pick from (public)
// POST action=create (multipart, CSRF token, photo file "photo") → saved as pending for staff review
// POST action=update (multipart, CSRF token, id, any of the fields, optional photo) → see SellerProductService::update
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\SellerProductService as SP;
header('Content-Type: application/json');
header('Cache-Control: no-store');
$action = (string)($_POST['action'] ?? ($_GET['action'] ?? 'mine'));
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if ($action === 'categories') $out(['success' => true, 'categories' => \DB::fetchAll('SELECT id, name FROM categories WHERE active=1 ORDER BY sort_order, name')]);
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0); $role = (string)($u['role'] ?? '');
    if ($action === 'mine') $out(['success' => true, 'products' => SP::mine($uid), 'can_sell' => in_array($role, SP::SELLER_ROLES, true)]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    $_POST['csrf_token'] = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    verifyCsrf();
    if ($action === 'update') {
        if (!\IqpBox\Security\RateLimiter::hit('seller_products:update', (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many changes in the last hour. Try again later.'], 429);
        $photo = null;
        if (!empty($_FILES['photo']['name'])) {
            $photo = uploadImage($_FILES['photo'], 'products');
            if (!$photo) $out(['success' => false, 'message' => 'The photo was not accepted. Use a JPG, PNG or WebP under 5 MB.'], 422);
        }
        try {
            $r = SP::update($uid, $role, (int)($_POST['id'] ?? 0), $_POST, $photo);
        } catch (\Throwable $e) {
            if ($photo) @unlink(dirname(__DIR__) . '/' . ltrim($photo, '/'));
            throw $e;
        }
        $out(['success' => true, 'waiting' => $r['waiting'], 'message' => $r['waiting']
            ? 'Saved. Price and stock changes are live now; the other changes show once IQP staff approve them.'
            : 'Saved. Your changes are live.']);
    }
    if ($action !== 'create') $out(['success' => false, 'message' => 'Unknown action.'], 400);
    if (!in_array($role, SP::SELLER_ROLES, true)) $out(['success' => false, 'message' => 'Only seller accounts can list products. Register as a farmer or wholesaler.'], 403);
    if (!\IqpBox\Security\RateLimiter::hit('seller_products:create', (string)$uid, 20, 3600)) $out(['success' => false, 'message' => 'You have listed a lot in the last hour. Try again later.'], 429);
    if (empty($_FILES['photo']['name'])) $out(['success' => false, 'message' => 'Add a photo of the produce. Buyers do not see listings without one.'], 422);
    $photo = uploadImage($_FILES['photo'], 'products');
    if (!$photo) $out(['success' => false, 'message' => 'The photo was not accepted. Use a JPG, PNG or WebP under 5 MB.'], 422);
    try {
        $id = SP::create($uid, $role, $_POST, $photo);
    } catch (\Throwable $e) {
        @unlink(dirname(__DIR__) . '/' . ltrim($photo, '/'));   // do not keep photos of listings that were refused
        throw $e;
    }
    \IqpBox\Services\ImageVariants::make(dirname(__DIR__) . '/' . ltrim($photo, '/'));
    $out(['success' => true, 'id' => $id, 'message' => 'Listed. IQP staff check every new listing; it shows in the shop once approved.']);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('seller products api: ' . $e->getMessage());
    $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
