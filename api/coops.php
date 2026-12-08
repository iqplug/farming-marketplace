<?php
// v13 C3 cooperatives (app/Services/CooperativeService.php). Signed in.
// GET ?action=mine | list      POST action=create name state reg_no | join id | decide member_id approve=1|0 | leave
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\CooperativeService as CO;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? 'mine'));
    if ($action === 'mine') $out(['success' => true, 'coop' => CO::mine($uid), 'list' => CO::verifiedList()]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('coops', (string)$uid, 40, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    if ($action === 'create') { CO::create($uid, (string)($_POST['name'] ?? ''), (string)($_POST['state'] ?? ''), (string)($_POST['reg_no'] ?? '')); $out(['success' => true, 'message' => 'Cooperative created. IQP staff will verify it before others can join.']); }
    if ($action === 'join') { CO::requestJoin($uid, (int)($_POST['id'] ?? 0)); $out(['success' => true, 'message' => 'Request sent to the cooperative.']); }
    if ($action === 'decide') { $m = CO::mine($uid); CO::decide($uid, (int)($m['id'] ?? 0), (int)($_POST['member_id'] ?? 0), ($_POST['approve'] ?? '') === '1'); $out(['success' => true, 'message' => 'Saved.']); }
    if ($action === 'leave') { CO::leave($uid); $out(['success' => true, 'message' => 'You left the cooperative.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/coops: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
