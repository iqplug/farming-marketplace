<?php

namespace IqpBox\Security;

/**
 * Two-step sign-in for admin and superadmin accounts: an authenticator-app code, 10 single-use backup codes, or a
 * 6-digit code sent by email (valid 10 minutes). Secrets are encrypted with a key derived from APP_KEY in .env.
 * Without APP_KEY the feature is unavailable and the admin dashboard shows a warning instead of locking admins out.
 */
final class TwoFactor
{
    public static function available(): bool
    {
        return strlen((string)getenv('APP_KEY')) >= 32 && function_exists('sodium_crypto_secretbox');
    }

    public static function required(): bool
    {
        if (!self::available()) {
            return false;
        }
        try {
            $r = \DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key='admin_2fa_required'");
            return ($r['setting_value'] ?? '1') !== '0';
        } catch (\Throwable $e) {
            return true;
        }
    }

    private static function key(): string
    {
        return sodium_crypto_generichash((string)getenv('APP_KEY'), '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }

    private static function enc(string $plain): string
    {
        $n = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        return $n . sodium_crypto_secretbox($plain, $n, self::key());
    }

    private static function dec(string $blob): ?string
    {
        $n = substr($blob, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $p = sodium_crypto_secretbox_open(substr($blob, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $n, self::key());
        return $p === false ? null : $p;
    }

    private static function row(int $uid): ?array
    {
        return \DB::fetch('SELECT * FROM user_2fa WHERE user_id=?', [$uid]);
    }

    public static function isEnrolled(int $uid): bool
    {
        $r = self::row($uid);
        return $r !== null && $r['confirmed_at'] !== null;
    }

    /** Starts (or restarts) enrolment and returns the new secret to show to the admin. */
    public static function beginEnrol(int $uid): string
    {
        if (self::isEnrolled($uid)) {
            throw new \RuntimeException('Two-step sign-in is already set up for this account.');
        }
        $secret = Totp::secret();
        \DB::run('INSERT INTO user_2fa (user_id,secret_enc) VALUES (?,?) ON DUPLICATE KEY UPDATE secret_enc=VALUES(secret_enc), confirmed_at=NULL, backup_codes_json=NULL', [$uid, self::enc($secret)]);
        return $secret;
    }

    public static function pendingSecret(int $uid): ?string
    {
        $r = self::row($uid);
        return ($r && $r['confirmed_at'] === null) ? self::dec($r['secret_enc']) : null;
    }

    /** Confirms enrolment with a first app code. Returns the 10 backup codes (shown once). */
    public static function confirmEnrol(int $uid, string $code): array
    {
        $secret = self::pendingSecret($uid);
        if ($secret === null || !Totp::verify($secret, $code)) {
            throw new \InvalidArgumentException('That code did not match. Check the time on your phone and try the newest code.');
        }
        $codes = [];
        for ($i = 0; $i < 10; $i++) { $codes[] = substr(bin2hex(random_bytes(4)), 0, 4) . '-' . substr(bin2hex(random_bytes(4)), 0, 4); }
        \DB::run('UPDATE user_2fa SET confirmed_at=NOW(), backup_codes_json=? WHERE user_id=?', [json_encode(array_map(fn($c) => hash('sha256', $c), $codes)), $uid]);
        return $codes;
    }

    public static function issueEmailCode(int $uid, ?int $now = null): string
    {
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        \DB::run('UPDATE user_2fa SET email_code_hash=?, email_code_expires=? WHERE user_id=?', [hash('sha256', $code), ($now ?? time()) + 600, $uid]);
        return $code;
    }

    /** Checks an app code, a backup code (used up) or an emailed code (used up). */
    public static function verify(int $uid, string $code, ?int $now = null): bool
    {
        $r = self::row($uid);
        if (!$r || $r['confirmed_at'] === null) {
            return false;
        }
        $code = strtolower(trim($code));
        $now ??= time();
        $secret = self::dec($r['secret_enc']);
        if ($secret !== null && Totp::verify($secret, $code, $now)) {
            return true;
        }
        if ($r['email_code_hash'] && (int)$r['email_code_expires'] >= $now && hash_equals($r['email_code_hash'], hash('sha256', $code))) {
            \DB::run('UPDATE user_2fa SET email_code_hash=NULL, email_code_expires=NULL WHERE user_id=?', [$uid]);
            return true;
        }
        $list = json_decode((string)$r['backup_codes_json'], true) ?: [];
        $h = hash('sha256', $code);
        $i = array_search($h, $list, true);
        if ($i !== false) {
            unset($list[$i]);
            \DB::run('UPDATE user_2fa SET backup_codes_json=? WHERE user_id=?', [json_encode(array_values($list)), $uid]);
            return true;
        }
        return false;
    }

    /** Records that THIS account passed two-step sign-in in this session (bound to the user id). */
    public static function markPassed(int $uid): void
    {
        $_SESSION['2fa_ok'] = $uid;
    }

    public static function reset(int $uid): void
    {
        \DB::run('DELETE FROM user_2fa WHERE user_id=?', [$uid]);
    }
}
