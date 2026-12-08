<?php
// v13 measurement (app/Services/WorldEventService.php). POST session=<16 hex> event=<name> [target_id city_id source=world|site]
// No IP address or browser details are stored. Rate limited per session.
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json'); header('Cache-Control: no-store');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
$in = $_POST ?: (json_decode((string)file_get_contents('php://input'), true) ?: []);
$session = (string)($in['session'] ?? '');
if (!preg_match('/^[a-f0-9]{16}$/', $session) || !\IqpBox\Security\RateLimiter::hit('events', $session, 600, 3600)) { http_response_code(204); exit; }
try {
    $uid = isLoggedIn() ? (int)(auth()['id'] ?? 0) : null;
    \IqpBox\Services\WorldEventService::record($session, $uid, (int)($in['city_id'] ?? 0) ?: null, (string)($in['event'] ?? ''), (int)($in['target_id'] ?? 0) ?: null, (string)($in['source'] ?? 'world'));
} catch (\Throwable $e) { error_log('events: ' . $e->getMessage()); }
http_response_code(204);
