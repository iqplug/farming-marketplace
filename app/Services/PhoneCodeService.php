<?php

namespace IqpBox\Services;

use IqpBox\Security\ClientIp;
use IqpBox\Security\OtpGuard;
use IqpBox\Security\RateLimiter;
use IqpBox\Support\Phone;

/**
 * Six-digit one-time codes, sent by text (or by email as a fallback for sign-in), for two purposes:
 *   verify  confirm the phone number on an account
 *   login   the second step of signing in, for accounts that have it switched on
 * Only an HMAC of each code is stored. A code lasts 10 minutes and allows 5 tries; a new code replaces the old one.
 * Sending is limited per account (3 in 15 minutes), per phone (5 an hour) and per visitor (10 an hour), and by OtpGuard: 3 an hour per phone
 * number or email whatever IP asks, with a site-wide cap that pauses sending and alerts the owner (v15.19).
 */
final class PhoneCodeService
{
    public const TTL = 600;
    public const MAX_TRIES = 5;

    /**
     * True when the site can send texts. With a number: when its provider (SMS_PROVIDER_<country code> or SMS_PROVIDER)
     * has its settings, or another provider can take the retry (unless SMS_FALLBACK=0). Without one: any provider is set up.
     */
    public static function smsReady(?string $phone = null): bool
    {
        $ready = smsProvidersReady();
        if (!$ready) return false;
        if ($phone === null || $phone === '') return true;
        if (smsProviderConfigured(smsProviderFor($phone))) return true;
        return (string)getenv('SMS_FALLBACK') !== '0';
    }

    /**
     * Send a new code. $channel is 'sms' or 'email' (email only for sign-in codes).
     * @return array{channel:string, to:string} where the code went, masked
     */
    public static function issue(int $userId, string $purpose, string $channel = 'sms'): array
    {
        $u = \DB::fetch('SELECT id, name, email, phone, role FROM users WHERE id=?', [$userId]);
        if (!$u) throw new \DomainException('Account not found.');
        $phone = (string)($u['phone'] ?? '');
        if ($channel === 'sms') {
            if (!str_starts_with($phone, '+')) throw new \DomainException('Add your phone number with its country first.');
            if (!self::smsReady($phone)) throw new \DomainException('Text messages are not set up for this country yet.');
        } elseif ($channel !== 'email' || $purpose !== 'login') {
            throw new \DomainException('Codes can only be emailed for signing in.');
        }
        if (!RateLimiter::hit('code_user:' . $purpose, (string)$userId, 3, 900)
            || ($channel === 'sms' && !RateLimiter::hit('code_phone', $phone, 5, 3600))
            || !RateLimiter::hit('code_ip', ClientIp::get(), 10, 3600)) {
            throw new \DomainException('Too many codes requested. Wait 15 minutes and try again.');
        }
        // v15.19: 3 an hour per phone number or email from any IP, and the site-wide cap (staff sign-in codes still go out when paused)
        $staff = $purpose === 'login' && in_array((string)($u['role'] ?? ''), ['admin', 'superadmin'], true);
        $slot = OtpGuard::reserve($purpose, $channel, $channel === 'sms' ? $phone : (string)$u['email'], $staff);
        $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        \DB::run('DELETE FROM phone_codes WHERE user_id=? AND purpose=?', [$userId, $purpose]);
        \DB::insert('INSERT INTO phone_codes (user_id, phone, purpose, channel, code_hash, expires_at) VALUES (?,?,?,?,?, NOW() + INTERVAL ? SECOND)',
            [$userId, $phone, $purpose, $channel, self::hash($userId, $purpose, $code), self::TTL]);
        $what = $purpose === 'login' ? 'sign-in' : 'verification';
        if ($channel === 'sms') {
            if (!sendSms($phone, "IQP Farms $what code: $code. It expires in 10 minutes. Never share this code.")) {
                \DB::run('DELETE FROM phone_codes WHERE user_id=? AND purpose=?', [$userId, $purpose]);
                OtpGuard::release($slot);
                throw new \DomainException('The text could not be sent. Check the number, or try again in a minute.');
            }
            return ['channel' => 'sms', 'to' => Phone::mask($phone)];
        }
        $ok = sendEmail((string)$u['email'], "Your IQP Farms $what code: $code",
            "Hello {$u['name']},\n\nYour IQP Farms $what code is $code. It expires in 10 minutes.\n\n"
            . "If you did not try to sign in, change your password now.\n\n— IQP Farms Limited");
        if (!$ok) {
            \DB::run('DELETE FROM phone_codes WHERE user_id=? AND purpose=?', [$userId, $purpose]);
            OtpGuard::release($slot);
            throw new \DomainException('The email could not be sent. Try the text message instead.');
        }
        return ['channel' => 'email', 'to' => self::maskEmail((string)$u['email'])];
    }

    /** True if $code is the current code for this account and purpose. A correct code is used up; a wrong one counts as a try. */
    public static function verify(int $userId, string $purpose, string $code): bool
    {
        $code = preg_replace('/\D+/', '', $code) ?? '';
        $row = \DB::fetch('SELECT id, code_hash, attempts FROM phone_codes WHERE user_id=? AND purpose=? AND expires_at >= NOW() ORDER BY id DESC LIMIT 1',
            [$userId, $purpose]);
        if (!$row || (int)$row['attempts'] >= self::MAX_TRIES) return false;
        if (strlen($code) !== 6 || !hash_equals((string)$row['code_hash'], self::hash($userId, $purpose, $code))) {
            \DB::run('UPDATE phone_codes SET attempts = attempts + 1 WHERE id=?', [(int)$row['id']]);
            return false;
        }
        \DB::run('DELETE FROM phone_codes WHERE id=?', [(int)$row['id']]);
        return true;
    }

    private static function hash(int $userId, string $purpose, string $code): string
    {
        $key = (string)(getenv('APP_KEY') ?: (defined('DB_PASS') ? 'iqp-codes|' . DB_PASS : 'iqp-codes'));
        return hash_hmac('sha256', $userId . '|' . $purpose . '|' . $code, $key);
    }

    private static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        return mb_substr($name, 0, 1) . str_repeat('•', max(2, mb_strlen($name) - 1)) . '@' . $domain;
    }
}
