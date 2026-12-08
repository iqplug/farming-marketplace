<?php
// Partner services and identity checks (v12, app/Services/PartnerService.php, IdentityService.php). Signed in only.
// GET  ?action=mine                       your requests, cash-advance limit, latest ID check, what is switched on
// POST action=request kind=pay_later|cash_advance|storage|inspection consent=1 (+ order | amount,purpose | product_id,qty,weeks,location)
// POST action=id_check nin=...
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\PartnerService as PS;
use IqpBox\Services\IdentityService as ID;
header('Content-Type: application/json'); header('Cache-Control: no-store');
$out = function (array $a, int $code = 200) { http_response_code($code); echo json_encode($a); exit; };
try {
    if (!isLoggedIn()) $out(['success' => false, 'message' => 'Sign in first.', 'signin' => true], 401);
    $u = auth(); $uid = (int)($u['id'] ?? 0);
    $action = (string)($_POST['action'] ?? ($_GET['action'] ?? ''));
    if ($action === 'mine') {
        $seller = in_array($u['role'] ?? '', \IqpBox\Services\SellerProductService::SELLER_ROLES, true);
        $out(['success' => true, 'enabled' => PS::enabled(), 'identity' => ID::enabled(), 'requests' => PS::mine($uid),
            'advance_limit' => $seller ? PS::advanceLimit($uid) : null, 'id_check' => ID::latest($uid)]);
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') $out(['success' => false, 'message' => 'Use POST.'], 405);
    verifyCsrf();
    if (!\IqpBox\Security\RateLimiter::hit('partners:' . $action, (string)$uid, 10, 3600)) $out(['success' => false, 'message' => 'Too many tries in the last hour. Try again later.'], 429);
    if ($action === 'request') {
        $kind = (string)($_POST['kind'] ?? '');
        $id = PS::request($uid, $kind, $_POST);
        $out(['success' => true, 'message' => 'Sent to ' . (PS::enabled()[$kind] ?? 'the partner') . ' (request #' . $id . '). They will contact you; the answer also shows in Dashboard → Partner services.']);
    }
    if ($action === 'id_check') {
        $r = ID::check($uid, 'nin', (string)($_POST['nin'] ?? ''));
        $out(['success' => true, 'result' => $r['result'], 'message' => $r['result'] === 'match' ? 'Checked: the name on your NIN matches your account.' : 'The name on that NIN does not match your account name. Check your account name in Account settings, or contact support.']);
    }
    $out(['success' => false, 'message' => 'Unknown action.'], 400);
} catch (\DomainException $e) { $out(['success' => false, 'message' => $e->getMessage()], 422); }
catch (\Throwable $e) { error_log('api/partners: ' . $e->getMessage()); $out(['success' => false, 'message' => 'Something went wrong. Please try again.'], 500); }
