<?php
require_once dirname(__DIR__) . '/config/database.php';
$aiReady = $aiReady ?? (defined('CLAUDE_API_KEY') && CLAUDE_API_KEY !== '');
require dirname(__DIR__) . '/config/helpers.php';
$marketData = [];
if (function_exists('dbTableExists') && dbTableExists('market_prices')) {
    $marketData = \DB::fetchAll(
        'SELECT m1.* FROM market_prices m1
         INNER JOIN (
           SELECT crop, MAX(id) AS mid FROM market_prices GROUP BY crop
         ) m2 ON m1.crop=m2.crop AND m1.id=m2.mid
         ORDER BY m1.crop'
    );
}
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>AI Agent — IQP Farms Ltd</title>
<meta name="description" content="IQP Farms AI Agent provides market intelligence, listing copy generation, and farm strategy guidance for agricultural sellers."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:960px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <div style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap;margin-bottom:14px">
    <div>
      <h1 style="font-size:32px;color:#22c55e;margin-bottom:8px">AI Agent</h1>
      <p style="margin:0;color:#c7f9d1;max-width:760px">Use the IQP Farms AI Agent to generate product descriptions, analyze market trends, and get seller recommendations. Our Claude-powered assistant helps farm businesses communicate their value clearly and professionally.</p>
    </div>
    <span style="font-size:13px;font-weight:700;color:<?= $aiReady ? '#22c55e' : '#f97316' ?>;background:<?= $aiReady ? 'rgba(34,197,94,0.12)' : 'rgba(249,115,22,0.12)' ?>;padding:10px 14px;border-radius:999px;white-space:nowrap">
      <?= $aiReady ? 'AI Online' : 'AI Offline' ?>
    </span>
  </div>
  <div style="display:grid;gap:24px;margin-top:12px">
    <div class="card" style="padding:24px">
      <h2 style="font-size:20px;color:#d1fae5;margin-bottom:12px">Choose a tool</h2>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
        <button class="btn btn-outline" data-ai-action="market_brief" data-target="#ai-output" data-ai-desc="Generate a market brief from recent crop pricing and trends.">Market Intelligence</button>
        <button class="btn btn-outline" data-ai-action="seller_strategy" data-target="#ai-output" data-ai-desc="Get seller strategy advice for improving trust and export readiness.">Seller Strategy</button>
        <button class="btn btn-outline" data-ai-action="generate_listing" data-target="#ai-output" data-ai-desc="Create compelling export-ready listing copy for your farm product.">Listing Copy</button>
        <button class="btn btn-outline" data-ai-action="fertilizer_advice" data-target="#ai-output" data-ai-desc="Receive fertilizer and soil management advice for tropical farms.">Fertilizer Advisor</button>
        <button class="btn btn-outline" data-ai-action="disease_advice" data-target="#ai-output" data-ai-desc="Get plant health and disease prevention tips for common export crops.">Plant Health Advisor</button>
        <button class="btn btn-outline" data-ai-action="harvest_plan" data-target="#ai-output" data-ai-desc="Build a simple harvest and post-harvest readiness checklist.">Harvest Planner</button>
      </div>
      <p style="margin-top:16px;color:#8cdaad;font-size:14px">The AI Agent can help you tailor listings, price crops, manage soil nutrition, and plan harvests for African export markets.</p>
    </div>
    <div class="card" style="padding:24px">
      <h2 style="font-size:20px;color:#d1fae5;margin-bottom:12px">Generate export-ready listing copy</h2>
      <form id="ai-listing-form" style="display:none;gap:10px">
        <?= csrfField() ?>
        <label class="form-label">Product name</label>
        <input class="form-input" name="name" placeholder="Fresh ginger root" value="Fresh Ginger Root"/>
        <label class="form-label">Origin</label>
        <input class="form-input" name="origin" placeholder="Ibadan, Oyo State" value="Ibadan, Oyo State"/>
        <label class="form-label">Unit</label>
        <input class="form-input" name="unit" placeholder="kg" value="kg"/>
        <label class="form-label">MOQ</label>
        <input class="form-input" name="moq" placeholder="1" value="1"/>
        <label class="form-label">Delivery lead time</label>
        <input class="form-input" name="delivery_days" placeholder="7" value="7"/>
        <label class="form-label">Certifications</label>
        <input class="form-input" name="cert" placeholder="e.g. Organic, NAFDAC"/>
        <label class="form-label">Product details</label>
        <textarea class="form-input" name="description" rows="4" placeholder="Describe quality, packaging, destination and benefits.">Premium Nigeria-grown ginger, carefully dried and graded for export-ready buyers.</textarea>
      </form>
      <div id="ai-tool-panel" style="margin-top:20px">
        <div id="ai-tool-name" style="font-size:14px;font-weight:700;color:#d1fae5;margin-bottom:8px">Select a tool to get started.</div>
        <div id="ai-tool-description" style="font-size:13px;color:#6b7280;line-height:1.5;margin-bottom:12px">Pick one of the AI tools above. The listing form will open when you choose Listing Copy.</div>
      </div>
      <div style="background:#04210a;border:1px solid #11331a;padding:18px;border-radius:12px;min-height:140px">
        <pre id="ai-output" style="margin:0;color:#c7f9d1;white-space:pre-wrap;word-break:break-word;min-height:100px">AI output will appear here.</pre>
      </div>
    </div>
  </div>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
<script type="application/json" id="iqp-market-data"><?= json_encode($marketData, JSON_HEX_TAG|JSON_HEX_APOS|JSON_HEX_AMP|JSON_HEX_QUOT) ?></script>
<script src="/assets/js/ai.js"></script>
</body></html>
