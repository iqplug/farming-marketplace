<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Buyer Registration — IQP Farms</title>
<meta name="description" content="Register as a buyer on IQP Farms to source agricultural products, submit purchase requests, and access verified exporters."/>
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head>
<body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main id="main" class="page-wrap content-page">
  <h1>Buyer Registration</h1>
  <p>Register as a buyer to access verified agricultural listings, request quotes, and secure orders with global shipment support.</p>
  <h2>Benefits for buyers</h2>
  <ul>
    <li>Find verified farm suppliers and export-ready products.</li>
    <li>Use secure order workflows and dispute safeguards.</li>
    <li>Receive curated product recommendations from our marketplace.</li>
  </ul>
  <p style="margin-top:24px"><a href="/index.html?tab=register" class="btn btn-green">Create buyer account</a></p>
</main>
<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body>
</html>
