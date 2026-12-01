<?php
// Turns off two-step sign-in for one account (lost phone and backup codes). The person sets it up again at next sign-in.
//   php scripts/reset_2fa.php admin@example.com
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once dirname(__DIR__) . '/config/helpers.php';
$email = strtolower(trim($argv[1] ?? ''));
$u = $email ? \DB::fetch('SELECT id,role FROM users WHERE email=?', [$email]) : null;
if (!$u) { fwrite(STDERR, "No account with that email.\n"); exit(1); }
\IqpBox\Security\TwoFactor::reset((int)$u['id']);
audit('admin.2fa_reset_cli', 'user', (int)$u['id']);
echo "Two-step sign-in reset for $email. They will set it up again at their next admin sign-in.\n";
