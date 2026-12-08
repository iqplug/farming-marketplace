<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Privacy Policy — IQP Farms</title>
<meta name="description" content="IQP Farms Privacy Policy explains how we collect and protect buyer and seller information on our agricultural marketplace platform."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:900px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Privacy Policy</h1>
  <p>IQP Farms is committed to protecting your personal information. We collect only what is needed to support marketplace operations, buyer-seller communication, order management, and platform security.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Information we collect</h2>
  <ul style="color:#c7f9d1;margin-left:18px">
    <li>User profile details including name, email, phone, and business information.</li>
    <li>Order and transaction history to facilitate payments, shipping, and support.</li>
    <li>Usage data to improve product recommendations and site performance.</li>
  </ul>
  <h2 style="margin-top:24px;color:#a7f3d0">How we use data</h2>
  <p>We use data to power marketplace matching, handle customer support, prevent fraud, and provide a secure trading environment for farms, buyers, and logistics partners.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Your rights</h2>
  <p>You may request access, correction, or deletion of your personal data by contacting our support team through the contact page.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Text messages (SMS)</h2>
  <p>If you give us a mobile number, we text you only about your account and orders: codes to confirm your number or sign in, order and payment confirmations, payout notices, and delivery handover codes. We do not send marketing texts. How often depends on what you do on the site, usually a few texts per order. Message and data rates may apply. Reply STOP to any text to stop them and HELP for help, or email admin@iqpbox.com and we will stop. Your mobile number and your agreement to receive texts are never sold, rented or shared with third parties or affiliates for their marketing. We pass your number only to the text provider (such as Twilio, Termii or Africa's Talking) to deliver our own messages. Gift recipients' numbers are used once, to text the handover code.</p>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

