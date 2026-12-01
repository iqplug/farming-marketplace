<?php
// Local tests only: prints the current authenticator code for an enrolled account.   php tests/totp_code.php email
if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }
require __DIR__ . '/php/TestCase.php';
$u = \DB::fetch('SELECT id FROM users WHERE email=?', [$argv[1] ?? '']);
$r = $u ? \DB::fetch('SELECT secret_enc FROM user_2fa WHERE user_id=?', [$u['id']]) : null;
if (!$r) { exit(1); }
$key = sodium_crypto_generichash((string)getenv('APP_KEY'), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
$n = substr($r['secret_enc'], 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
echo \IqpBox\Security\Totp::code(sodium_crypto_secretbox_open(substr($r['secret_enc'], SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $n, $key)), "\n";
