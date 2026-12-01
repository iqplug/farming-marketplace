<?php
// Local installs only: empties rate_limits so repeated test runs start clean.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/php/TestCase.php';
\DB::run('DELETE FROM rate_limits');
echo "rate_limits cleared\n";
