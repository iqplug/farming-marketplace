<?php
// v15.1 Web Push (app/Services/PushService.php), used by the main site and the IQP Rider app.
// GET  action=key                 the public VAPID key and how many devices the user has turned on
// POST action=subscribe           subscription (JSON from PushManager), app site|rider
// POST action=unsubscribe         endpoint
// POST action=test                sends "Notifications are on" to the user's devices
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\PushService as P;
use IqpBox\Security\RateLimiter;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.'], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET') {
        if ($action === 'key') $out(['success' => true, 'key' => P::keys()['public'], 'devices' => P::count($uid)]);
        $out(['success' => false, 'message' => 'Unknown action.'], 400);
    }
    verifyCsrf();
    if (!RateLimiter::hit('push:' . $action, (string)$uid, 30, 3600)) $out(['success' => false, 'message' => 'Too many tries. Try again later.'], 429);
    switch ($action) {
        case 'subscribe':
            $sub = json_decode((string)($_POST['subscription'] ?? ''), true);
            if (!is_array($sub)) $out(['success' => false, 'message' => 'This browser did not give a subscription.'], 422);
            P::subscribe($uid, $sub, (string)($_POST['app'] ?? 'site'), (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
            $out(['success' => true, 'devices' => P::count($uid), 'message' => 'Notifications are on for this device.']);
        case 'unsubscribe':
            P::unsubscribe($uid, (string)($_POST['endpoint'] ?? ''));
            $out(['success' => true, 'devices' => P::count($uid), 'message' => 'Notifications are off for this device.']);
        case 'test':
            P::queue($uid, 'Notifications are on', 'You will hear from IQP here about orders, deliveries and payments.', (string)($_POST['app'] ?? '') === 'rider' ? riderUrl() : '/notifications', 'test', 'normal');
            $out(['success' => true, 'message' => 'Test sent. It should arrive in a few seconds.']);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/push: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
