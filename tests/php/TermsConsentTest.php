<?php
// v14.7: a new account must accept the current Terms and Privacy Policy; the acceptance and its version are stored.
use IqpBox\Support\Legal;

$reg = function (array $extra) {
    \DB::run("DELETE FROM rate_limits WHERE bucket LIKE 'attempt_register%'");
    $email = 't-terms-' . mt_rand(100000, 999999) . '@test.local';
    $in = array_merge(['name' => 'Terms Test', 'email' => $email, 'password' => 'LocalTestPass123!', 'role' => 'buyer',
                      'country' => 'NG', 'phone' => '0803' . mt_rand(1000000, 9999999)], $extra);
    // A fresh PHP process: sign-up starts a login session, which needs a process that has printed nothing yet.
    $code = 'ob_start(); require "config/helpers.php"; $in = json_decode(base64_decode($argv[1]), true);'
          . ' try { (new \\IqpBox\\Services\\AuthService())->register($in); $e = null; } catch (\\Throwable $x) { $e = $x->getMessage(); }'
          . ' ob_end_clean(); echo json_encode(["err" => $e]);';
    $out = shell_exec('cd ' . escapeshellarg(dirname(__DIR__, 2)) . ' && php -r ' . escapeshellarg($code) . ' ' . escapeshellarg(base64_encode(json_encode($in))) . ' 2>&1');
    $j = json_decode((string)substr((string)$out, (int)strrpos((string)$out, '{"err"')), true);
    $err = is_array($j) ? $j['err'] : 'no result: ' . $out;
    $u = \DB::fetch('SELECT id, terms_version, terms_accepted_at FROM users WHERE email=?', [$email]);
    if ($u) \DB::run('DELETE FROM users WHERE id=?', [$u['id']]);
    $_SESSION = [];
    return [$err, $u];
};
return [
    'sign-up without accepting the terms is refused and no account is made' => function () use ($reg) {
        [$err, $u] = $reg([]);
        t_assert($err !== null && str_contains($err, 'Terms') && str_contains($err, 'Privacy Policy'), 'clear message: ' . $err);
        t_equal($u, null, 'no account');
    },
    'an old version of the terms is refused' => function () use ($reg) {
        [$err, $u] = $reg(['accept_terms' => '2020-01-01']);
        t_assert($err !== null && str_contains($err, 'changed'), 'asks to read the new version: ' . $err);
        t_equal($u, null, 'no account');
    },
    'accepting the current version creates the account and records it' => function () use ($reg) {
        [$err, $u] = $reg(['accept_terms' => Legal::VERSION]);
        t_equal($err, null, 'no error');
        t_equal($u['terms_version'] ?? null, Legal::VERSION, 'version stored');
        t_assert(!empty($u['terms_accepted_at']) && abs(strtotime($u['terms_accepted_at']) - time()) < 120, 'time stored');
    },
    'the sign-up screen sends the same version the server expects' => function () {
        $js = file_get_contents(dirname(__DIR__, 2) . '/src/app/31-legal.js');
        t_assert(preg_match('/const LEGAL_VERSION = "([0-9-]+)"/', $js, $m) === 1, 'LEGAL_VERSION in src/app/31-legal.js');
        t_equal($m[1], Legal::VERSION, 'browser and server agree');
    },
];
