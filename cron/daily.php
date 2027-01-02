<?php
// ============================================================
// IQP FARMS — Market maintenance cron (Option A: real data only)
// This DOES NOT generate prices. Prices come ONLY from real admin
// entry in the Market Prices panel. This cron just prunes old rows
// and recomputes IQPScores.
//   cPanel cron:  0 3 * * *  php /home/<cpanel-user>/public_html/cron/daily.php
// ============================================================
if (php_sapi_name() !== 'cli' && ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1') {
    http_response_code(403); exit('Forbidden');
}
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/config/helpers.php'; // dbTableExists(), notifyAdmin() used by the reconciliation step below

// ── Prune market_prices older than 90 days (keeps history light; v15.28: never a crop's newest price) ──
try {
    \DB::run(
        'DELETE mp FROM market_prices mp
         INNER JOIN (SELECT id FROM market_prices WHERE recorded_at < DATE_SUB(NOW(), INTERVAL 90 DAY)) old
         ON mp.id = old.id
         LEFT JOIN (SELECT MAX(id) AS id FROM market_prices GROUP BY crop) newest ON newest.id = mp.id
         WHERE newest.id IS NULL'
    );
    echo "[" . date('Y-m-d H:i:s') . "] Old market rows pruned.\n";
} catch (\Throwable $e) { error_log('cron prune: ' . $e->getMessage()); }

// ── Recompute IQPScores for all sellers ──
try {
    require_once dirname(__DIR__) . '/app/Services/IqpScoreService.php';
    $n = 0;
    $sellers = \DB::fetchAll(
        "SELECT DISTINCT u.id FROM users u
         WHERE u.status IN ('active','Active')
           AND (u.role IN ('farmer','wholesaler','seller','superadmin')
                OR u.id IN (SELECT DISTINCT seller_id FROM products WHERE seller_id IS NOT NULL))"
    );
    foreach ($sellers as $s) { \IqpBox\Services\IqpScoreService::computeFor((int)$s['id']); $n++; }
    echo "[" . date('Y-m-d H:i:s') . "] IQPScore recomputed for {$n} sellers.\n";
} catch (\Throwable $e) { error_log('cron iqpscore: ' . $e->getMessage()); }

// ── v15.7 IQP Rider: licence expiry reminders (30 and 7 days before, and on the day) ──
try { $n = \IqpBox\Services\RiderExtrasService::licenceReminders(); if ($n) echo "[" . date('Y-m-d H:i:s') . "] Rider licence reminders sent: {$n}.\n"; }
catch (\Throwable $e) { error_log('cron rider licence: ' . $e->getMessage()); }

// ── v15.5 Farm World: refresh live OpenStreetMap building detail for up to 3 cities a day (missing or 30+ days old) ──
try {
    foreach (\IqpBox\Services\OsmDetailService::stale(3) as $slug) {
        $ok = \IqpBox\Services\OsmDetailService::refresh($slug);
        echo "[" . date('Y-m-d H:i:s') . "] Farm World map detail for {$slug}: " . ($ok ? 'updated' : 'not available now') . ".\n";
        sleep(10);   // be gentle with the public Overpass service
    }
} catch (\Throwable $e) { error_log('cron osm detail: ' . $e->getMessage()); }

echo "[" . date('Y-m-d H:i:s') . "] Done. No prices were auto-generated (real data only).\n";

// ── NIGHTLY LEDGER RECONCILIATION (0-drift) ──
try {
    if (dbTableExists('wallet_ledger') && dbTableExists('escrow_wallets')) {
        $drift = \DB::fetchAll(
            "SELECT e.order_id, ROUND(e.amount_held * 100) AS held_kobo,
                    COALESCE((SELECT SUM(CASE l.entry_type WHEN 'HOLD' THEN l.amount_kobo ELSE -l.amount_kobo END)
                              FROM wallet_ledger l WHERE l.order_id = e.order_id AND l.seller_id <=> e.seller_id), 0) AS ledger_kobo
             FROM escrow_wallets e HAVING held_kobo <> ledger_kobo");
        if ($drift) {
            $msg = 'LEDGER DRIFT on ' . count($drift) . ' order(s): ' . implode(', ', array_map(fn($d) => '#' . $d['order_id'], array_slice($drift, 0, 8)));
            error_log('[RECONCILIATION] ' . $msg);
            if (function_exists('notifyAdmin')) { notifyAdmin('⚠️ Escrow reconciliation drift', $msg); }
        } else { error_log('[RECONCILIATION] OK — 0 drift'); }
    }
} catch (\Throwable $e) { error_log('[RECONCILIATION] error: ' . $e->getMessage()); }

// Stage 1: drop rate-limit counters older than a day
try { \DB::run('DELETE FROM rate_limits WHERE window_start < ?', [time() - 86400]); } catch (\Throwable $e) { error_log('rate_limits purge: ' . $e->getMessage()); }

// v14: AI assistant conversations are kept 90 days, action cards 180 days; cards left unanswered for an hour expire.
try {
    if (dbTableExists('ai_conversations')) {
        $n = \IqpBox\Services\AiAgentService::prune();
        \DB::run("UPDATE ai_actions SET status='expired', decided_at=NOW() WHERE status='proposed' AND created_at < NOW() - INTERVAL 1 HOUR");
        echo "[" . date('Y-m-d H:i:s') . "] AI conversations removed (older than 90 days): {$n}\n";
    }
} catch (\Throwable $e) { error_log('cron ai prune: ' . $e->getMessage()); }

// v15.26: market prices from the World Bank and WFP (publishes, or holds what looks wrong for Admin → Market Prices)
try {
    if (dbTableExists('market_price_held')) {
        $mf = \IqpBox\Services\MarketPriceFeed::run();
        \IqpBox\Repositories\MarketReadRepository::bustCache();
        echo "[" . date('Y-m-d H:i:s') . "] Market prices: {$mf['published']} published, {$mf['held']} held, {$mf['unchanged']} unchanged"
           . ($mf['errors'] ? ' (' . implode('; ', $mf['errors']) . ')' : '') . "\n";
        if (!empty($mf['held']) && function_exists('notifyAdmin')) notifyAdmin('Market prices waiting for you', "{$mf['held']} imported price(s) moved a lot. Check them in Admin → Market Prices.");
    }
} catch (\Throwable $e) { error_log('cron market feed: ' . $e->getMessage()); }

// v15.32: tell Bing and the search engines that use it about new and changed pages
try {
    $in = \IqpBox\Services\IndexNowService::run(SITE_URL);
    echo "[" . date('Y-m-d H:i:s') . "] IndexNow: {$in['sent']} page(s) sent, answer {$in['status']}\n";
} catch (\Throwable $e) { error_log('cron indexnow: ' . $e->getMessage()); }

cronMark('daily');
