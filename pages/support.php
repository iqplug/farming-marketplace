<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Support — IQP Farms Limited</title>
<meta name="description" content="IQP Farms Ltd support center for buyers, sellers, logistics, and export inquiries on the agricultural marketplace."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:960px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Support</h1>
  <p>IQP Farms Ltd support is here for buyers, sellers, and exporters who need help with registration, order processing, logistics, or platform features.</p>
  <h2 style="margin-top:28px;color:#a7f3d0">How to reach us</h2>
  <ul style="margin-left:18px;color:#c7f9d1">
    <li>Email our support desk at servies@iqpbox.com</li>
    <li>Use our contact page for fast inquiry routing.</li>
    <li>Refer to the FAQ for quick answers on buying and selling.</li>
  </ul>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

