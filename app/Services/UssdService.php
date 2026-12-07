<?php

namespace IqpBox\Services;

/**
 * USSD menu (v12 Later phase) for an Africa's Talking USSD code, for buyers and farmers on feature phones.
 * OFF unless USSD_ENABLED=1 and USSD_CALLBACK_TOKEN (16+ characters) are set. Register the callback as
 * https://YOUR-DOMAIN/api/ussd.php?t=<USSD_CALLBACK_TOKEN> in Africa's Talking. Africa's Talking does not sign
 * callbacks, so the token in the address is what keeps others out. Nothing here moves money or changes an order.
 *   1  Market prices: the latest checked prices (no estimates)
 *   2  My orders: the 3 latest orders of the account whose verified phone number is the caller's
 */
final class UssdService
{
    public static function enabled(): bool
    {
        return getenv('USSD_ENABLED') === '1' && strlen(trim((string)getenv('USSD_CALLBACK_TOKEN'))) >= 16;
    }

    public static function tokenOk(string $t): bool
    {
        $want = trim((string)getenv('USSD_CALLBACK_TOKEN'));
        return $want !== '' && hash_equals($want, $t);
    }

    /** $text is Africa's Talking's "text": the answers so far joined with "*". Returns "CON ..." or "END ...". */
    public static function handle(string $phone, string $text): string
    {
        $parts = $text === '' ? [] : explode('*', $text);
        if (!$parts) return "CON IQP Farms\n1. Market prices\n2. My orders";
        if ($parts[0] === '1') return self::end(self::prices());
        if ($parts[0] === '2') return self::end(self::orders($phone));
        return "END Choose 1 or 2. Dial again to start.";
    }

    private static function prices(): string
    {
        $rows = array_slice(PriceRecordService::latest(false), 0, 5);
        if (!$rows) return 'No checked prices yet. See iqpbox.com/prices';
        $lines = array_map(fn($r) => mb_substr((string)$r['name'], 0, 22) . ' N' . number_format((float)$r['market_price']) . '/' . $r['unit'], $rows);
        return "Market prices\n" . implode("\n", $lines) . "\nMore: iqpbox.com/prices";
    }

    private static function orders(string $phone): string
    {
        $c = self::candidates($phone);
        if (!$c) return 'No account uses this number. Add and confirm it at iqpbox.com/dashboard';
        $in = implode(',', array_fill(0, count($c), '?'));
        $u = \DB::fetch("SELECT id FROM users WHERE phone IN ($in) AND phone_verified_at IS NOT NULL AND status='active' ORDER BY id LIMIT 1", $c);
        if (!$u) return 'No account has confirmed this number. Confirm it at iqpbox.com/dashboard';
        $os = \DB::fetchAll('SELECT order_ref, status, payment_status, total FROM orders WHERE buyer_id=? ORDER BY id DESC LIMIT 3', [(int)$u['id']]);
        if (!$os) return 'You have no orders yet.';
        return "Your orders\n" . implode("\n", array_map(fn($o) => $o['order_ref'] . ' ' . $o['status'] . ', ' . $o['payment_status'] . ' N' . number_format((float)$o['total']), $os));
    }

    /** +2348012345678, 2348012345678 and 08012345678 are the same Nigerian number. */
    private static function candidates(string $phone): array
    {
        $d = preg_replace('/\D/', '', $phone);
        if (strlen($d) === 11 && $d[0] === '0') $d = '234' . substr($d, 1);
        if (!preg_match('/^234\d{10}$/', $d)) return $d !== '' ? ['+' . $d, $d] : [];
        return ['+' . $d, $d, '0' . substr($d, 3)];
    }

    /** One USSD screen holds about 182 characters. */
    private static function end(string $s): string
    {
        $s = 'END ' . $s;
        return strlen($s) <= 182 ? $s : rtrim(mb_strcut($s, 0, 179)) . '...';
    }
}
