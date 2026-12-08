<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php seoMeta('Terms & Conditions — ' . SITE_NAME, 'IQP Farms Terms & Conditions describe marketplace usage, user obligations, order processing, and dispute handling for buyers and sellers.'); ?>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main style="max-width:900px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Terms & Conditions</h1>
  <p>These terms govern your use of the IQP Farms marketplace. By registering, listing products, or placing orders, you agree to follow our policies, payment terms, and shipping requirements.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Marketplace conduct</h2>
  <p>Buyers and sellers must provide accurate product and business information, comply with export regulations, and respect agreed settlement terms.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Orders and fulfillment</h2>
  <p>Order confirmations, payment milestones, and shipment updates are managed through the platform. Disputes are resolved according to our escrow and buyer protection policies.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Account responsibilities</h2>
  <p>Users are responsible for maintaining secure credentials and ensuring all contact and bank details are correct.</p>
  <h2 style="margin-top:24px;color:#a7f3d0">Text messages (SMS)</h2>
  <p>By adding a mobile number you agree that IQP Farms may text you about your account and orders: sign-in and confirmation codes, order, payment and payout updates, and delivery handover codes. No marketing texts are sent. Message frequency varies with your activity. Message and data rates may apply. Reply STOP to opt out at any time and HELP for help, or contact admin@iqpbox.com. Carriers are not liable for delayed or undelivered messages. See the Privacy Policy for how your number is used.</p>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

