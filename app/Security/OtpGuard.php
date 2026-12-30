<?php

namespace IqpBox\Security;

/**
 * v15.19: one gate for every one-time code the site sends: sign-in codes (text or email), phone verification codes and
 * password-reset emails.
 *  - Per destination: at most PER_DESTINATION codes to the same phone number or email in any rolling hour, whatever IP
 *    or purpose asks (an attacker rotating IPs gets nowhere, and nobody's phone can be flooded).
 *  - Site-wide: if more than OTP_HOURLY_CAP codes (default 300) are sent in an hour, sending pauses for everyone and the
 *    owner is alerted by email and text, once. It stays paused until an admin presses Resume (Admin → Settings), so a
 *    flood that keeps going cannot restart it by itself. Staff can still get their own sign-in codes while paused, so
 *    the owner is never locked out; the per-destination limit still applies to them.
 * Check and record happen under one database lock, so parallel requests cannot squeeze past a limit.
 * Only a keyed hash of each phone number or email is stored; rows older than two days are deleted.
 */
final class OtpGuard
{
    public const PER_DESTINATION = 3;
    public const WINDOW = 3600;
    public const DEFAULT_HOURLY_CAP = 300;
    public const KINDS = ['login', 'verify', 'reset'];

    /** @var callable|null test hook: fn(string $subject, string $text) */
    public static $alert = null;

    public static function hourlyCap(): int
    {
        $v = (int)getenv('OTP_HOURLY_CAP');
        return $v > 0 ? $v : self::DEFAULT_HOURLY_CAP;
    }

    /**
     * Allows one code to $to and records it, or throws \DomainException with a message safe to show.
     * $staff: the code is a staff member's own sign-in code (allowed while sending is paused).
     * @return int the send's id, for release() if the code then could not be sent
     */
    public static function reserve(string $kind, string $channel, string $to, bool $staff = false): int
    {
        $kind = in_array($kind, self::KINDS, true) ? $kind : 'verify';
        if (function_exists('dbTableExists') && !dbTableExists('otp_sends')) { error_log('OtpGuard: run migration 052_otp_sends.sql'); return 0; }   // until the update's migration runs
        $dest = self::destHash($channel, $to);
        $lock = \DB::fetch("SELECT GET_LOCK('iqp_otp_guard', 5) AS ok");
        if (!$lock || (int)$lock['ok'] !== 1) throw new \DomainException('The code service is busy. Try again in a minute.');
        try {
            $paused = self::paused();
            if ($paused && !$staff) throw new \DomainException('Sending codes is paused for security. Please try again later.');
            $mine = (int)(\DB::fetch('SELECT COUNT(*) n FROM otp_sends WHERE dest_hash=? AND created_at > NOW() - INTERVAL ? SECOND', [$dest, self::WINDOW])['n'] ?? 0);
            if ($mine >= self::PER_DESTINATION) {
                throw new \DomainException('Too many codes for this ' . ($channel === 'sms' ? 'phone number' : 'email') . '. Wait an hour and try again.');
            }
            if (!$staff) {
                $all = (int)(\DB::fetch('SELECT COUNT(*) n FROM otp_sends WHERE staff=0 AND created_at > NOW() - INTERVAL ? SECOND', [self::WINDOW])['n'] ?? 0);
                if ($all >= self::hourlyCap()) {
                    if (!$paused) self::pause($all);
                    throw new \DomainException('Sending codes is paused for security. Please try again later.');
                }
            }
            $id = (int)\DB::insert('INSERT INTO otp_sends (dest_hash, kind, channel, staff) VALUES (?,?,?,?)', [$dest, $kind, $channel === 'sms' ? 'sms' : 'email', $staff ? 1 : 0]);
            if (mt_rand(1, 50) === 1) \DB::run('DELETE FROM otp_sends WHERE created_at < NOW() - INTERVAL 2 DAY');
            return $id;
        } finally {
            \DB::fetch("SELECT RELEASE_LOCK('iqp_otp_guard') AS ok");
        }
    }

    /** The code could not be sent (the text or email failed): give the slot back. */
    public static function release(int $id): void
    {
        if ($id > 0) \DB::run('DELETE FROM otp_sends WHERE id=?', [$id]);
    }

    /** null while sending is allowed; else ['since' => time, 'count' => sends in the hour when it paused]. */
    public static function paused(): ?array
    {
        $r = \DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key='otp_breaker'");
        if (!$r || !$r['setting_value']) return null;
        $v = json_decode((string)$r['setting_value'], true);
        return is_array($v) ? $v : null;
    }

    /** An admin starts sending again (the audit trail records who). */
    public static function resume(): void
    {
        $was = self::paused();
        \DB::run("DELETE FROM app_settings WHERE setting_key='otp_breaker'");
        if (function_exists('audit')) audit('otp.resume', 'security', null, $was, null);
    }

    /** Codes sent in the last hour (not counting staff sign-in codes), for the admin page and the health watch. */
    public static function lastHour(): int
    {
        try { return (int)(\DB::fetch('SELECT COUNT(*) n FROM otp_sends WHERE staff=0 AND created_at > NOW() - INTERVAL ? SECOND', [self::WINDOW])['n'] ?? 0); }
        catch (\Throwable $e) { return 0; }
    }

    private static function pause(int $count): void
    {
        $since = date('Y-m-d H:i:s');
        \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('otp_breaker', ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)",
            [json_encode(['since' => $since, 'count' => $count, 'cap' => self::hourlyCap()])]);
        $subject = 'IQP Farms: code sending paused';
        $text = "$count one-time codes were requested in the last hour, over the limit of " . self::hourlyCap()
            . ". Sending sign-in, verification and password-reset codes is paused for everyone except staff, so the flood costs nothing more. "
            . 'Check Admin → Logs for where it came from, then press Resume in Admin → Settings when it is safe.';
        try {
            if (is_callable(self::$alert)) (self::$alert)($subject, $text);
            else \IqpBox\Services\HealthService::sendAlert($subject, $text);
        } catch (\Throwable $e) { error_log('otp alert: ' . $e->getMessage()); }
        error_log('OTP breaker tripped: ' . $count . ' codes in the last hour');
    }

    private static function destHash(string $channel, string $to): string
    {
        $to = trim($to);
        $norm = $channel === 'sms' ? preg_replace('/[^\d+]/', '', $to) : strtolower($to);
        $key = (string)getenv('APP_KEY');
        return hash_hmac('sha256', ($channel === 'sms' ? 'tel:' : 'mail:') . $norm, $key !== '' ? $key : 'iqp-otp');
    }
}
