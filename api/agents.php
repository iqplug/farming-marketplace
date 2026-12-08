<?php
// v13 A4 agents (app/Services/AgentService.php). Signed in.
// GET  ?action=me (status, farmers, commission) | ?action=orders&farmer_id=N
// POST action=apply area | register_farmer name phone village lga state consent=1 | confirm_phone farmer_id code | resend_code farmer_id
//      list_product farmer_id + product fields + image file | dispatch farmer_id ref waybill [photo file] | bank farmer_id bank_code account_number [account_name]
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\AgentService as AG;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $uid = (int)(auth()['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? 'me'));
    $fid = (int)($_POST['farmer_id'] ?? ($_GET['farmer_id'] ?? 0));
    if ($action === 'me') {
        $me = AG::me($uid);
        $out(['success' => true, 'agent' => $me, 'consent' => AG::CONSENT, 'farmers' => $me && $me['status'] === 'approved' ? AG::farmers($uid) : [], 'commission' => AG::commission($uid),
              'banks' => \IqpBox\Services\PayoutService::banks(), 'categories' => \DB::fetchAll('SELECT id, name FROM categories WHERE active=1 ORDER BY name')]);
    }
    if ($action === 'orders') $out(['success' => true, 'orders' => AG::farmerOrders($uid, $fid)]);
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('agents:' . $action, (string)$uid, 60, 3600)) $out(['success' => false, 'message' => 'Too many in the last hour.'], 429);
    if ($action === 'apply') { AG::apply($uid, (string)($_POST['area'] ?? '')); $out(['success' => true, 'message' => 'Application sent. Staff will check it and set your commission.']); }
    if ($action === 'register_farmer') {
        $id = AG::registerFarmer($uid, $_POST);
        $out(['success' => true, 'farmer_id' => $id, 'message' => \IqpBox\Services\PhoneCodeService::smsReady() ? 'Farmer registered. A code was texted to their phone; enter it to confirm the number.' : 'Farmer registered.']);
    }
    if ($action === 'confirm_phone') { AG::confirmFarmerPhone($uid, $fid, (string)($_POST['code'] ?? '')); $out(['success' => true, 'message' => 'Phone confirmed.']); }
    if ($action === 'resend_code') { AG::resendFarmerCode($uid, $fid); $out(['success' => true, 'message' => 'A new code was sent.']); }
    if ($action === 'list_product') {
        $img = !empty($_FILES['image']['name']) ? uploadImage($_FILES['image'], 'products') : null;
        AG::listProduct($uid, $fid, $_POST, $img);
        $out(['success' => true, 'message' => 'Listed for the farmer. Staff check it before it goes live.']);
    }
    if ($action === 'dispatch') {
        $photo = !empty($_FILES['photo']['name']) ? uploadImage($_FILES['photo'], 'dispatch') : null;
        AG::dispatchFor($uid, $fid, (string)($_POST['ref'] ?? ''), (string)($_POST['waybill'] ?? ''), $photo);
        $out(['success' => true, 'message' => 'Marked as dispatched. The buyer has been told.']);
    }
    if ($action === 'bank') { AG::saveFarmerBank($uid, $fid, $_POST); $out(['success' => true, 'message' => 'Bank account saved in the farmer\'s name.']); }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\InvalidArgumentException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/agents: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
