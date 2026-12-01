<?php
// IQP FARMS — Admin Logout
require_once dirname(__DIR__) . '/config/helpers.php';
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
