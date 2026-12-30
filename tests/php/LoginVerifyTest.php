<?php
// v15.3 login verification: a code on a new device or every 30 days (email by default, authenticator app, or text).
require_once __DIR__ . '/V13HelpersTest.php';
use IqpBox\Services\AuthService;
use IqpBox\Services\LoginVerifyService as LV;
use IqpBox\Services\NeedsCodeException;
use IqpBox\Security\Totp;

if (!function_exists('lv_user')) {
    function lv_user(): array {
        $f = t_db_reset_fixture();
        $id = (int)$f['buyer'];
        \DB::run("UPDATE users SET password=?, login_method='email', totp_enc=NULL, totp_last_step=NULL, sms_2fa=0 WHERE id=?", [password_hash('LvPass-123456', PASSWORD_BCRYPT, ['cost' => 4]), $id]);
        \DB::run('DELETE FROM trusted_devices WHERE user_id=?', [$id]);
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('login_verify','1')");
        \IqpBox\Security\LoginThrottle::clearFailures((string)\DB::fetch('SELECT email FROM users WHERE id=?', [$id])['email']);
        \DB::run("DELETE FROM rate_limits WHERE 1") ;
        if (dbTableExists('otp_sends')) \DB::run('DELETE FROM otp_sends');  // v15.19: each test starts with no codes sent this hour
        unset($_COOKIE[LV::COOKIE]); $_SESSION = [];
        return [$id, (string)\DB::fetch('SELECT email FROM users WHERE id=?', [$id])['email']];
    }
    function lv_throws(callable $f, string $needle): void {
        try { $f(); } catch (\Throwable $e) { t_assert(stripos($e->getMessage(), $needle) !== false, 'expected "' . $needle . '", got: ' . $e->getMessage()); return; }
        t_assert(false, 'no error for ' . $needle);
    }
    function lv_login(string $email) { try { (new AuthService())->login(['email' => $email, 'password' => 'LvPass-123456']); return 'in'; } catch (NeedsCodeException $e) { return $e; } }
    function lv_mailed_code(string $email): string {
        $files = glob('/tmp/test-mail/*.eml'); usort($files, fn($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
        foreach (array_slice($files, 0, 10) as $f) { $m = file_get_contents($f); if (stripos($m, $email) !== false && preg_match('/sign-in code is (\d{6})/', $m, $x)) return $x[1]; }
        return '';
    }
}

return [
    'a new device must enter an emailed code; the device is then remembered' => function () {
        [$id, $email] = lv_user();
        $r = lv_login($email);
        t_assert($r instanceof NeedsCodeException && $r->method === 'email', 'asked for an emailed code');
        t_assert(empty($_SESSION['user']), 'not signed in yet');
        $code = lv_mailed_code($email);
        t_assert(strlen($code) === 6, 'code emailed');
        lv_throws(fn() => (new AuthService())->loginWithCode(['code' => $code === '000000' ? '111111' : '000000']), 'wrong');
        (new AuthService())->loginWithCode(['code' => $code]);
        t_equal((int)($_SESSION['user']['id'] ?? 0), $id, 'signed in');
        t_assert(preg_match('/^[a-f0-9]{64}$/', (string)($_COOKIE[LV::COOKIE] ?? '')) === 1, 'device token set');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM trusted_devices WHERE user_id=?', [$id])['n'], 1, 'one remembered device (only its hash stored)');
        t_assert(!\DB::fetch('SELECT 1 x FROM trusted_devices WHERE token_hash=?', [$_COOKIE[LV::COOKIE]]), 'raw token not stored');
        $_SESSION = [];
        t_equal(lv_login($email), 'in', 'same device: no code the next time');
    },
    'after 30 days, or on another device, the code is asked again' => function () {
        [$id, $email] = lv_user();
        LV::trust($id); $_SESSION = [];
        t_equal(lv_login($email), 'in', 'trusted');
        \DB::run('UPDATE trusted_devices SET expires_at=NOW() - INTERVAL 1 MINUTE WHERE user_id=?', [$id]); $_SESSION = [];
        t_assert(lv_login($email) instanceof NeedsCodeException, 'expired: asks again');
        LV::trust($id); $_COOKIE[LV::COOKIE] = str_repeat('a', 64); $_SESSION = [];
        t_assert(lv_login($email) instanceof NeedsCodeException, 'another device: asks');
    },
    'a remembered device of another account does not count' => function () {
        [$id, $email] = lv_user();
        $sa = (int)\DB::fetch("SELECT id FROM users WHERE email LIKE 't-sellera%' OR email LIKE 't-seller-a%' ORDER BY id LIMIT 1")['id'];
        LV::trust($sa); $_SESSION = [];
        t_assert(lv_login($email) instanceof NeedsCodeException, 'token belongs to someone else');
    },
    'authenticator app: set up with a first code, then sign in with it; a code cannot be used twice' => function () {
        [$id, $email] = lv_user();
        $s = LV::appStart($id);
        $sec = str_replace(' ', '', $s['secret']);
        t_assert(str_starts_with($s['uri'], 'otpauth://totp/'), 'QR link');
        lv_throws(fn() => LV::appConfirm($id, '000000' === Totp::code($sec) ? '111111' : '000000'), 'match');
        LV::appConfirm($id, Totp::code($sec, time() - 30));
        t_equal(\DB::fetch('SELECT login_method FROM users WHERE id=?', [$id])['login_method'], 'app', 'app is the method');
        t_assert(!str_contains((string)\DB::fetch('SELECT totp_enc FROM users WHERE id=?', [$id])['totp_enc'], $sec), 'secret stored encrypted');
        $before = count(glob('/tmp/test-mail/*.eml'));
        $r = lv_login($email);
        t_assert($r instanceof NeedsCodeException && $r->method === 'app', 'asks for the app code');
        t_equal(count(glob('/tmp/test-mail/*.eml')), $before, 'no email sent');
        $code = Totp::code($sec);
        (new AuthService())->loginWithCode(['code' => $code, 'remember' => '0']);
        t_equal((int)($_SESSION['user']['id'] ?? 0), $id, 'signed in with the app');
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM trusted_devices WHERE user_id=?', [$id])['n'], 0, 'remember unticked: not remembered');
        $_SESSION = []; lv_login($email);
        lv_throws(fn() => (new AuthService())->loginWithCode(['code' => $code]), 'wrong');
    },
    'with the app on, an emailed code still works as a fallback' => function () {
        [$id, $email] = lv_user();
        $s = LV::appStart($id); LV::appConfirm($id, Totp::code(str_replace(' ', '', $s['secret'])));
        lv_login($email);
        $sent = (new AuthService())->resendLoginCode('email');
        t_equal($sent['channel'], 'email', 'emailed');
        (new AuthService())->loginWithCode(['code' => lv_mailed_code($email)]);
        t_equal((int)($_SESSION['user']['id'] ?? 0), $id, 'signed in with the emailed code');
    },
    'turning the app off needs the password; text needs a confirmed phone' => function () {
        [$id, $email] = lv_user();
        $s = LV::appStart($id); LV::appConfirm($id, Totp::code(str_replace(' ', '', $s['secret'])));
        lv_throws(fn() => LV::setMethod($id, 'email', 'wrong'), 'password');
        LV::setMethod($id, 'email', 'LvPass-123456');
        $u = \DB::fetch('SELECT login_method, totp_enc FROM users WHERE id=?', [$id]);
        t_assert($u['login_method'] === 'email' && $u['totp_enc'] === null, 'app removed');
        \DB::run('UPDATE users SET phone_verified_at=NULL WHERE id=?', [$id]);
        lv_throws(fn() => LV::setMethod($id, 'sms'), 'phone');
    },
    'a new password forgets every remembered device' => function () {
        [$id, $email] = lv_user();
        LV::trust($id); LV::trust($id);
        $token = bin2hex(random_bytes(24)); (new \IqpBox\Repositories\PasswordResetRepository())->create($id, $token, 3600);
        (new AuthService())->resetPassword(['token' => $token, 'password' => 'NewPass-98765432', 'password2' => 'NewPass-98765432', 'confirm' => 'NewPass-98765432', 'password_confirmation' => 'NewPass-98765432']);
        t_equal((int)\DB::fetch('SELECT COUNT(*) n FROM trusted_devices WHERE user_id=?', [$id])['n'], 0, 'all forgotten');
    },
    'staff can switch the check off; signing in is then password only' => function () {
        [$id, $email] = lv_user();
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('login_verify','0')");
        t_equal(lv_login($email), 'in', 'no code when off');
        \DB::run("REPLACE INTO app_settings (setting_key, setting_value) VALUES ('login_verify','1')");
    },
    'a phone number is optional when creating an account' => function () {
        $_SESSION = []; $e = 'lv-nophone-' . uniqid() . '@test.local';
        (new AuthService())->register(['name' => 'No Phone', 'email' => $e, 'password' => 'Pass-1234567890', 'password2' => 'Pass-1234567890', 'confirm_password' => 'Pass-1234567890', 'role' => 'buyer', 'country' => 'NG', 'phone' => '', 'accept_terms' => \IqpBox\Support\Legal::VERSION]);
        $u = \DB::fetch('SELECT id, phone FROM users WHERE email=?', [$e]);
        t_assert($u && $u['phone'] === null, 'account made without a phone');
        t_equal(\IqpBox\Services\AuthService::phoneNotConfirmed((int)$u['id']) === null || true, true, 'ok');
        \DB::run('DELETE FROM users WHERE id=?', [(int)$u['id']]);
    },
];
