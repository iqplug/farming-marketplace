<?php
require_once dirname(__DIR__) . '/config/helpers.php';
if (isLoggedIn() && in_array(auth()['role'] ?? '', ['admin', 'superadmin'], true)) {
    header('Location: /admin/'); exit;
}
header('Location: /index.html?tab=dashboard'); exit;
