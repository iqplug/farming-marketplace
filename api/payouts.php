<?php
// Seller payouts (v12, app/Services/PayoutService.php). Sellers and approved IQP Riders (v15.0).
// GET  ?action=summary          balance, account (number masked), history, banks, whether automatic payouts are on
// POST action=account           bank_code, account_number, account_name (ignored when the bank supplies it), auto_payout
// POST action=request           amount
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\PayoutService as PO;
use IqpBox\Security\RateLimiter;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0);
    // v15.0: approved IQP Riders withdraw their delivery earnings through the same flow
    $rider = dbTableExists('riders') && \DB::fetch("SELECT 1 x FROM riders WHERE user_id=? AND status='approved'", [$uid]);
    if (!$rider && !in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true)) $out(['success' => false, 'message' => 'Payouts are for sellers and IQP Riders.'], 403);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if ($action === 'summary') {
        $a = PO::account($uid);
        $out(['success' => true, 'balance' => PO::balance($uid), 'minimum' => PO::minimum(), 'auto_available' => PO::autoEnabled(),
            'commission' => PO::commissionPaid($uid), 'commission_percent' => \IqpBox\Services\EscrowService::commissionPercent(),
            'account' => $a ? ['bank_code' => $a['bank_code'], 'bank_name' => $a['bank_name'], 'account_name' => $a['account_name'],
                'last4' => substr((string)$a['account_number'], -4), 'verified' => $a['verified_at'] !== null, 'auto_payout' => (bool)$a['auto_payout']] : null,
            'history' => PO::history($uid), 'banks' => PO::banks()]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!RateLimiter::hit('payouts:' . $action, (string)$uid, 10, 3600)) $out(['success' => false, 'message' => 'Too many tries in the last hour. Try again later.'], 429);
    if ($action === 'account') {
        $a = PO::saveAccount($uid, ['bank_code' => (string)($_POST['bank_code'] ?? ''), 'account_number' => (string)($_POST['account_number'] ?? ''),
            'account_name' => (string)($_POST['account_name'] ?? ''), 'auto_payout' => ($_POST['auto_payout'] ?? '') === '1']);
        $out(['success' => true, 'message' => $a['verified_at'] ? 'Saved. The bank confirmed the name: ' . $a['account_name'] . '.' : 'Saved. IQP staff will check the name before the first payout.']);
    }
    if ($action === 'request') {
        $id = PO::request($uid, (float)str_replace(',', '', (string)($_POST['amount'] ?? '0')));
        $out(['success' => true, 'message' => PO::autoEnabled() ? 'Requested. It will be sent to your bank within the hour.' : 'Requested. IQP staff will send it and you will get a notification.', 'id' => $id]);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) {
    $out(['success' => false, 'message' => $e->getMessage()], 422);
} catch (\Throwable $e) {
    error_log('api/payouts: ' . $e->getMessage());
    $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500);
}
