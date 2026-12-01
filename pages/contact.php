<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Contact — IQP Farms</title>
<meta name="description" content="Contact IQP Farms for buyer support, seller onboarding, export services, and order assistance in our agricultural marketplace."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:900px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Contact IQP Farms</h1>
  <p>Need assistance with orders, seller registration, export documentation, or technical support? Our team is ready to help.</p>
  <ul style="margin-left:18px;color:#c7f9d1">
    <li><strong>Email:</strong> support@iqpfarms.example</li>
    <li><strong>WhatsApp:</strong> +234 800 123 4567</li>
    <li><strong>Office:</strong> Ibadan, Oyo State, Nigeria</li>
    <li><strong>Support hours:</strong> Mon–Fri, 08:00–18:00 WAT</li>
  </ul>
  <p>For urgent buyer or seller issues, please use the support page for faster ticket routing.</p>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

