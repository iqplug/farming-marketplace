<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Export Services — IQP Farms Ltd</title>
<meta name="description" content="IQP Farms export services help sellers prepare products, obtain certificates, and manage global shipping for agricultural exports."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:960px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Export Services</h1>
  <p>IQP Farms supports exporters with compliance checks, certification guidance, packaging recommendations, and logistics coordination.</p>
  <h2 style="margin-top:28px;color:#a7f3d0">Services for exporters</h2>
  <ul style="margin-left:18px;color:#c7f9d1">
    <li>Quality assurance and export readiness reviews.</li>
    <li>Assistance with documentation, customs, and shipping.</li>
    <li>Access to buyers seeking verified African farm products.</li>
  </ul>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

