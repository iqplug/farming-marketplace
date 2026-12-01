<?php
// Flutterwave webhook. Set this URL in your Flutterwave dashboard: https://YOUR-DOMAIN/api/webhooks/flutterwave.php
// Signed requests only; each event is processed once; value is given only after re-verifying with Flutterwave.
require_once dirname(__DIR__, 2) . '/config/helpers.php';
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); header('Allow: POST'); exit; }
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 200000) { http_response_code(413); exit; }
$headers = function_exists('getallheaders') ? (getallheaders() ?: []) : [];
foreach ($_SERVER as $k => $v) if (str_starts_with($k, 'HTTP_')) $headers[str_replace('_', '-', strtolower(substr($k, 5)))] = $v;
try { [$code, $msg] = (new \IqpBox\Services\PaymentGatewayService())->webhook('flutterwave', $raw, $headers); }
catch (\Throwable $e) { error_log('flutterwave webhook: ' . $e->getMessage()); [$code, $msg] = [500, 'error']; }
http_response_code($code); header('Content-Type: application/json'); echo json_encode(['result' => $msg]);
