<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>FAQ — IQP Farms</title>
<meta name="description" content="FAQ for IQP Farms Marketplace: how to buy, sell, export, register, and get support."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:900px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Frequently Asked Questions</h1>
  <section>
    <h2 style="margin-top:24px;color:#a7f3d0">How do I register as a seller?</h2>
    <p>Visit the Seller Registration page, complete your profile, and submit product listings. We verify sellers for quality and export compliance.</p>
  </section>
  <section>
    <h2 style="margin-top:24px;color:#a7f3d0">How do buyers place orders?</h2>
    <p>Browse Products or Categories, select a listing, and proceed through our secure checkout process. Orders are tracked with invoice and shipment updates.</p>
  </section>
  <section>
    <h2 style="margin-top:24px;color:#a7f3d0">What support is available?</h2>
    <p>Our Support page explains customer service hours, export help, and dispute resolution for buyers and sellers.</p>
  </section>
  <section>
    <h2 style="margin-top:24px;color:#a7f3d0">How do I use AI Farming Assistant?</h2>
    <p>The AI Farming Assistant page explains how to generate product descriptions, market insights, and seller strategies with our Claude-powered tools.</p>
  </section>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

