<?php
// ForgeLayer webhook (v12 crypto). In the ForgeLayer dashboard, add this URL with the event deposit_confirmed:
//   https://YOUR-DOMAIN/api/webhooks/forgelayer.php
// and put the same signing secret in FORGELAYER_WEBHOOK_SECRET. Signed, fresh messages only; each transaction counts once.
require_once dirname(__DIR__, 2) . '/config/helpers.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }
if (!\IqpBox\Services\ForgeLayerService::enabled()) { http_response_code(404); exit; }
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 100000) { http_response_code(413); exit; }
$headers = [];
foreach ($_SERVER as $k => $v) if (str_starts_with($k, 'HTTP_')) $headers[str_replace('_', '-', strtolower(substr($k, 5)))] = $v;
try { [$code, $msg] = \IqpBox\Services\ForgeLayerService::webhook($raw, $headers); }
catch (\Throwable $e) { error_log('forgelayer webhook: ' . $e->getMessage()); [$code, $msg] = [500, 'error']; }
http_response_code($code); header('Content-Type: application/json'); echo json_encode(['result' => $msg]);
