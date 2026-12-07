<?php
// Read-only partner API (v12, app/Services/PartnerApiService.php). Send the key in the X-API-Key header.
// GET /api/v1/partner.php?resource=products[&limit=100&offset=0&category=<slug>&updated_since=2026-12-01]
// GET /api/v1/partner.php?resource=prices
require_once dirname(__DIR__, 2) . '/config/helpers.php';
use IqpBox\Services\PartnerApiService as PA;
header('Content-Type: application/json'); header('Cache-Control: no-store'); header('X-Robots-Tag: noindex');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a, JSON_UNESCAPED_SLASHES); exit; };
try {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') $out(['success' => false, 'error' => 'Use GET.'], 405);
    $k = PA::auth(trim((string)($_SERVER['HTTP_X_API_KEY'] ?? '')));
    if (!$k) $out(['success' => false, 'error' => 'Missing or invalid X-API-Key.'], 401);
    if (!\IqpBox\Security\RateLimiter::hit('partner_api', (string)$k['id'], 600, 3600)) $out(['success' => false, 'error' => 'Rate limit: 600 requests an hour.'], 429);
    $res = (string)($_GET['resource'] ?? '');
    if (!in_array($res, PA::SCOPES, true)) $out(['success' => false, 'error' => 'resource must be products or prices.'], 400);
    if (!in_array($res, $k['scopes'], true)) $out(['success' => false, 'error' => 'This key may not read ' . $res . '.'], 403);
    $data = $res === 'products' ? PA::products($_GET) : PA::prices();
    $out(['success' => true, 'resource' => $res, 'count' => count($data), 'generated_at' => date('c'), 'data' => $data]);
} catch (\Throwable $e) { error_log('partner api: ' . $e->getMessage()); $out(['success' => false, 'error' => 'Server error.'], 500); }
