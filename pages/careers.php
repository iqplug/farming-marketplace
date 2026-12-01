<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Careers — IQP Farms</title>
<meta name="description" content="Explore career opportunities at IQP Farms, a growing agricultural marketplace for African produce and export services."/>
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head>
<body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main id="main" class="page-wrap content-page">
  <h1>Careers</h1>
  <p>Join the IQP Farms team and help build a leading agricultural marketplace for African farmers and international buyers.</p>
  <h2>Open roles</h2>
  <p>We are looking for professionals in marketplace operations, export coordination, customer success, and technology support.</p>
  <p style="margin-top:24px"><a href="/contact.php" class="btn btn-outline">Contact us about roles</a></p>
</main>
<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body>
</html>
