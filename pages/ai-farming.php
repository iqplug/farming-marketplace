<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/app/Support/ai_helpers.php';
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>AI Farming Assistant — IQP Farms Ltd</title>
<meta name="description" content="AI Farming Assistant on IQP Farms delivers farm-level insights, product strategy, and export planning advice for agricultural sellers."/>
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>">
</head>
<body>

<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>

<main style="max-width:960px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">

<h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">
AI Farming Assistant
</h1>

<p>
The AI Farming Assistant helps African producers optimize listings,
understand marketplace demand, and prepare farm products for global buyers.
</p>

<h2 style="margin-top:28px;color:#a7f3d0">
Assistant Capabilities
</h2>

<ul style="margin-left:18px;color:#c7f9d1">
<li>Product copy generation for exports and quality communication.</li>
<li>Market trend analysis for pricing and product positioning.</li>
<li>Actionable seller advice tailored to farm business growth.</li>
<li>Soil nutrition and fertilizer planning for tropical crops.</li>
<li>Harvest readiness and post-harvest handling recommendations.</li>
</ul>

<a href="ai.php"
   class="btn btn-green"
   style="margin-top:22px;display:inline-block;padding:14px 24px">
   Open AI Agent
</a>

</main>

<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>

</body>
</html>