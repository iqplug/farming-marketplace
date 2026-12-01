<?php
// IQP FARMS — Admin Logout
require_once dirname(__DIR__) . '/config/helpers.php';
// Sign-out is a POST with the security token, so another site cannot sign you out with a link.
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); header('Allow: POST'); exit('Use the Sign out button.'); }
if (!hash_equals(csrfToken(), (string)($_POST['csrf_token'] ?? ''))) { http_response_code(419); exit('Session expired. Go back and try again.'); }
if (isLoggedIn()) {
    logActivity('admin_logout', 'Admin signed out: ' . (auth()['name'] ?? 'unknown'));
}
session_unset();
session_destroy();
if (ini_get("session.use_cookies")) {
    $p = session_get_cookie_params();
    setcookie(session_name(), '', time()-42000, $p["path"], $p["domain"], $p["secure"], $p["httponly"]);
}
header('Location: /admin/login.php');
exit;
