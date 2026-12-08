<?php

namespace IqpBox\Services;

/**
 * WhatsApp order updates (v12 Next phase) through Meta's WhatsApp Cloud API.
 * OFF until WHATSAPP_TOKEN and WHATSAPP_PHONE_ID are set in .env. Messages go only to users who switched updates on in
 * Dashboard → Account, at their phone number. WhatsApp only delivers business-started messages as pre-approved
 * templates: create one in Meta Business Manager named WHATSAPP_TEMPLATE (default "order_update") with two body
 * variables, {{1}} the order reference and {{2}} the update text, language WHATSAPP_LANG (default "en").
 * Every attempt is logged in whatsapp_log. Sending never throws: an order must never fail because WhatsApp did.
 */
final class WhatsAppService
{
    /** @var callable|null test hook: fn(string $url, array $payload): array{0:int,1:?array} */
    public static $http = null;

    public static function enabled(): bool
    {
        return (string)getenv('WHATSAPP_TOKEN') !== '' && preg_match('/^\d{6,20}$/', (string)getenv('WHATSAPP_PHONE_ID')) === 1;
    }

    public static function optedIn(int $userId): bool
    {
        try { return (int)(\DB::fetch('SELECT whatsapp_opt_in o FROM users WHERE id=?', [$userId])['o'] ?? 0) === 1; } catch (\Throwable $e) { return false; }
    }

    public static function setOptIn(int $userId, bool $on): void
    {
        if ($on && userSmsPhone($userId) === '') throw new \DomainException('Add your phone number first (Dashboard → Account).');
        \DB::run('UPDATE users SET whatsapp_opt_in=? WHERE id=?', [$on ? 1 : 0, $userId]);
    }

    /** Send one order update. Returns sent / failed / skipped (off, not opted in, no number). */
    public static function orderUpdate(int $userId, string $orderRef, string $text): string
    {
        if (!self::enabled() || !self::optedIn($userId)) return 'skipped';
        $phone = userSmsPhone($userId);
        if ($phone === '') return self::log($userId, '', 'skipped', 'no phone number');
        $to = ltrim($phone, '+');
        $tpl = (string)(getenv('WHATSAPP_TEMPLATE') ?: 'order_update');
        $payload = ['messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'template', 'template' => [
            'name' => $tpl, 'language' => ['code' => (string)(getenv('WHATSAPP_LANG') ?: 'en')],
            'components' => [['type' => 'body', 'parameters' => [['type' => 'text', 'text' => mb_substr($orderRef, 0, 40)], ['type' => 'text', 'text' => mb_substr($text, 0, 500)]]]],
        ]];
        try {
            [$code, $j] = self::post('https://graph.facebook.com/v21.0/' . getenv('WHATSAPP_PHONE_ID') . '/messages', $payload);
            if ($code >= 200 && $code < 300 && !empty($j['messages'][0]['id'])) return self::log($userId, $to, 'sent', null, $tpl);
            return self::log($userId, $to, 'failed', (string)($j['error']['message'] ?? ('HTTP ' . $code)), $tpl);
        } catch (\Throwable $e) {
            return self::log($userId, $to, 'failed', $e->getMessage(), $tpl);
        }
    }

    public static function recent(int $limit = 15): array
    {
        return \DB::fetchAll('SELECT to_phone, template, status, error, created_at FROM whatsapp_log ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)));
    }

    private static function log(int $userId, string $to, string $status, ?string $err, string $tpl = ''): string
    {
        try {
            \DB::run('INSERT INTO whatsapp_log (user_id, to_phone, template, status, error) VALUES (?,?,?,?,?)',
                [$userId ?: null, $to !== '' ? '***' . substr($to, -4) : '', $tpl ?: (string)(getenv('WHATSAPP_TEMPLATE') ?: 'order_update'), $status, $err !== null ? mb_substr($err, 0, 255) : null]);
        } catch (\Throwable $e) { error_log('whatsapp log: ' . $e->getMessage()); }
        if ($status === 'failed') error_log('whatsapp: ' . $err);
        return $status;
    }

    /** @return array{0:int,1:?array} */
    private static function post(string $url, array $payload): array
    {
        if (is_callable(self::$http)) return (self::$http)($url, $payload);
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($payload), CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . getenv('WHATSAPP_TOKEN'), 'Content-Type: application/json']]);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return [$code, json_decode((string)$res, true) ?: null];
    }
}
