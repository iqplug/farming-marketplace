<?php
// Notification choices (v12): WhatsApp order updates on/off. GET returns {available, on}; POST whatsapp=1|0 (CSRF).
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\WhatsAppService as WA;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') $out(['success' => true, 'available' => WA::enabled(), 'on' => WA::optedIn($uid), 'has_phone' => userSmsPhone($uid) !== '']);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('notify_prefs', (string)$uid, 20, 3600)) $out(['success' => false, 'message' => 'Too many changes. Try again later.'], 429);
    $on = ($_POST['whatsapp'] ?? '') === '1';
    WA::setOptIn($uid, $on);
    $out(['success' => true, 'on' => $on, 'message' => $on ? 'WhatsApp updates are on.' : 'WhatsApp updates are off.']);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('notify_prefs: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
