<?php
// v13 A7: a partner answers a request. POST JSON {request_id, kind, status: approved|declined|done, note}
// with header X-IQP-Signature: sha256=<HMAC-SHA256 of the body with PARTNER_<KIND>_SECRET>. See docs/PARTNERS.md.
require_once dirname(__DIR__, 2) . '/config/helpers.php';
header('Content-Type: application/json');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
$raw = (string)file_get_contents('php://input');
if (strlen($raw) > 20000) { http_response_code(413); exit; }
try { [$code, $msg] = \IqpBox\Services\PartnerService::callback($raw, (string)($_SERVER['HTTP_X_IQP_SIGNATURE'] ?? '')); }
catch (\Throwable $e) { error_log('partner callback: ' . $e->getMessage()); [$code, $msg] = [500, 'error']; }
http_response_code($code); echo json_encode(['result' => $msg]);
