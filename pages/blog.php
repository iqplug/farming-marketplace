<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<?php seoMeta('Blog — ' . SITE_NAME, 'IQP Farms Blog features agriculture market trends, export strategies, success stories, and farm business intelligence for African growers.'); ?>
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head>
<body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<main id="main" class="page-wrap content-page">
  <h1>IQP Farms Blog</h1>
  <p>Discover agriculture market insights, export preparation guides, and success stories from the IQP Farms community.</p>
  <article>
    <h2>How to prepare export-ready farm products</h2>
    <p>Learn about certification, quality checks, packaging, and logistics that keep your products export-ready and trusted by international buyers.</p>
  </article>
  <article>
    <h2>Buyer protection in agricultural marketplaces</h2>
    <p>Understand how IQP Farms safeguards buyers through transparent listings, escrow workflows, and dispute support.</p>
  </article>
  <p style="margin-top:24px"><a href="/index.html" class="btn btn-green">Open marketplace</a></p>
</main>
<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body>
</html>
