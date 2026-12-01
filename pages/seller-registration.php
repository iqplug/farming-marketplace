<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Seller Registration — IQP Farms</title>
<meta name="description" content="Register as a seller on IQP Farms to list farm products, access export services, and connect with global buyers."/>
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head>
<body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main id="main" class="page-wrap content-page">
  <h1>Seller Registration</h1>
  <p>Join IQP Farms as a seller and start listing verified agricultural products to reach new buyers in export markets.</p>
  <h2>Why register?</h2>
  <ul>
    <li>Access a trusted marketplace with buyer protection and escrow support.</li>
    <li>Use AI tools to optimize listings and product descriptions.</li>
    <li>Get export readiness guidance and logistics help.</li>
  </ul>
  <p style="margin-top:24px"><a href="/index.html?tab=register" class="btn btn-green">Create seller account</a></p>
</main>
<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body>
</html>
