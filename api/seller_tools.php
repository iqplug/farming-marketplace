<?php
// v13 A6 seller tools (app/Services/SellerToolsService.php). Signed-in sellers.
// GET ?action=stats | ?action=price_hint&product_id=N      POST action=low_stock product_id level (empty = off)
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\SellerToolsService as ST;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? 'stats'));
    if ($action === 'stats') $out(['success' => true, 'stats' => ST::stats14($uid), 'low' => \DB::fetchAll('SELECT id, name, stock, unit, low_stock_level FROM products WHERE seller_id=? AND low_stock_level IS NOT NULL ORDER BY name', [$uid])]);
    if ($action === 'price_hint') {
        $pid = (int)($_GET['product_id'] ?? 0);
        if (!\DB::fetch('SELECT id FROM products WHERE id=? AND seller_id=?', [$pid, $uid])) $out(['success' => false, 'message' => 'Product not found.'], 404);
        $out(['success' => true, 'hint' => ST::priceHint($pid)]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if ($action === 'low_stock') {
        $lv = trim((string)($_POST['level'] ?? ''));
        ST::setLowStock($uid, (int)($_POST['product_id'] ?? 0), $lv === '' ? null : (int)$lv);
        $out(['success' => true, 'message' => $lv === '' ? 'Alert switched off.' : 'We will tell you when stock falls to ' . (int)$lv . '.']);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/seller_tools: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
