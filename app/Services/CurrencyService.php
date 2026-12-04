<?php

namespace IqpBox\Services;

/**
 * Currencies (v12 Next phase). Shop prices stay in naira; buyers can see approximate prices in their own currency, and
 * (when switched on) pay with mobile money in their currency through Flutterwave.
 * Rates are naira per one unit of the currency, each with its source and date. Staff set them in Admin → Currencies;
 * the built-in defaults below are the official NFEM dollar rate and market cross rates on 4 December 2026.
 * Mobile money is OFF unless MOBILE_MONEY=1, a Flutterwave key is set and the currency has a rate.
 */
final class CurrencyService
{
    /** code => [name, symbol, decimals, Flutterwave mobile-money option or null] */
    public const CURRENCIES = [
        'NGN' => ['Nigerian naira', '₦', 2, null],
        'USD' => ['US dollar', '$', 2, null], 'GBP' => ['British pound', '£', 2, null], 'EUR' => ['Euro', '€', 2, null],
        'CAD' => ['Canadian dollar', 'CA$', 2, null], 'AED' => ['UAE dirham', 'AED ', 2, null],
        'GHS' => ['Ghanaian cedi', 'GH₵', 2, 'mobilemoneyghana'], 'KES' => ['Kenyan shilling', 'KSh ', 2, 'mpesa'],
        'UGX' => ['Ugandan shilling', 'USh ', 0, 'mobilemoneyuganda'], 'RWF' => ['Rwandan franc', 'RF ', 0, 'mobilemoneyrwanda'],
        'TZS' => ['Tanzanian shilling', 'TSh ', 0, 'mobilemoneytanzania'], 'ZMW' => ['Zambian kwacha', 'K ', 2, 'mobilemoneyzambia'],
        'XOF' => ['West African CFA franc', 'CFA ', 0, 'mobilemoneyfranco'], 'XAF' => ['Central African CFA franc', 'FCFA ', 0, 'mobilemoneyfranco'],
        'ZAR' => ['South African rand', 'R ', 2, null],
    ];
    private const DEFAULTS = [
        'USD' => [1358, '2026-12-04', 'Official NFEM rate (NaijaSabi Price Index)'],
        'GBP' => [1761, '2026-12-04', 'NaijaSabi Price Index'], 'EUR' => [1469, '2026-12-04', 'NaijaSabi Price Index'],
        'CAD' => [952, '2026-12-04', 'NaijaSabi Price Index'], 'AED' => [370, '2026-12-04', 'NaijaSabi Price Index'],
    ];

    /** @return array<string, array{rate:float,date:string,source:string}> naira per unit, only currencies with a rate */
    public static function rates(): array
    {
        $out = [];
        foreach (self::DEFAULTS as $c => [$r, $d, $s]) $out[$c] = ['rate' => (float)$r, 'date' => $d, 'source' => $s];
        try {
            $row = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='fx_rates'");
            $saved = $row ? json_decode((string)$row['v'], true) : null;
            if (is_array($saved)) foreach ($saved as $c => $x) {
                if (!isset(self::CURRENCIES[$c]) || $c === 'NGN') continue;
                if (($x['rate'] ?? 0) > 0) $out[$c] = ['rate' => (float)$x['rate'], 'date' => (string)($x['date'] ?? ''), 'source' => (string)($x['source'] ?? '')];
                else unset($out[$c]);                                    // staff removed it
            }
        } catch (\Throwable $e) { error_log('fx rates: ' . $e->getMessage()); }
        ksort($out);
        return $out;
    }

    /** Staff set (or with rate 0, remove) a rate. */
    public static function setRate(string $code, float $rate, string $source, int $adminId): void
    {
        $code = strtoupper(trim($code));
        if (!isset(self::CURRENCIES[$code]) || $code === 'NGN') throw new \InvalidArgumentException('Unknown currency.');
        if ($rate < 0 || $rate > 1000000) throw new \InvalidArgumentException('Enter how many naira one unit is worth.');
        $source = trim($source);
        if ($rate > 0 && mb_strlen($source) < 3) throw new \InvalidArgumentException('Say where the rate came from (bank, CBN, Flutterwave).');
        $row = \DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='fx_rates'");
        $saved = $row ? (json_decode((string)$row['v'], true) ?: []) : [];
        $saved[$code] = ['rate' => round($rate, 6), 'date' => date('Y-m-d'), 'source' => mb_substr($source, 0, 120), 'by' => $adminId];
        \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES ("fx_rates", ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [json_encode($saved)]);
        if (function_exists('audit')) audit('fx_rate.set', 'currency', $code, null, ['rate' => $rate, 'source' => $source]);
    }

    /** Naira amount shown in another currency (null when there is no rate). */
    public static function convert(float $naira, string $code): ?float
    {
        if ($code === 'NGN') return round($naira, 2);
        $r = self::rates()[$code]['rate'] ?? 0;
        return $r > 0 ? round($naira / $r, self::CURRENCIES[$code][2] ?? 2) : null;
    }

    public static function momoEnabled(): bool
    {
        return getenv('MOBILE_MONEY') === '1' && PaymentGatewayService::gatewayEnabled('flutterwave')
            && (PaymentGatewayService::secret('flutterwave') !== '' || PaymentGatewayService::fake());
    }

    /** Currencies a buyer can pay in by mobile money now. @return array<string, array{name:string,symbol:string,rate:float,date:string}> */
    public static function momoCurrencies(): array
    {
        if (!self::momoEnabled()) return [];
        $out = [];
        foreach (self::rates() as $c => $r) if (self::CURRENCIES[$c][3]) $out[$c] = ['name' => self::CURRENCIES[$c][0], 'symbol' => self::CURRENCIES[$c][1], 'rate' => $r['rate'], 'date' => $r['date']];
        return $out;
    }

    /** What the buyer pays in their currency: naira ÷ rate, plus a margin (MOMO_FX_MARGIN %, default 3) for conversion costs, rounded up. */
    public static function momoCharge(float $naira, string $code): float
    {
        $rates = self::rates();
        if (!isset($rates[$code]) || !self::CURRENCIES[$code][3]) throw new \InvalidArgumentException('Mobile money is not available in that currency.');
        $margin = getenv('MOMO_FX_MARGIN') !== false && getenv('MOMO_FX_MARGIN') !== '' ? (float)getenv('MOMO_FX_MARGIN') : 3.0;
        $margin = max(0, min(20, $margin));
        $raw = $naira / $rates[$code]['rate'] * (1 + $margin / 100);
        $f = 10 ** self::CURRENCIES[$code][2];
        return ceil(round($raw * $f, 6)) / $f;
    }

    public static function option(string $code): ?string { return self::CURRENCIES[$code][3] ?? null; }
}
