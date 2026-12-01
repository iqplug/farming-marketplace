<?php
// Creates local test accounts for the Python tests. Local installs only.   php tests/setup_local.php
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/php/TestCase.php';
$ids = t_db_reset_fixture();
foreach (['superadmin' => 't-super', 'admin' => 't-admin', 'buyer' => 't-buyer', 'sellerA' => 't-sellera', 'sellerB' => 't-sellerb'] as $k => $e) {
    echo str_pad($k, 11) . " {$e}@test.local  (id {$ids[$k]})\n";
}
echo "Password: LocalTestPass123!\n";
