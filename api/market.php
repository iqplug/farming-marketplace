<?php
// IQP FARMS — Market prices API (real admin-entered data only)
require_once dirname(__DIR__) . '/config/helpers.php';
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: https://iqpbox.com');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(200); exit; }

$action = $_GET['action'] ?? 'latest';

if ($action === 'latest') {
    try {
        // Latest row per crop from the real market_prices table
        $rows = \DB::fetchAll(
            'SELECT m1.crop, m1.price, m1.change_amt, m1.trend, m1.volume, m1.recorded_at, m1.source
             FROM market_prices m1
             INNER JOIN (SELECT crop, MAX(id) AS mid FROM market_prices GROUP BY crop) m2
               ON m1.crop = m2.crop AND m1.id = m2.mid
             ORDER BY m1.crop ASC'
        );
        $out = [];
        $newest = null;
        $iqpNow = \IqpBox\Services\MarketPriceFeed::listingMedians(array_column($rows, 'crop'));   // v15.26
        foreach ($rows as $r) {
            $ts = strtotime($r['recorded_at']);
            if ($newest === null || $ts > $newest) { $newest = $ts; }
            $out[] = [
                'crop'      => $r['crop'],
                'price'     => (float)$r['price'],
                'change'    => (float)$r['change_amt'],
                'trend'     => $r['trend'],
                'volume'    => $r['volume'],
                'recorded_at' => $r['recorded_at'],
                'age_hours' => $ts ? round((time() - $ts) / 3600, 1) : null,
                'source'    => $r['source'] ?? null,                       // where the admin got this price
                'stale'     => \IqpBox\Services\MarketPriceFeed::isStale($r['source'] ?? null, $r['recorded_at']),   // v15.28: by month for imports
                'per'       => \IqpBox\Services\MarketPriceFeed::per((string)$r['crop']),   // kg, crate or litre
                'iqp_now'   => $iqpNow[$r['crop']] ?? null,                 // median of 3+ live IQP listings by the kg
            ];
        }
        // v15.28: a monthly price that hasn't changed is still current; what counts is when it was last checked
        $checked = \IqpBox\Services\MarketPriceFeed::lastChecked();
        if ($out && $checked && $checked > $newest) { $newest = $checked; }
        $ageHours = $newest ? (time() - $newest) / 3600 : null;
        $current = array_filter($out, fn($r) => !$r['stale']);
        echo json_encode([
            'success'   => true,
            'data'      => $out,
            'count'     => count($out),
            'newest_at' => $newest ? date('c', $newest) : null,
            'fresh'     => $current && $ageHours !== null && $ageHours < 30,   // checked in the last day (the job runs daily)
            'stale'     => $out && !$current,     // every price is too old
            'source'    => 'per price',   // v15.27: each row names its own source (World Bank, WFP or IQP staff)
        ]);
    } catch (\Throwable $e) {
        error_log('market api: ' . $e->getMessage());
        echo json_encode(['success' => false, 'data' => [], 'message' => 'Market data unavailable.']);
    }
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Unknown action.']);
