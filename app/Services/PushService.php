<?php

namespace IqpBox\Services;

/**
 * v15.1 Web Push for the main site and the IQP Rider app, with PHP's own OpenSSL (no Composer packages, runs on cPanel).
 * - Encryption: RFC 8291 (aes128gcm, ECDH P-256 + HKDF). Sender identity: RFC 8292 VAPID (ES256 JWT).
 * - Keys: VAPID_PUBLIC_KEY / VAPID_PRIVATE_KEY_PEM in .env if set (scripts/vapid_keys.php prints a pair); otherwise a pair
 *   is made once and kept in app_settings. Changing keys means every phone must subscribe again.
 * - createNotification() queues a push for the user; the queue is sent right after the page has answered
 *   (flush() on shutdown) and again by the cron for anything that failed. Expired subscriptions (404/410) are removed.
 * Works in Chrome/Edge/Firefox on Android and computers, and in Safari for apps added to the iPhone home screen (iOS 16.4+).
 */
final class PushService
{
    private static array $pending = [];
    /** Tests only: replaces the HTTP call. fn(string $endpoint, string $body, array $headers): int status */
    public static ?\Closure $transport = null;
    private static bool $hooked = false;

    // ── keys ──────────────────────────────────────────────────────────

    /** @return array{public:string,pem:string} public = uncompressed point, base64url (for the browser) */
    public static function keys(): array
    {
        $pub = trim((string)getenv('VAPID_PUBLIC_KEY')); $pem = (string)getenv('VAPID_PRIVATE_KEY_PEM');
        if ($pub !== '' && str_contains($pem, 'PRIVATE KEY')) return ['public' => $pub, 'pem' => str_replace('\n', "\n", $pem)];
        $row = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='vapid_keys'");
        if ($row && ($k = json_decode((string)$row['v'], true)) && !empty($k['public']) && !empty($k['pem'])) return $k;
        $k = self::newKeys();
        \DB::run("INSERT IGNORE INTO app_settings (setting_key, setting_value) VALUES ('vapid_keys', ?)", [json_encode($k)]);
        $row = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='vapid_keys'");   // another request may have won
        return json_decode((string)$row['v'], true);
    }

    /** @return array{public:string,pem:string} */
    public static function newKeys(): array
    {
        $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$key) throw new \RuntimeException('OpenSSL could not make an EC key.');
        openssl_pkey_export($key, $pem);
        return ['public' => self::b64u(self::rawPublic($key)), 'pem' => $pem];
    }

    private static function rawPublic($key): string
    {
        $d = openssl_pkey_get_details($key)['ec'];
        return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
    }

    public static function b64u(string $s): string { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
    public static function unb64u(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4)); }

    /** A raw P-256 public point as a PEM public key (SubjectPublicKeyInfo). */
    private static function pemFromRaw(string $raw): string
    {
        $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
        return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
    }

    // ── subscriptions ─────────────────────────────────────────────────

    public static function subscribe(int $userId, array $sub, string $app, string $ua = ''): void
    {
        $ep = (string)($sub['endpoint'] ?? '');
        $p = (string)($sub['keys']['p256dh'] ?? ($sub['p256dh'] ?? '')); $a = (string)($sub['keys']['auth'] ?? ($sub['auth'] ?? ''));
        $host = parse_url($ep, PHP_URL_HOST) ?: '';
        if (!preg_match('#^https://#', $ep) || strlen($ep) > 700 || !$host || preg_match('/^(localhost|127\.|10\.|192\.168\.|169\.254\.)/', $host))
            throw new \DomainException('This browser gave an address IQP cannot send to.');
        if (strlen(self::unb64u($p)) !== 65 || strlen(self::unb64u($a)) !== 16) throw new \DomainException('This browser gave keys IQP cannot use.');
        \DB::run('INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth, app, user_agent) VALUES (?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE user_id=VALUES(user_id), p256dh=VALUES(p256dh), auth=VALUES(auth), app=VALUES(app), user_agent=VALUES(user_agent), fails=0',
            [$userId, $ep, hash('sha256', $ep), $p, $a, $app === 'rider' ? 'rider' : 'site', mb_substr($ua, 0, 255)]);
    }

    public static function unsubscribe(int $userId, string $endpoint): void
    {
        \DB::run('DELETE FROM push_subscriptions WHERE user_id=? AND endpoint_hash=?', [$userId, hash('sha256', $endpoint)]);
    }

    public static function count(int $userId): int
    {
        return dbTableExists('push_subscriptions') ? (int)\DB::fetch('SELECT COUNT(*) n FROM push_subscriptions WHERE user_id=?', [$userId])['n'] : 0;
    }

    // ── queue and send ────────────────────────────────────────────────

    /** Queues a push for every device the user turned notifications on for. Sent after the page has answered. */
    public static function queue(int $userId, string $title, string $body, ?string $url = null, ?string $tag = null, string $urgency = 'normal'): void
    {
        if (!dbTableExists('push_queue') || !self::count($userId)) return;
        self::$pending[] = (int)\DB::insert('INSERT INTO push_queue (user_id, title, body, url, tag, urgency) VALUES (?,?,?,?,?,?)',
            [$userId, mb_substr($title, 0, 160), mb_substr($body, 0, 400), $url ? mb_substr($url, 0, 500) : null, $tag ? mb_substr($tag, 0, 64) : null, in_array($urgency, ['high', 'normal', 'low'], true) ? $urgency : 'normal']);
        if (!self::$hooked && PHP_SAPI !== 'cli') {
            self::$hooked = true;
            register_shutdown_function(static function () {
                // let the visitor's page finish loading first, then talk to the push services
                if (function_exists('litespeed_finish_request')) litespeed_finish_request();
                elseif (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
                try { self::flush(self::$pending); } catch (\Throwable $e) { error_log('push flush: ' . $e->getMessage()); }
            });
        }
    }

    /** Sends queued pushes (these ids, or everything pending when null). Returns how many devices got one. */
    public static function flush(?array $ids = null, int $limit = 200): int
    {
        if (!dbTableExists('push_queue')) return 0;
        $rows = $ids === null
            ? \DB::fetchAll('SELECT * FROM push_queue WHERE sent_at IS NULL AND attempts < 5 AND created_at > NOW() - INTERVAL 1 DAY ORDER BY id LIMIT ' . max(1, $limit))
            : ($ids ? \DB::fetchAll('SELECT * FROM push_queue WHERE sent_at IS NULL AND id IN (' . implode(',', array_map('intval', $ids)) . ')') : []);
        $sent = 0;
        foreach ($rows as $q) {
            \DB::run('UPDATE push_queue SET attempts=attempts+1 WHERE id=?', [(int)$q['id']]);
            $ok = 0; $tries = 0;
            foreach (\DB::fetchAll('SELECT * FROM push_subscriptions WHERE user_id=?', [(int)$q['user_id']]) as $s) {
                $tries++;
                $payload = json_encode(['title' => $q['title'], 'body' => $q['body'], 'url' => self::urlFor((string)$q['url'], (string)$s['app']), 'tag' => $q['tag']], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                $code = self::send($s, $payload, (string)$q['urgency']);
                if ($code >= 200 && $code < 300) { $ok++; \DB::run('UPDATE push_subscriptions SET fails=0, last_ok_at=NOW() WHERE id=?', [(int)$s['id']]); }
                elseif ($code === 404 || $code === 410) \DB::run('DELETE FROM push_subscriptions WHERE id=?', [(int)$s['id']]);   // the browser dropped it
                else { \DB::run('UPDATE push_subscriptions SET fails=fails+1 WHERE id=?', [(int)$s['id']]); \DB::run('DELETE FROM push_subscriptions WHERE id=? AND fails>=20', [(int)$s['id']]); }
            }
            if ($ok > 0 || $tries === 0) \DB::run('UPDATE push_queue SET sent_at=NOW() WHERE id=?', [(int)$q['id']]);
            $sent += $ok;
        }
        \DB::run('DELETE FROM push_queue WHERE created_at < NOW() - INTERVAL 7 DAY');
        return $sent;
    }

    /** Links are stored as site paths ("/orders/X") or full addresses; a tap must open the right app. */
    private static function urlFor(string $url, string $app): string
    {
        $site = defined('SITE_URL') ? SITE_URL : 'https://iqpbox.com';
        if ($url === '') return $app === 'rider' ? riderUrl() : $site . '/';
        if (preg_match('#^https://#', $url)) return $url;
        return $site . '/' . ltrim($url, '/');
    }

    /** One encrypted push to one device. Returns the push service's HTTP status (0 if it could not be reached). */
    public static function send(array $sub, string $payload, string $urgency = 'normal'): int
    {
        $ep = (string)$sub['endpoint'];
        [$body, $headers] = self::encrypt($payload, self::unb64u((string)$sub['p256dh']), self::unb64u((string)$sub['auth']));
        $u = parse_url($ep);
        $headers[] = 'Authorization: ' . self::vapidHeader($u['scheme'] . '://' . $u['host'] . (isset($u['port']) ? ':' . $u['port'] : ''));
        $headers[] = 'TTL: 86400';
        $headers[] = 'Urgency: ' . $urgency;
        if (self::$transport) return (int)(self::$transport)($ep, $body, $headers);
        $ch = curl_init($ep);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $headers, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $code;
    }

    /**
     * RFC 8291 aes128gcm. Returns [body, headers].
     * @param string $uaPublic the browser's p256dh (65 bytes) @param string $authSecret the browser's auth (16 bytes)
     */
    public static function encrypt(string $payload, string $uaPublic, string $authSecret): array
    {
        $local = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        $asPublic = self::rawPublic($local);
        $shared = openssl_pkey_derive(openssl_pkey_get_public(self::pemFromRaw($uaPublic)), $local, 32);
        if ($shared === false) throw new \RuntimeException('Push: key agreement failed.');
        $ikm = hash_hkdf('sha256', $shared, 32, "WebPush: info\0" . $uaPublic . $asPublic, $authSecret);
        $salt = random_bytes(16);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        $body = $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
        return [$body, ['Content-Type: application/octet-stream', 'Content-Encoding: aes128gcm', 'Content-Length: ' . strlen($body)]];
    }

    /** RFC 8292: "vapid t=<ES256 JWT for this push service>, k=<public key>". */
    public static function vapidHeader(string $audience): string
    {
        $k = self::keys();
        $sub = (string)(getenv('VAPID_SUBJECT') ?: ('mailto:' . (getenv('MAIL_FROM') ?: 'support@iqpbox.com')));
        $h = self::b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $c = self::b64u(json_encode(['aud' => $audience, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
        openssl_sign($h . '.' . $c, $der, openssl_pkey_get_private($k['pem']), OPENSSL_ALGO_SHA256);
        return 'vapid t=' . $h . '.' . $c . '.' . self::b64u(self::derToRaw($der)) . ', k=' . $k['public'];
    }

    /** OpenSSL gives ECDSA signatures in DER; JWT wants r||s, 32 bytes each. */
    public static function derToRaw(string $der): string
    {
        $off = 2; if (ord($der[1]) & 0x80) $off += ord($der[1]) & 0x7f;
        $out = '';
        for ($i = 0; $i < 2; $i++) {
            $len = ord($der[$off + 1]); $int = substr($der, $off + 2, $len); $off += 2 + $len;
            $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
        }
        return $out;
    }
}
