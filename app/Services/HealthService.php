<?php

namespace IqpBox\Services;

/**
 * Health watch (v12), run by cron/health.php every 10 minutes. Each check is ok, warn or fail. The admin is alerted
 * (email, Telegram, and SMS to SUPPORT_PHONE when SMS is set up) once when a check starts failing and once when it
 * recovers, never on every run. State lives in health_checks so a repeat failure does not send a repeat message.
 */
final class HealthService
{
    /**
     * @param callable|null $fetch  fn(string $url): int  HTTP status of a GET (0 when unreachable). Tests pass their own.
     * @param callable|null $alert  fn(string $subject, string $text): void  Tests pass their own.
     * @return array<int, array{key:string,status:string,detail:string,alerted:?string}>
     */
    public static function run(?callable $fetch = null, ?callable $alert = null, ?string $appRoot = null): array
    {
        $fetch ??= [self::class, 'httpStatus'];
        $alert ??= [self::class, 'sendAlert'];
        $root = $appRoot ?? dirname(__DIR__, 2);
        $out = [];
        foreach (self::checks($fetch, $root) as [$key, $status, $detail]) {
            $out[] = ['key' => $key, 'status' => $status, 'detail' => $detail, 'alerted' => self::record($key, $status, $detail, $alert)];
        }
        return $out;
    }

    private static function checks(callable $fetch, string $root): array
    {
        $c = [];
        // Website answers
        $code = (int)$fetch(SITE_URL . '/');
        $c[] = ['site', $code >= 200 && $code < 400 ? 'ok' : 'fail', $code ? 'Home page answered HTTP ' . $code . '.' : 'Home page did not answer.'];

        // Payments: gateway refusing to start payments, forged or misconfigured webhooks, money taken but order not updated
        $init = self::n("SELECT COUNT(*) FROM payment_intents WHERE last_error LIKE 'init failed%' AND created_at >= NOW() - INTERVAL 1 HOUR");
        $badSig = self::n('SELECT COUNT(*) FROM payment_events WHERE signature_ok = 0 AND received_at >= NOW() - INTERVAL 1 HOUR');
        $stuck = self::n("SELECT COUNT(*) FROM payment_intents WHERE status = 'settling' AND created_at < NOW() - INTERVAL 30 MINUTE");
        $c[] = ['payments_start', $init >= 3 ? 'fail' : ($init ? 'warn' : 'ok'), $init . ' payment(s) could not start with the gateway in the last hour.'];
        $c[] = ['payments_webhooks', $badSig >= 5 ? 'fail' : ($badSig ? 'warn' : 'ok'), $badSig . ' payment notice(s) with a bad signature in the last hour.'];
        $c[] = ['payments_stuck', $stuck ? 'fail' : 'ok', $stuck . ' paid payment(s) waiting over 30 minutes to update their order.'];

        // Errors in the last hour (PHP log and the app's own error log)
        $errs = self::logErrorsLastHour($root . '/logs/php_error.log') + self::n("SELECT COUNT(*) FROM api_logs WHERE level IN ('error','critical') AND created_at >= NOW() - INTERVAL 1 HOUR");
        $c[] = ['errors', $errs >= 50 ? 'fail' : ($errs >= 10 ? 'warn' : 'ok'), $errs . ' server error(s) in the last hour.'];

        // v15.19: one-time codes paused by the site-wide cap (OtpGuard), or close to it
        try {
            $otp = \IqpBox\Security\OtpGuard::paused(); $n = \IqpBox\Security\OtpGuard::lastHour(); $cap = \IqpBox\Security\OtpGuard::hourlyCap();
            $c[] = ['codes', $otp ? 'fail' : ($n >= $cap * 0.8 ? 'warn' : 'ok'), $otp ? 'Code sending is paused since ' . $otp['since'] . ' (resume in Admin → Settings).' : $n . ' one-time code(s) in the last hour (limit ' . $cap . ').'];
        } catch (\Throwable $e) { /* the table arrives with migration 052 */ }

        // Backups
        $latest = 0;
        foreach (glob(dirname($root) . '/iqp-backups/*', GLOB_ONLYDIR) ?: [] as $d) $latest = max($latest, (int)@filemtime($d));
        $c[] = ['backup', $latest > time() - 26 * 3600 ? 'ok' : 'fail', $latest ? 'Latest backup ' . date('Y-m-d H:i', $latest) . '.' : 'No backup has been made.'];

        // Scheduled jobs that ran before but stopped
        foreach (['reconcile_payments' => 30, 'daily' => 26 * 60, 'world_cleanup' => 30] as $job => $mins) {
            $last = self::one("SELECT setting_value FROM app_settings WHERE setting_key = ?", ['cron_last_' . $job]);
            if ($last === null) continue;                           // never set up: the go-live checklist reports that
            $late = strtotime((string)$last) < time() - $mins * 60;
            $c[] = ['cron_' . $job, $late ? 'fail' : 'ok', 'Job "' . $job . '" last ran ' . $last . '.'];
        }
        return $c;
    }

    /** Save the result; alert on the change from not-failing to failing, and on recovery after an alert. */
    private static function record(string $key, string $status, string $detail, callable $alert): ?string
    {
        $prev = \DB::fetch('SELECT status, alerted_at FROM health_checks WHERE check_key = ?', [$key]);
        $sent = null;
        if ($status === 'fail' && (!$prev || $prev['status'] !== 'fail' || $prev['alerted_at'] === null)) {
            $alert('IQP Farms problem: ' . $key, $detail . ' (checked ' . date('Y-m-d H:i') . '). Admin → Go-live checklist shows how to fix it.');
            $sent = 'problem';
        } elseif ($status !== 'fail' && $prev && $prev['status'] === 'fail' && $prev['alerted_at'] !== null) {
            $alert('IQP Farms fixed: ' . $key, $detail . ' (checked ' . date('Y-m-d H:i') . ').');
            $sent = 'fixed';
        }
        \DB::run('INSERT INTO health_checks (check_key, status, detail, last_ok_at, last_fail_at, alerted_at) VALUES (?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE status = VALUES(status), detail = VALUES(detail),
                    last_ok_at = COALESCE(VALUES(last_ok_at), last_ok_at), last_fail_at = COALESCE(VALUES(last_fail_at), last_fail_at),
                    alerted_at = ' . ($sent === 'problem' ? 'NOW()' : ($sent === 'fixed' ? 'NULL' : 'alerted_at')), [
            $key, $status, mb_substr($detail, 0, 255),
            $status === 'ok' ? date('Y-m-d H:i:s') : null, $status === 'fail' ? date('Y-m-d H:i:s') : null,
            $sent === 'problem' ? date('Y-m-d H:i:s') : null,
        ]);
        return $sent;
    }

    /** Lines in the PHP error log stamped within the last hour that are errors (not notices). Reads only the file's tail. */
    public static function logErrorsLastHour(string $file): int
    {
        if (!is_file($file) || !is_readable($file)) return 0;
        $size = filesize($file); $fh = fopen($file, 'rb'); if (!$fh) return 0;
        fseek($fh, max(0, $size - 2_000_000)); $data = stream_get_contents($fh) ?: ''; fclose($fh);
        $since = time() - 3600; $n = 0;
        foreach (explode("\n", $data) as $line) {
            if (!preg_match('/^\[(\d{2}-[A-Za-z]{3}-\d{4} \d{2}:\d{2}:\d{2})(?: ([A-Za-z_\/+-]+))?\]\s*(.*)$/', $line, $m)) continue;
            $t = strtotime($m[1] . (isset($m[2]) && $m[2] !== '' ? ' ' . $m[2] : '')); if ($t === false || $t < $since) continue;
            if (!preg_match('/PHP (Notice|Deprecated|Warning)/', $m[3])) $n++;
        }
        return $n;
    }

    public static function httpStatus(string $url): int
    {
        if (!function_exists('curl_init')) return 0;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_NOBODY => false, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_USERAGENT => 'IQP-health/1']);
        curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code;
    }

    public static function sendAlert(string $subject, string $text): void
    {
        notifyAdmin($subject, '<p>' . h($text) . '</p>', true);
        $phone = getenv('SUPPORT_PHONE');
        if ($phone && PhoneCodeService::smsReady()) {
            try { sendSms($phone, $subject . ': ' . $text); } catch (\Throwable $e) { error_log('health sms: ' . $e->getMessage()); }
        }
    }

    public static function all(): array
    {
        return \DB::fetchAll('SELECT check_key, status, detail, last_ok_at, last_fail_at, alerted_at, updated_at FROM health_checks ORDER BY check_key');
    }

    private static function n(string $sql, array $p = []): int { return (int)(self::one($sql, $p) ?? 0); }
    private static function one(string $sql, array $p = []): mixed
    {
        try { $r = \DB::fetch($sql, $p); return $r ? array_values($r)[0] : null; } catch (\Throwable $e) { return null; }
    }
}
