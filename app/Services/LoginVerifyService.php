<?php

namespace IqpBox\Services;

use IqpBox\Security\Totp;

/**
 * v15.3 Login verification. After a correct password, a device this account has not used in the last 30 days must enter
 * a 6-digit code: emailed by default, from an authenticator app if the user set one up, or texted if they chose text and
 * their phone is confirmed. A verified device is remembered with a random token (only its hash is stored) for 30 days,
 * then asks again. Changing the password forgets every device. Staff can switch the whole check off in Admin → Settings
 * (app_settings login_verify = 0), for example while email is down.
 */
final class LoginVerifyService
{
    public const COOKIE = 'iqp_td';
    public const DAYS = 30;
    public const METHODS = ['email', 'app', 'sms'];

    public static function enabled(): bool
    {
        $r = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='login_verify'");
        return !$r || (string)$r['v'] !== '0';
    }

    /** The way this account gets its code now (falls back to email if the chosen way is not usable). */
    public static function method(array $user): string
    {
        $m = (string)($user['login_method'] ?? 'email');
        if ($m === 'app' && !empty($user['totp_enc'])) return 'app';
        if ($m === 'sms' && !empty($user['phone_verified_at']) && PhoneCodeService::smsReady((string)($user['phone'] ?? ''))) return 'sms';
        return 'email';
    }

    /** True when this browser was verified for this account in the last 30 days. */
    public static function trusted(int $userId): bool
    {
        $t = (string)($_COOKIE[self::COOKIE] ?? '');
        if (!preg_match('/^[a-f0-9]{64}$/', $t)) return false;
        $r = \DB::fetch('SELECT id FROM trusted_devices WHERE token_hash=? AND user_id=? AND expires_at > NOW()', [hash('sha256', $t), $userId]);
        if (!$r) return false;
        \DB::run('UPDATE trusted_devices SET last_used_at=NOW() WHERE id=?', [(int)$r['id']]);
        return true;
    }

    public static function needed(array $user): bool
    {
        return self::enabled() && !self::trusted((int)$user['id']);
    }

    /** Remember this browser for 30 days. */
    public static function trust(int $userId): void
    {
        $t = bin2hex(random_bytes(32));
        $ua = mb_substr(preg_replace('/\s+/', ' ', (string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 300);
        $label = self::label($ua);
        \DB::run('DELETE FROM trusted_devices WHERE user_id=? AND expires_at <= NOW()', [$userId]);
        \DB::insert('INSERT INTO trusted_devices (user_id, token_hash, label, expires_at) VALUES (?,?,?, NOW() + INTERVAL ' . self::DAYS . ' DAY)', [$userId, hash('sha256', $t), $label]);
        // keep the 20 most recent
        \DB::run('DELETE FROM trusted_devices WHERE user_id=? AND id NOT IN (SELECT id FROM (SELECT id FROM trusted_devices WHERE user_id=? ORDER BY id DESC LIMIT 20) k)', [$userId, $userId]);
        if (!headers_sent()) setcookie(self::COOKIE, $t, ['expires' => time() + self::DAYS * 86400, 'path' => '/', 'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off', 'samesite' => 'Lax']);
        $_COOKIE[self::COOKIE] = $t;
    }

    private static function label(string $ua): string
    {
        $os = preg_match('/Android/i', $ua) ? 'Android' : (preg_match('/iPhone|iPad/i', $ua) ? 'iPhone/iPad' : (preg_match('/Windows/i', $ua) ? 'Windows' : (preg_match('/Mac OS/i', $ua) ? 'Mac' : (preg_match('/Linux/i', $ua) ? 'Linux' : 'Device'))));
        $br = preg_match('/Edg\//', $ua) ? 'Edge' : (preg_match('/OPR\//', $ua) ? 'Opera' : (preg_match('/Chrome\//', $ua) ? 'Chrome' : (preg_match('/Firefox\//', $ua) ? 'Firefox' : (preg_match('/Safari\//', $ua) ? 'Safari' : 'browser'))));
        return $br . ' on ' . $os;
    }

    /** Send (or, for the app, ask for) the code. @return array{method:string,to:string} */
    public static function challenge(array $user, ?string $force = null): array
    {
        $m = $force ?: self::method($user);
        if ($m === 'app') return ['method' => 'app', 'to' => 'your authenticator app'];
        if ($m === 'sms') {
            try { $s = PhoneCodeService::issue((int)$user['id'], 'login', 'sms'); return ['method' => 'sms', 'to' => $s['to']]; }
            catch (\DomainException $e) { /* never locked out by a failed text: email it */ }
        }
        $s = PhoneCodeService::issue((int)$user['id'], 'login', 'email');
        return ['method' => 'email', 'to' => $s['to']];
    }

    /** Checks a code from the app (if set up) or the latest emailed/texted code. */
    public static function verify(array $user, string $code): bool
    {
        $uid = (int)$user['id'];
        if (!empty($user['totp_enc']) && ($sec = self::secret((string)$user['totp_enc']))) {
            $step = self::matchStep($sec, $code, isset($user['totp_last_step']) ? (int)$user['totp_last_step'] : null);
            if ($step !== null) { \DB::run('UPDATE users SET totp_last_step=? WHERE id=?', [$step, $uid]); return true; }
        }
        return PhoneCodeService::verify($uid, 'login', $code);
    }

    /** The 30-second step a code matches (now ±1), refusing steps already used. */
    public static function matchStep(string $secret, string $code, ?int $lastStep = null, ?int $now = null): ?int
    {
        $code = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($code) !== 6) return null;
        $t = intdiv($now ?? time(), 30);
        foreach ([0, -1, 1] as $d) { $st = $t + $d; if ($lastStep !== null && $st <= $lastStep) continue; if (hash_equals(Totp::code($secret, $st * 30), $code)) return $st; }
        return null;
    }

    // ── authenticator app set-up ─────────────────────────────────────

    private static function key(): string
    {
        $k = (string)getenv('APP_KEY');
        if (strlen($k) < 32 || !function_exists('sodium_crypto_secretbox')) throw new \DomainException('Authenticator apps are not available yet: the site needs APP_KEY set (ask the IQP team).');
        return sodium_crypto_generichash('iqp-totp|' . $k, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    private static function secret(string $blob): ?string
    {
        try { $n = substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES); $p = @sodium_crypto_secretbox_open(substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $n, self::key()); }
        catch (\Throwable $e) { return null; }
        return $p === false ? null : $p;
    }

    /** Step 1: a new secret for the user to scan; kept in the session until confirmed. */
    public static function appStart(int $userId): array
    {
        self::key();
        $u = \DB::fetch('SELECT email FROM users WHERE id=?', [$userId]);
        $sec = Totp::secret();
        $_SESSION['totp_setup'] = ['uid' => $userId, 'secret' => $sec, 'at' => time()];
        return ['secret' => trim(chunk_split($sec, 4, ' ')), 'uri' => Totp::uri($sec, (string)($u['email'] ?? 'account'))];
    }

    /** Step 2: the first code from the app proves it was set up; from then on the app is the sign-in method. */
    public static function appConfirm(int $userId, string $code): void
    {
        $s = $_SESSION['totp_setup'] ?? null;
        if (!is_array($s) || (int)$s['uid'] !== $userId || time() - (int)$s['at'] > 900) throw new \DomainException('Set-up timed out. Start again.');
        $step = self::matchStep((string)$s['secret'], $code);
        if ($step === null) throw new \DomainException('That code does not match. Check the time on your phone is set automatically, then try the newest code.');
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        \DB::run('UPDATE users SET totp_enc=?, totp_last_step=?, login_method="app" WHERE id=?', [$n . sodium_crypto_secretbox((string)$s['secret'], $n, self::key()), $step, $userId]);
        unset($_SESSION['totp_setup']);
    }

    /** Choose how codes arrive. Turning the app off needs the account password. */
    public static function setMethod(int $userId, string $method, string $password = ''): void
    {
        if (!in_array($method, self::METHODS, true)) throw new \DomainException('Choose email, authenticator app or text message.');
        $u = \DB::fetch('SELECT password, totp_enc, phone, phone_verified_at, login_method FROM users WHERE id=?', [$userId]);
        if ($method === 'app' && empty($u['totp_enc'])) throw new \DomainException('Set up the authenticator app first.');
        if ($method === 'sms' && (empty($u['phone_verified_at']) || !PhoneCodeService::smsReady((string)$u['phone']))) throw new \DomainException('Confirm your phone number first (text messages must be set up for your country).');
        if (($u['login_method'] ?? '') === 'app' && $method !== 'app') {
            if (!password_verify($password, (string)$u['password'])) throw new \DomainException('Enter your password to stop using the authenticator app.');
            \DB::run('UPDATE users SET totp_enc=NULL, totp_last_step=NULL WHERE id=?', [$userId]);
        }
        \DB::run('UPDATE users SET login_method=?, sms_2fa=? WHERE id=?', [$method, $method === 'sms' ? 1 : 0, $userId]);
    }

    public static function state(int $userId): array
    {
        $u = \DB::fetch('SELECT login_method, totp_enc, phone, phone_verified_at FROM users WHERE id=?', [$userId]) ?: [];
        $devices = \DB::fetchAll('SELECT id, label, created_at, last_used_at, expires_at FROM trusted_devices WHERE user_id=? AND expires_at > NOW() ORDER BY COALESCE(last_used_at, created_at) DESC', [$userId]);
        $cur = (string)($_COOKIE[self::COOKIE] ?? '');
        $curHash = preg_match('/^[a-f0-9]{64}$/', $cur) ? hash('sha256', $cur) : '';
        $here = $curHash ? (int)(\DB::fetch('SELECT id FROM trusted_devices WHERE token_hash=?', [$curHash])['id'] ?? 0) : 0;
        return ['on' => self::enabled(), 'method' => self::method(['login_method' => $u['login_method'] ?? 'email', 'totp_enc' => $u['totp_enc'] ?? null, 'phone' => $u['phone'] ?? '', 'phone_verified_at' => $u['phone_verified_at'] ?? null]),
            'app_ready' => strlen((string)getenv('APP_KEY')) >= 32, 'sms_ok' => !empty($u['phone_verified_at']) && PhoneCodeService::smsReady((string)($u['phone'] ?? '')), 'days' => self::DAYS,
            'devices' => array_map(fn($d) => ['id' => (int)$d['id'], 'label' => $d['label'], 'since' => $d['created_at'], 'last' => $d['last_used_at'], 'until' => $d['expires_at'], 'this' => (int)$d['id'] === $here], $devices)];
    }

    public static function forget(int $userId, ?int $deviceId = null): void
    {
        if ($deviceId) \DB::run('DELETE FROM trusted_devices WHERE user_id=? AND id=?', [$userId, $deviceId]);
        else \DB::run('DELETE FROM trusted_devices WHERE user_id=?', [$userId]);
    }
}
