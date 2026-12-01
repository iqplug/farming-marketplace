<?php
// ============================================================
// IQP FARMS — AI Helpers (Claude integration)
// ============================================================
require_once dirname(__DIR__, 2) . '/config/helpers.php';
require_once dirname(__DIR__, 2) . '/config/database.php';

if (!defined('CLAUDE_API_KEY')) {
    define('CLAUDE_API_KEY', getenv('ANTHROPIC_API_KEY') ?: getenv('CLAUDE_API') ?: '');
}

define('CLAUDE_API_URL', 'https://api.anthropic.com/v1/messages');
define('CLAUDE_MODEL', 'claude-sonnet-4-6');

/** Read a persisted admin setting (app_settings table), cached per-request. */
function appSetting(string $key, string $default = ''): string {
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            if (function_exists('dbTableExists') && dbTableExists('app_settings')) {
                foreach (\DB::fetchAll('SELECT setting_key,setting_value FROM app_settings') as $r) {
                    $cache[$r['setting_key']] = $r['setting_value'];
                }
            }
        } catch (\Throwable) { $cache = []; }
    }
    $v = $cache[$key] ?? '';
    return ($v === '' ? $default : (string)$v);
}
function aiModel(): string      { return appSetting('ai_model', CLAUDE_MODEL); }
function aiMaxTokens(int $d=900): int { $v=(int)appSetting('ai_max_tokens', (string)$d); return $v>0 ? min($v,4000) : $d; }
function aiTemperature(): float { $v=(float)appSetting('ai_temperature','0.7'); return ($v>=0 && $v<=1) ? $v : 0.7; }

function isClaudeConfigured(): bool {
    return CLAUDE_API_KEY !== '' && extension_loaded('curl');
}

function claudeRequest(string $prompt, int $maxTokens = 450): ?string {
    if (!isClaudeConfigured()) {
        error_log('Claude request unavailable: missing API key or curl extension.');
        return null;
    }

    $payload = json_encode([
        'model' => aiModel(),
        'max_tokens' => $maxTokens,
        'temperature' => aiTemperature(),
        'messages' => [
            [
                'role' => 'user',
                'content' => $prompt,
            ],
        ],
    ], JSON_UNESCAPED_UNICODE);

    $ch = curl_init(CLAUDE_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-api-key: ' . CLAUDE_API_KEY,
            'anthropic-version: 2023-06-01',
        ],
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);

    $result = curl_exec($ch);
    if ($result === false) {
        error_log('Claude request failed: ' . curl_error($ch));
        curl_close($ch);
        return null;
    }
    curl_close($ch);

    $data = json_decode($result, true);
    if (!is_array($data)) {
        error_log('Claude request returned invalid JSON: ' . $result);
        return null;
    }

    if (!empty($data['content']) && is_array($data['content'])) {
        $text = '';
        foreach ($data['content'] as $part) {
            if (is_array($part) && ($part['type'] ?? '') === 'text') {
                $text .= $part['text'] ?? '';
            }
        }
        if ($text !== '') {
            return $text;
        }
    }

    return $data['completion'] ?? $data['text'] ?? null;
}


function claudeChatRequest(array $messages, string $system = '', int $maxTokens = 900): ?string {
    if (!isClaudeConfigured()) {
        error_log('Claude chat unavailable: missing API key or curl extension.');
        return null;
    }
    // Enforce strict user/assistant alternation starting with user; keep last 12.
    $clean = [];
    foreach ($messages as $m) {
        $role = ($m['role'] ?? '') === 'assistant' ? 'assistant' : 'user';
        $content = trim((string)($m['content'] ?? ''));
        if ($content === '') { continue; }
        if (!$clean && $role !== 'user') { continue; }
        if ($clean && $clean[count($clean)-1]['role'] === $role) {
            $clean[count($clean)-1]['content'] .= "\n\n" . $content;
            continue;
        }
        $clean[] = ['role' => $role, 'content' => $content];
    }
    $clean = array_slice($clean, -12);
    if (!$clean || $clean[count($clean)-1]['role'] !== 'user') { return null; }

    $payload = ['model' => aiModel(), 'max_tokens' => $maxTokens, 'temperature' => aiTemperature(), 'messages' => $clean];
    if ($system !== '') { $payload['system'] = $system; }

    $ch = curl_init(CLAUDE_API_URL);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'x-api-key: ' . CLAUDE_API_KEY, 'anthropic-version: 2023-06-01'],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $result = curl_exec($ch);
    if ($result === false) { error_log('Claude chat failed: ' . curl_error($ch)); curl_close($ch); return null; }
    curl_close($ch);
    $data = json_decode($result, true);
    if (!is_array($data)) { return null; }
    $text = '';
    foreach (($data['content'] ?? []) as $part) {
        if (is_array($part) && ($part['type'] ?? '') === 'text') { $text .= $part['text'] ?? ''; }
    }
    return $text !== '' ? $text : null;
}

function aiJsonResponse(array $payload): void {
    header('Content-Type: application/json');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function aiGenerateListingCopy(array $fields): ?string {
    $name = $fields['name'] ?? '';
    $origin = $fields['origin'] ?? '';
    $unit = $fields['unit'] ?? 'kg';
    $moq = $fields['moq'] ?? 1;
    $delivery = $fields['delivery_days'] ?? 7;
    $cert = $fields['cert'] ?? '';
    $desc = $fields['description'] ?? '';

    $prompt = "You are a marketplace copywriter for agricultural exports. Generate an export-ready product listing description for the following crop: \n" .
        "Name: {$name}\n" .
        "Origin: {$origin}\n" .
        "Unit: {$unit}\n" .
        "Minimum order quantity: {$moq}\n" .
        "Delivery lead time: {$delivery} days\n" .
        "Certifications: {$cert}\n" .
        "Existing notes: {$desc}\n\n" .
        "Write a short, compelling description that highlights quality, traceability, buyer benefits, and export readiness. Do not use emojis.";

    return claudeRequest($prompt);
}

function getLatestMarketData(): array {
    if (!function_exists('dbTableExists') || !dbTableExists('market_prices')) {
        return [];
    }
    return \DB::fetchAll(
        'SELECT m1.* FROM market_prices m1
         INNER JOIN (
           SELECT crop, MAX(id) AS mid FROM market_prices GROUP BY crop
         ) m2 ON m1.crop=m2.crop AND m1.id=m2.mid
         ORDER BY m1.crop'
    );
}

function aiGenerateMarketBrief(array $marketData, array $user = []): ?string {
    if (empty($marketData)) {
        $marketData = getLatestMarketData();
    }

    if (empty($marketData)) {
        return 'No market price data is available at this time. Please check back later.';
    }

    $marketLines = [];
    foreach ($marketData as $row) {
        $marketLines[] = sprintf(
            '%s: ₦%s, trend %s, change ₦%s, volume %s',
            $row['crop'],
            number_format((float)$row['price'], 2),
            $row['trend'],
            number_format((float)$row['change_amt'], 2),
            $row['volume'] ?: 'unknown'
        );
    }
    $market = implode("\n", $marketLines);
    $role = $user['role'] ?? 'seller';
    $name = $user['name'] ?? 'Farmer';

    $prompt = "You are an expert African agricultural marketplace strategist. \n\n" .
        "Seller name: {$name}\n" .
        "Seller role: {$role}\n" .
        "Market data:\n{$market}\n\n" .
        "Provide a concise action plan for this seller to win more buyers, improve pricing, and differentiate their tropical farm products on a global marketplace. Include 3 smart recommendations, avoid emojis, and keep the tone professional and local-market aware.";

    return claudeRequest($prompt);
}

function aiGenerateSellerStrategy(array $user = []): ?string {
    $name = $user['name'] ?? 'Seller';
    $role = $user['role'] ?? 'farmer';
    $prompt = "You are an AI farm marketplace coach. The seller is {$name}, role {$role}, and they want to stand out from agricultural competitors on a global marketplace. " .
        "List 5 practical ways they can differentiate their farm products, improve buyer trust, and win long-term orders. Mention value-added quality, certifications, packaging, delivery reliability, and pricing strategy. Keep it concise and actionable.";

    return claudeRequest($prompt);
}

function aiGenerateFertilizerAdvice(array $user = []): ?string {
    $name = $user['name'] ?? 'Farmer';
    $role = $user['role'] ?? 'farmer';
    $prompt = "You are an agricultural nutrition advisor for tropical farms in West Africa. " .
        "Provide 4 practical fertilizer and soil management recommendations that are suitable for smallholder growers selling export-ready crops. " .
        "Mention organic options, nutrient balance, timing, and how to present these benefits to buyers. Keep the guidance concise and action-oriented.";

    return claudeRequest($prompt);
}

function aiGenerateDiseaseAdvisor(array $user = []): ?string {
    $prompt = "You are a plant health specialist for African commodities. " .
        "List 5 key disease prevention and early detection strategies for farmers growing ginger, cassava, maize, or other tropical export crops. " .
        "Include advice on scouting, hygiene, resistant varieties, and post-harvest quality protection. Keep the response practical and free of emojis.";

    return claudeRequest($prompt);
}

function aiGenerateHarvestPlan(array $user = []): ?string {
    $prompt = "You are a harvest planning consultant for tropical farm exports. " .
        "Provide a simple harvest and post-harvest preparation checklist for a farmer who needs to deliver fresh or dried produce to a buyer. " .
        "Cover timing, sorting, packaging, storage, and logistics readiness. Keep the plan clear and easy to follow.";

    return claudeRequest($prompt);
}

// If this file is requested directly, render a simple AI tools page with header chrome
if (php_sapi_name() !== 'cli' && basename($_SERVER['SCRIPT_NAME']) === basename(__FILE__)):
    require dirname(__DIR__, 2) . '/config/helpers.php';
?>
<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>AI Tools — IQP Farms</title>
   <link rel="stylesheet" href="assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('assets/css/main.min.css') ?>" /> 
</head>
<body>
<?php include __DIR__ . '/partials/header.php'; ?>
<main style="max-width:980px;margin:40px auto;padding:16px">
    <h2 style="color:#d1fae5">AI Marketplace Tools</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;margin-top:12px">
        <button class="btn btn-outline" data-ai-action="market_brief" data-target="#ai-output">AI Market Insights</button>
        <button class="btn btn-outline" data-ai-action="seller_strategy" data-target="#ai-output">AI Seller Assistant</button>
        <button class="btn btn-outline" data-ai-action="generate_listing" data-target="#ai-output">Product Description</button>
        <button class="btn btn-outline" data-ai-action="fertilizer_advice" data-target="#ai-output">Fertilizer Advisor</button>
        <button class="btn btn-outline" data-ai-action="disease_advice" data-target="#ai-output">Plant Health Advisor</button>
        <button class="btn btn-outline" data-ai-action="harvest_plan" data-target="#ai-output">Harvest Planner</button>
    </div>
    <div style="margin-top:16px">
        <form id="ai-listing-form" style="display:none">
            <?= csrfField() ?>
            <input name="name" value="Sample Product" />
            <input name="origin" value="Ibadan" />
            <input name="unit" value="kg" />
            <input name="moq" value="1" />
            <input name="delivery_days" value="7" />
            <input name="cert" value="NAFDAC" />
            <textarea name="description">Good quality product</textarea>
        </form>
        <pre id="ai-output" style="background:#04210a;border:1px solid #11331a;padding:12px;color:#c7f9d1;min-height:80px"></pre>
    </div>
</main>
<?php include __DIR__ . '/partials/floating_icons.php'; ?>
<script src="assets/js/ai.js"></script>
</body>
</html>
<?php
    exit;
endif;