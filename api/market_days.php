<?php
// Market days for sellers (v12, app/Services/MarketDayService.php). GET ?action=mine; POST action=join (id, offer) | leave (id).
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\MarketDayService as MD;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0);
    if (!in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true)) $out(['success' => false, 'message' => 'Market days are for sellers.'], 403);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if ($action === 'mine') $out(['success' => true, 'days' => MD::forSeller($uid)]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('market_days', (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many changes. Try again later.'], 429);
    if ($action === 'join') { MD::join($uid, (int)($_POST['id'] ?? 0), (string)($_POST['offer'] ?? '')); $out(['success' => true, 'message' => 'You are listed for this market day.']); }
    if ($action === 'leave') { MD::leave($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'You left this market day.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/market_days: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
