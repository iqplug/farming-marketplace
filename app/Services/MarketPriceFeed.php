<?php
declare(strict_types=1);
namespace IqpBox\Services;

/**
 * v15.26: market prices that fill in by themselves from open, official sources (owner's request, 1 Jan 2027).
 *
 * 1. World Bank Real-Time Food Prices (RTFP), the national average of 73 Nigerian markets, monthly figures revised
 *    weekly. Read through the Microdata Library's public table API (no key, no sign-in). Free for commercial use
 *    with credit to the World Bank; it is not an endorsement.
 * 2. WFP food prices for Nigeria on HDX (CC BY-IGO), for crops the World Bank series doesn't carry (tomatoes, palm
 *    oil, cowpeas and others). WFP's recent prices come from North-East markets only (Borno and Yobe), and say so.
 *
 * Prices are turned into ₦ per kg (per crate for eggs, per litre for oils) from the unit each source gives.
 * A price publishes by itself unless something looks wrong; then it is held in market_price_held for staff:
 *  - it moved more than 30% from the price shown now, or
 *  - it is more than 3 times away from the median of at least 3 live IQP listings of that crop sold by the kg.
 * A price a staff member typed in during the last 14 days is never replaced by an import.
 * Runs from cron/daily.php; staff can also run it from Admin → Market Prices. Nothing here ever stops the caller.
 */
final class MarketPriceFeed
{
    /** Tests replace this with function (string $url): ?string. */
    public static $http = null;
    public const HOLD_PCT = 30.0;
    public const MANUAL_DAYS = 14;
    public const WB_API = 'https://microdata.worldbank.org/api/tables/data/fcv/wld_2021_rtfp_v02_m';
    public const WFP_PACKAGE = 'https://data.humdata.org/api/3/action/package_show?id=wfp-food-prices-for-nigeria';

    /** World Bank item → crop name on IQP. Units come from the row's "components" text, so a changed unit is followed. */
    public const WB_ITEMS = [
        'beans' => 'Beans', 'eggs' => 'Eggs (crate of 30)', 'fish' => 'Fish', 'gari_fao' => 'Garri',
        'groundnuts' => 'Groundnuts', 'maize_fao' => 'Maize', 'maize_flour' => 'Maize flour', 'meat_beef' => 'Beef',
        'meat_goat' => 'Goat meat', 'milk' => 'Milk powder', 'millet' => 'Millet', 'onions' => 'Onions',
        'rice_fao' => 'Rice', 'rice' => 'Rice (retail pack)', 'sorghum_fao' => 'Sorghum', 'yam' => 'Yam',
    ];
    /** WFP commodity → crop name, only for crops the World Bank list doesn't already give. */
    public const WFP_ITEMS = [
        'Tomatoes' => 'Tomatoes', 'Oil (palm)' => 'Palm oil (per litre)', 'Oil (vegetable)' => 'Vegetable oil (per litre)',
        'Cowpeas' => 'Cowpeas', 'Sugar' => 'Sugar', 'Bananas' => 'Bananas', 'Oranges' => 'Oranges',
        'Watermelons' => 'Watermelon', 'Spinach' => 'Spinach', 'Rice (local)' => 'Rice (local)',
    ];

    private static function get(string $url, int $timeout = 60): ?string
    {
        if (self::$http) return (self::$http)($url);
        if (!function_exists('curl_init')) return null;
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 4,
            CURLOPT_TIMEOUT => $timeout, CURLOPT_CONNECTTIMEOUT => 10, CURLOPT_ENCODING => '',
            CURLOPT_USERAGENT => 'IQP-Farms-MarketPrices/1.0 (+https://iqpbox.com)']);
        $res = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return $code === 200 && is_string($res) ? $res : null;
    }

    /** "2.5 KG" → [2.5, 'kg'], "400 G" → [0.4, 'kg'], "30 pcs" → [1, 'crate'], "L" → [1, 'litre']; null if unknown. */
    public static function unit(string $u): ?array
    {
        $u = trim($u);
        if (!preg_match('/^([\d.]+)?\s*(kg|g|l|pcs)$/i', $u, $m)) return null;
        $n = $m[1] === '' ? 1.0 : (float)$m[1];
        if ($n <= 0) return null;
        switch (strtolower($m[2])) {
            case 'kg': return [$n, 'kg'];
            case 'g': return [$n / 1000, 'kg'];
            case 'l': return [$n, 'litre'];
            case 'pcs': return $n == 30.0 ? [1.0, 'crate'] : null;   // eggs come as a crate of 30
        }
        return null;
    }

    /** @return array<string, array{price: float, source: string}> crop → price per kg (or crate, litre) */
    public static function fromWorldBank(?\DateTimeImmutable $now = null): array
    {
        $now = $now ?: new \DateTimeImmutable('now');
        $fields = 'mkt_name,price_date,components,' . implode(',', array_map(fn($k) => 'c_' . $k, array_keys(self::WB_ITEMS)));
        for ($back = 0; $back < 4; $back++) {   // the newest month first; the series can lag a month or two
            $month = $now->modify('first day of this month')->modify("-$back month")->format('Y-m-01');
            $body = self::get(self::WB_API . '?' . http_build_query(['ISO3' => 'NGA', 'mkt_name' => 'Market Average', 'price_date' => $month, 'fields' => $fields, 'limit' => 5]));
            $j = $body ? json_decode($body, true) : null;
            $row = is_array($j) && !empty($j['data'][0]) ? $j['data'][0] : null;
            if (!$row) continue;
            preg_match_all('/([a-z_]+) \(([\d.]+ ?(?:KG|Kg|kg|G|g|L|pcs))\b/', (string)($row['components'] ?? ''), $mm, PREG_SET_ORDER);
            $units = []; foreach ($mm as $m) $units[$m[1]] = self::unit($m[2]);
            $label = (new \DateTimeImmutable($month))->format('M Y');
            $out = [];
            foreach (self::WB_ITEMS as $item => $crop) {
                $p = $row['c_' . $item] ?? null; $u = $units[$item] ?? null;
                if ($p === null || $p === '' || !$u || (float)$p <= 0) continue;
                $out[$crop] = ['price' => round((float)$p / $u[0], 2), 'source' => "World Bank RTFP · $label · national average, 73 markets"];
            }
            if ($out) return $out;
        }
        return [];
    }

    /** WFP's newest month, median across its markets. Skipped when the file hasn't changed since the last run. */
    public static function fromWfp(?string $lastSeen, ?string &$seenNow = null): array
    {
        $meta = self::get(self::WFP_PACKAGE, 30);
        $j = $meta ? json_decode($meta, true) : null;
        $res = null;
        foreach ((array)($j['result']['resources'] ?? []) as $r) if (($r['name'] ?? '') === 'Nigeria - Food Prices') { $res = $r; break; }
        if (!$res || empty($res['url'])) return [];
        $modified = (string)($res['last_modified'] ?? '');
        if ($lastSeen !== null && $modified !== '' && $modified === $lastSeen) { $seenNow = $modified; return []; }
        $csv = self::get((string)$res['url'], 120);
        if (!$csv) return [];
        $lines = preg_split('/\r?\n/', $csv); $head = str_getcsv((string)array_shift($lines));
        $ix = array_flip($head);
        foreach (['date', 'admin1', 'market', 'commodity', 'unit', 'pricetype', 'currency', 'price'] as $need) if (!isset($ix[$need])) return [];
        $latest = ''; $bucket = []; $states = [];
        foreach ($lines as $line) {
            if ($line === '') continue;
            $f = str_getcsv($line);
            if (($f[$ix['pricetype']] ?? '') !== 'Retail' || ($f[$ix['currency']] ?? '') !== 'NGN') continue;
            $crop = self::WFP_ITEMS[$f[$ix['commodity']] ?? ''] ?? null; if (!$crop) continue;
            $d = (string)$f[$ix['date']];
            if ($d < $latest) continue;
            if ($d > $latest) { $latest = $d; $bucket = []; $states = []; }
            $u = self::unit((string)$f[$ix['unit']]); $p = (float)$f[$ix['price']];
            if (!$u || $p <= 0) continue;
            $bucket[$crop][] = $p / $u[0]; $states[(string)$f[$ix['admin1']]] = true; $bucket['__m'][(string)$f[$ix['market']]] = true;
        }
        if (!$latest) return [];
        $seenNow = $modified;   // v15.28: only once the file was read, so a failed download is tried again tomorrow
        $markets = count($bucket['__m'] ?? []); unset($bucket['__m']);
        $where = implode(', ', array_slice(array_keys($states), 0, 4));
        $label = (new \DateTimeImmutable($latest))->format('M Y');
        $out = [];
        foreach ($bucket as $crop => $vals) {
            sort($vals); $n = count($vals);
            $med = $n % 2 ? $vals[intdiv($n, 2)] : ($vals[$n / 2 - 1] + $vals[$n / 2]) / 2;
            $out[$crop] = ['price' => round($med, 2), 'source' => mb_substr("WFP · $label · median of $markets markets in $where", 0, 120)];
        }
        return $out;
    }

    /** Median ₦/kg of live IQP listings of this crop sold by the kg, or null with fewer than 3. */
    public static function listingMedian(string $crop): ?float
    {
        $word = preg_replace('/\s*\(.*$/', '', $crop);
        try {
            $rows = \DB::fetchAll("SELECT price FROM products WHERE status='active' AND price > 0 AND LOWER(unit) IN ('kg','1kg','per kg') AND name LIKE ? LIMIT 200", [$word . '%']);
        } catch (\Throwable $e) { return null; }
        $v = array_map(fn($r) => (float)$r['price'], $rows); sort($v); $n = count($v);
        if ($n < 3) return null;
        return $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    }

    public const WB_PAGE = 'https://microdata.worldbank.org/catalog/4483';
    public const WFP_PAGE = 'https://data.humdata.org/dataset/wfp-food-prices-for-nigeria';

    /**
     * v15.27: the imported prices as they show now, for the /prices page and the Partner API (HQ's price watch). Only
     * crops whose newest price came from the feed (a staff price, or one still held, is left out).
     * @return list<array{crop:string, price:float, per:string, source:string, url:string, date:?string, region:string, basis:string}>
     */
    public static function officialRows(): array
    {
        try {
            $rows = \DB::fetchAll("SELECT m.crop, m.price, m.source FROM market_prices m
                JOIN (SELECT crop, MAX(id) id FROM market_prices GROUP BY crop) x ON x.id = m.id
                WHERE m.source LIKE 'World Bank %' OR m.source LIKE 'WFP %' ORDER BY m.crop");
        } catch (\Throwable $e) { return []; }
        $out = [];
        foreach ($rows as $r) {
            $src = (string)$r['source']; $wb = str_starts_with($src, 'World Bank');
            $date = preg_match('/· (\w{3} \d{4}) ·/u', $src, $m) ? date('Y-m-01', strtotime('1 ' . $m[1])) : null;
            $out[] = ['crop' => (string)$r['crop'], 'price' => (float)$r['price'], 'per' => self::per((string)$r['crop']),
                'source' => $wb ? 'World Bank monthly food price estimates' : 'WFP market prices',
                'url' => $wb ? self::WB_PAGE : self::WFP_PAGE, 'date' => $date,
                'region' => $wb ? 'Nigeria (national average)' : 'North-East (Borno, Yobe)',
                'basis' => $wb ? 'World Bank estimate for the month, national average of 73 markets' : (string)preg_replace('/^WFP · \w{3} \d{4} · /u', '', $src)];
        }
        return $out;
    }

    /** The unit each crop's price is for: crate for eggs, litre for oils, else kg. */
    public static function per(string $crop): string
    {
        return preg_match('/crate/i', $crop) ? 'crate' : (preg_match('/litre/i', $crop) ? 'litre' : 'kg');
    }

    /** listingMedian for many crops with one query (the public price list). @return array<string, ?float> */
    public static function listingMedians(array $crops): array
    {
        $out = array_fill_keys($crops, null);
        try {
            $rows = \DB::fetchAll("SELECT name, price FROM products WHERE status='active' AND price > 0 AND LOWER(unit) IN ('kg','1kg','per kg') LIMIT 5000");
        } catch (\Throwable $e) { return $out; }
        foreach ($crops as $crop) {
            $word = mb_strtolower((string)preg_replace('/\s*\(.*$/', '', $crop));
            $v = [];
            foreach ($rows as $r) if (str_starts_with(mb_strtolower((string)$r['name']), $word)) $v[] = (float)$r['price'];
            sort($v); $n = count($v);
            if ($n >= 3) $out[$crop] = $n % 2 ? $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
        }
        return $out;
    }

    /**
     * Publish or hold each imported price. Returns counts and one line per crop for the admin page.
     * @param array<string, array{price: float, source: string}> $prices
     */
    public static function apply(array $prices): array
    {
        $r = ['published' => 0, 'held' => 0, 'unchanged' => 0, 'kept_manual' => 0, 'lines' => []];
        foreach ($prices as $crop => $p) {
            $price = (float)$p['price']; $src = (string)$p['source'];
            if ($price <= 0 || $price > 500000) continue;
            $last = \DB::fetch('SELECT price, source, recorded_at FROM market_prices WHERE crop = ? ORDER BY id DESC LIMIT 1', [$crop]);
            $prev = $last ? (float)$last['price'] : null;
            $imported = $last && preg_match('/^(World Bank|WFP) /', (string)$last['source']);
            if ($last && !$imported && strtotime((string)$last['recorded_at']) > time() - self::MANUAL_DAYS * 86400) {
                $r['kept_manual']++; $r['lines'][] = "$crop: kept the price staff entered"; continue;
            }
            if ($last && $imported && (string)$last['source'] === $src && abs($price - $prev) <= max(0.5, $prev * 0.005)) { $r['unchanged']++; continue; }
            if (\DB::fetch("SELECT id FROM market_price_held WHERE crop = ? AND source = ? AND status = 'held' LIMIT 1", [$crop, $src])) { $r['unchanged']++; continue; }
            // v15.28: a price staff refused ("Don't use") doesn't come back every day; a revised one is asked about again
            $no = \DB::fetch("SELECT price FROM market_price_held WHERE crop = ? AND source = ? AND status = 'rejected' ORDER BY id DESC LIMIT 1", [$crop, $src]);
            if ($no && abs($price - (float)$no['price']) <= max(0.5, $price * 0.005)) { $r['unchanged']++; continue; }
            $pct = $prev ? ($price - $prev) / $prev * 100 : null;
            $why = null;
            if ($pct !== null && abs($pct) > self::HOLD_PCT) $why = sprintf('moved %s%.0f%% from ₦%s', $pct > 0 ? '+' : '', $pct, number_format($prev, 2));
            $med = self::listingMedian($crop);
            if (!$why && $med && ($price > $med * 3 || $price < $med / 3)) $why = sprintf('3× away from IQP listings (median ₦%s)', number_format($med, 2));
            if ($why) {
                \DB::run('INSERT INTO market_price_held (crop, price, prev_price, change_pct, source, reason) VALUES (?,?,?,?,?,?)',
                    [$crop, $price, $prev, $pct === null ? null : round($pct, 2), $src, $why]);
                $r['held']++; $r['lines'][] = "$crop: held, $why"; continue;
            }
            self::publish($crop, $price, $prev, $src);
            $r['published']++; $r['lines'][] = "$crop: ₦" . number_format($price, 2);
        }
        return $r;
    }

    public static function publish(string $crop, float $price, ?float $prev, string $source): void
    {
        $chg = $prev === null ? 0.0 : round($price - $prev, 2);
        $trend = $prev === null || abs($chg) <= $prev * 0.02 ? 'stable' : ($chg > 0 ? 'up' : 'down');
        \DB::run('INSERT INTO market_prices (crop, price, change_amt, trend, volume, source) VALUES (?,?,?,?,?,?)',
            [$crop, $price, $chg, $trend, null, mb_substr($source, 0, 120)]);
    }

    /** A held price approved (published now, against the price showing now) or rejected by a staff member. */
    public static function decide(int $id, bool $approve, int $adminId): bool
    {
        $h = \DB::fetch("SELECT * FROM market_price_held WHERE id = ? AND status = 'held'", [$id]);
        if (!$h) return false;
        if ($approve) {
            $last = \DB::fetch('SELECT price FROM market_prices WHERE crop = ? ORDER BY id DESC LIMIT 1', [$h['crop']]);
            self::publish((string)$h['crop'], (float)$h['price'], $last ? (float)$last['price'] : null, (string)$h['source']);
        }
        \DB::run('UPDATE market_price_held SET status = ?, decided_by = ?, decided_at = NOW() WHERE id = ?', [$approve ? 'approved' : 'rejected', $adminId, $id]);
        return true;
    }

    /** The whole run: both sources, then publish or hold. Saves a short summary for the admin page and health checks. */
    public static function run(): array
    {
        $state = json_decode((string)(\DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key = 'market_feed_state'")['setting_value'] ?? ''), true) ?: [];
        $out = ['at' => date('Y-m-d H:i:s'), 'errors' => []];
        $all = [];
        try { $wb = self::fromWorldBank(); $all += $wb; $out['world_bank'] = count($wb); if (!$wb) $out['errors'][] = 'World Bank gave no Nigeria prices'; }
        catch (\Throwable $e) { $out['errors'][] = 'World Bank: ' . $e->getMessage(); }
        $seen = null;
        try { $wfp = self::fromWfp($state['wfp_seen'] ?? null, $seen); foreach ($wfp as $k => $v) if (!isset($all[$k])) $all[$k] = $v; $out['wfp'] = count($wfp); }
        catch (\Throwable $e) { $out['errors'][] = 'WFP: ' . $e->getMessage(); }
        if (!$seen && !preg_grep('/^WFP/', $out['errors'])) $out['errors'][] = 'WFP did not answer';
        $res = $all ? self::apply($all) : ['published' => 0, 'held' => 0, 'unchanged' => 0, 'kept_manual' => 0, 'lines' => []];
        $out += $res;
        $save = ['wfp_seen' => $seen ?: ($state['wfp_seen'] ?? null), 'ok_at' => !empty($wb) ? $out['at'] : ($state['ok_at'] ?? null), 'last' => array_merge($out, ['lines' => array_slice($res['lines'], 0, 40)])];
        \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)',
            ['market_feed_state', json_encode($save, JSON_UNESCAPED_UNICODE)]);
        return $out;
    }

    /**
     * v15.28: is a price too old to show as current? A staff price: after 7 days. An imported one is a monthly figure
     * that stays right until the next month is out, so it goes by its month: about 100 days from that month's 1st.
     */
    public static function isStale(?string $source, ?string $recordedAt, ?int $now = null): bool
    {
        $now = $now ?? time();
        if (preg_match('/^(?:World Bank|WFP) .*?· (\w{3} \d{4}) ·/u', (string)$source, $m) && ($t = strtotime('1 ' . $m[1]))) return $now - $t > 100 * 86400;
        $t = strtotime((string)$recordedAt);
        return !$t || $now - $t > 7 * 86400;
    }

    /** When the World Bank last answered (a price that didn't change was still checked), or null. */
    public static function lastChecked(): ?int
    {
        try {
            $s = json_decode((string)(\DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key = 'market_feed_state'")['setting_value'] ?? ''), true);
            $at = $s['ok_at'] ?? (!empty($s['last']['world_bank']) ? $s['last']['at'] : null);
            return $at ? (strtotime((string)$at) ?: null) : null;
        } catch (\Throwable $e) { return null; }
    }

    public static function lastRun(): ?array
    {
        try {
            $s = json_decode((string)(\DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key = 'market_feed_state'")['setting_value'] ?? ''), true);
            return is_array($s) ? ($s['last'] ?? null) : null;
        } catch (\Throwable $e) { return null; }
    }
}
