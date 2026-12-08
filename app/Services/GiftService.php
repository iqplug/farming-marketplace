<?php

namespace IqpBox\Services;

/**
 * v13 C4: diaspora gifting. A buyer abroad turns an unpaid order into a gift: delivery goes to a named person in
 * Nigeria, who gets a text with the handover code (A1) when the order is paid; the giver sees the handover photo on
 * the order page. The buyer can pay by card in USD, GBP, EUR or CAD through Flutterwave: the order stays in naira and
 * the card is charged the naira total at the dated rate in Admin → Currencies plus GIFT_FX_MARGIN percent (default 3),
 * shown before paying.
 */
final class GiftService
{
    public const CURRENCIES = ['USD', 'GBP', 'EUR', 'CAD'];

    public static function attach(int $buyerId, string $ref, array $in): void
    {
        $o = \DB::fetch('SELECT id, buyer_id, payment_status FROM orders WHERE order_ref=?', [$ref]);
        if (!$o || (int)$o['buyer_id'] !== $buyerId) throw new \DomainException('Order not found.');
        if ($o['payment_status'] !== 'unpaid') throw new \DomainException('Only an unpaid order can become a gift.');
        $name = trim(preg_replace('/\s+/', ' ', (string)($in['recipient_name'] ?? '')));
        if (mb_strlen($name) < 3 || mb_strlen($name) > 80) throw new \DomainException('Enter the recipient\'s full name.');
        $phone = AgentService::normalPhone((string)($in['recipient_phone'] ?? ''));
        $addr = trim((string)($in['recipient_address'] ?? ''));
        if (mb_strlen($addr) < 8 || mb_strlen($addr) > 300) throw new \DomainException('Enter the full delivery address in Nigeria.');
        $msg = mb_substr(trim((string)($in['message'] ?? '')), 0, 300);
        \DB::run('UPDATE orders SET shipping_name=?, shipping_phone=?, shipping_addr=? WHERE id=?', [$name, $phone, $addr, (int)$o['id']]);
        \DB::run('INSERT INTO gift_orders (order_id, giver_id, recipient_name, recipient_phone, message) VALUES (?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE recipient_name=VALUES(recipient_name), recipient_phone=VALUES(recipient_phone), message=VALUES(message)', [(int)$o['id'], $buyerId, $name, $phone, $msg ?: null]);
    }

    public static function isGift(int $orderId): bool { return (bool)\DB::fetch('SELECT id FROM gift_orders WHERE order_id=?', [$orderId]); }

    public static function margin(): float
    {
        $m = getenv('GIFT_FX_MARGIN');
        return ($m === false || $m === '' || !is_numeric($m)) ? 3.0 : max(0.0, min(20.0, (float)$m));
    }

    /** What the card is charged in $currency for the order's naira total (rounded up to the cent). */
    public static function charge(float $naira, string $currency): float
    {
        $currency = strtoupper($currency);
        $r = CurrencyService::rates()[$currency] ?? null;
        if (!in_array($currency, self::CURRENCIES, true) || !$r || $r['rate'] <= 0) throw new \DomainException('Pay in USD, GBP, EUR or CAD.');
        return ceil(round($naira / $r['rate'] * (1 + self::margin() / 100) * 100, 6)) / 100;
    }

    public static function quote(string $ref, int $buyerId, string $currency): array
    {
        $o = \DB::fetch('SELECT total, buyer_id FROM orders WHERE order_ref=?', [$ref]);
        if (!$o || (int)$o['buyer_id'] !== $buyerId) throw new \DomainException('Order not found.');
        $currency = strtoupper($currency); $amount = self::charge((float)$o['total'], $currency);
        $r = CurrencyService::rates()[$currency];
        return ['currency' => $currency, 'amount' => $amount, 'naira' => (float)$o['total'], 'rate' => (float)$r['rate'], 'rate_date' => $r['date'], 'margin' => self::margin()];
    }

    /** After payment: text the recipient the handover code; tell the giver. Safe to call twice. */
    public static function onPaid(int $orderId): void
    {
        $g = \DB::fetch('SELECT g.*, o.order_ref FROM gift_orders g JOIN orders o ON o.id=g.order_id WHERE g.order_id=? AND g.notified_at IS NULL', [$orderId]);
        if (!$g || \DB::run('UPDATE gift_orders SET notified_at=NOW() WHERE id=? AND notified_at IS NULL', [(int)$g['id']]) !== 1) return;
        $giver = (string)(\DB::fetch('SELECT name FROM users WHERE id=?', [(int)$g['giver_id']])['name'] ?? 'Someone');
        $text = 'IQP Farms: ' . explode(' ', trim($giver))[0] . ' sent you farm produce (order ' . $g['order_ref'] . '). When it arrives, give the rider this code: ' . HandoverService::code($orderId) . '. Do not share it before.';
        try { if (function_exists('sendSms')) sendSms((string)$g['recipient_phone'], $text); } catch (\Throwable $e) { error_log('gift sms: ' . $e->getMessage()); }
        if (function_exists('createNotification')) createNotification((int)$g['giver_id'], 'order', 'Gift paid', 'We texted ' . $g['recipient_name'] . ' the handover code for ' . $g['order_ref'] . '. You will see the handover photo on the order page.', '/orders/' . rawurlencode($g['order_ref']));
    }
}
