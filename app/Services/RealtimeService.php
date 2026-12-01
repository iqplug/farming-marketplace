<?php

namespace IqpBox\Services;

/**
 * Optional WebSocket layer (realtime/server.js). When RT_URL / RT_SECRET are not set, everything keeps working on
 * polling. PHP never keeps a socket open: it signs short-lived tickets for browsers and pushes events to the
 * socket server over a private HTTP endpoint (RT_PUBLISH_URL), with a shared secret.
 */
final class RealtimeService
{
    public static function publicUrl(): string { return (string)(getenv('RT_URL') ?: ''); }
    private static function secret(): string { return (string)(getenv('RT_SECRET') ?: ''); }

    /** Ticket = base64url(json).base64url(hmac-sha256). Valid for 10 minutes; the client fetches a new one on reconnect. */
    public static function token(string $pkey, int $userId, string $name, array $av): array
    {
        if (self::publicUrl() === '' || self::secret() === '') return ['url' => '', 'token' => ''];
        $p = ['k' => $pkey, 'u' => $userId, 'n' => $name, 'a' => [(int)($av['skin'] ?? 0), (int)($av['outfit'] ?? 0), (int)($av['hat'] ?? 0)], 'exp' => time() + 600];
        $b = rtrim(strtr(base64_encode(json_encode($p)), '+/', '-_'), '=');
        $sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $b, self::secret(), true)), '+/', '-_'), '=');
        return ['url' => self::publicUrl(), 'token' => $b . '.' . $sig];
    }

    /** Fire-and-forget push to everyone in a city room. Never blocks a request for more than ~0.6 s. */
    public static function publish(int $cityId, array $event): void { self::post(['room' => 'city:' . $cityId, 'event' => $event]); }
    public static function publishUser(int $userId, array $event): void { if ($userId > 0) self::post(['user' => $userId, 'event' => $event]); }

    private static function post(array $payload): void
    {
        $url = (string)(getenv('RT_PUBLISH_URL') ?: ''); if ($url === '' || self::secret() === '' || !function_exists('curl_init')) return;
        $body = json_encode($payload);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 300, CURLOPT_TIMEOUT_MS => 600,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-RT-Signature: ' . hash_hmac('sha256', $body, self::secret())]]);
        @curl_exec($ch); curl_close($ch);
    }
}
