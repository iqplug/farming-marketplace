<?php
// v15.13 Continue with Google, Facebook, Apple or TikTok (app/Services/SocialLoginService.php).
// GET ?provider=google&start=1[&next=/cart]   leave for the provider (from the sign-in page)
// GET ?provider=google&start=1&connect=1      connect it to the signed-in account (from Account settings)
// GET/POST ?provider=google&code=…&state=…    the provider sends the person back here
// POST action=disconnect provider=google       (signed in, CSRF) remove a connection
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\SocialLoginService as Social;
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');   // the code in the address never travels on to another site
$p = strtolower((string)($_GET['provider'] ?? $_POST['provider'] ?? ''));
$back = function (string $msg) { redirect('/login?social_error=' . rawurlencode($msg)); };

if (($_POST['action'] ?? '') === 'disconnect') {
    header('Content-Type: application/json');
    verifyCsrf();
    if (!isLoggedIn()) { http_response_code(401); echo json_encode(['success' => false, 'message' => 'Sign in first.']); exit; }
    Social::disconnect((int)auth()['id'], $p);
    echo json_encode(['success' => true, 'connected' => Social::connected((int)auth()['id'])]); exit;
}
if (!isset(Social::LABELS[$p])) $back('Unknown sign-in provider.');

// Apple answers with a form POST from its own site, which carries no IQP cookie: turn it into a plain visit first.
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $q = array_intersect_key($_POST, array_flip(['code', 'state', 'error', 'user']));
    header('Location: /api/social.php?' . http_build_query(['provider' => $p] + $q), true, 303); exit;
}

try {
    if (!empty($_GET['start'])) {
        $link = !empty($_GET['connect']) && isLoggedIn() ? (int)auth()['id'] : null;
        header('Location: ' . Social::start($p, $link, (string)($_GET['next'] ?? '/dashboard')), true, 302); exit;
    }
    $r = Social::finish($p, $_GET);
    if ($r['linked']) { flash('success', Social::LABELS[$p] . ' is connected. You can now sign in with it.'); redirect('/dashboard'); }
    (new \IqpBox\Services\AuthService())->loginWithSocial((array)$r['user']);
    redirect($r['next']);
} catch (\DomainException $e) {
    $back($e->getMessage());
} catch (\Throwable $e) {
    error_log('social sign-in: ' . $e->getMessage());
    $back('Sign-in did not finish. Try again, or use your email and password.');
}
