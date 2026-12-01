<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Categories — IQP Farms Limited</title>
<meta name="description" content="Shop agricultural categories by crop, product type, and export readiness on the IQP Farms Marketplae Platform."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:960px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Categories</h1>
  <p>Discover product categories tailored for buyers looking to source from Africa's richest farming regions. Our categories help you find crops by origin, commodity, and export specifications.</p>
  <h2 style="margin-top:28px;color:#a7f3d0">Featured categories</h2>
  <ul style="margin-left:18px;color:#c7f9d1">
    <li>Cocoa, Cassava and spices</li>
    <li>Grains, legumes and Plantain</li>
    <li>Fresh fruit, vegetables and tubers</li>
    <li>Processed commodities and value-added goods</li>
  </ul>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

