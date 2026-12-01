<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';
?>
<!doctype html>
<html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Marketplace — IQP Farms</title>
<meta name="description" content="IQP Farms Marketplace overview of trading, pricing, logistics and buyer-seller services for African agriculture."/>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>
<?php
$vendorCount = \DB::fetch('SELECT COUNT(*) AS n FROM users WHERE role IN ("farmer","wholesaler") AND status="active"')['n'] ?? 0;
$listingCount = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status="active"')['n'] ?? 0;
$reviewCount = \DB::fetch('SELECT COUNT(*) AS n FROM reviews')['n'] ?? 0;
$openRfqs = \DB::fetch('SELECT COUNT(*) AS n FROM rfqs WHERE status="open" AND (expires_at IS NULL OR expires_at >= NOW())')['n'] ?? 0;
$topSeller = \DB::fetch('SELECT u.name, ROUND(AVG(p.rating),1) AS avg_rating FROM products p JOIN users u ON u.id=p.seller_id WHERE p.status="active" GROUP BY u.id ORDER BY avg_rating DESC LIMIT 1');
$savedCount = isLoggedIn() && dbTableExists('saved_suppliers')
    ? (\DB::fetch('SELECT COUNT(*) AS n FROM saved_suppliers WHERE user_id=?', [auth()['id']])['n'] ?? 0)
    : 0;
?>
<main style="max-width:960px;margin:40px auto;padding:16px;line-height:1.75;color:#d1fae5">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Marketplace</h1>
  <p>IQP Farms is a modern agricultural marketplace that brings buyers and sellers together with transparent pricing, verified listings, and export-ready sourcing.</p>
  <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px;margin-top:28px;margin-bottom:32px">
    <div style="background:#052e16;border:1px solid #16442d;border-radius:18px;padding:22px">
      <div style="font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">Active Vendors</div>
      <div style="font-size:36px;font-weight:900;color:#22c55e"><?= $vendorCount ?></div>
      <div style="color:#86efac;font-size:12px;margin-top:8px">Trusted farmers & wholesalers live on the platform.</div>
    </div>
    <div style="background:#052e16;border:1px solid #16442d;border-radius:18px;padding:22px">
      <div style="font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">Live Listings</div>
      <div style="font-size:36px;font-weight:900;color:#22c55e"><?= $listingCount ?></div>
      <div style="color:#86efac;font-size:12px;margin-top:8px">Verified product offers across key export crops.</div>
    </div>
    <div style="background:#052e16;border:1px solid #16442d;border-radius:18px;padding:22px">
      <div style="font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">Open RFQs</div>
      <div style="font-size:36px;font-weight:900;color:#22c55e"><?= $openRfqs ?></div>
      <div style="color:#86efac;font-size:12px;margin-top:8px">Buyer requests ready for seller quotes.</div>
    </div>
    <div style="background:#052e16;border:1px solid #16442d;border-radius:18px;padding:22px">
      <div style="font-size:13px;color:#6b7280;text-transform:uppercase;letter-spacing:1px;margin-bottom:10px">Product Reviews</div>
      <div style="font-size:36px;font-weight:900;color:#22c55e"><?= $reviewCount ?></div>
      <div style="color:#86efac;font-size:12px;margin-top:8px">Genuine buyer feedback driving smarter sourcing.</div>
    </div>
  </div>

  <section style="margin-bottom:40px">
    <h2 style="margin-top:28px;color:#a7f3d0">What the marketplace delivers</h2>
    <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(240px,1fr));gap:16px;margin-top:20px">
      <div style="background:#052e16;border:1px solid #0a2914;border-radius:18px;padding:20px">
        <h3 style="font-size:18px;color:#d1fae5;margin-bottom:10px">Verified Sellers</h3>
        <p style="color:#86efac;line-height:1.7">Connect with certified farm partners and wholesalers with export-ready credentials.</p>
      </div>
      <div style="background:#052e16;border:1px solid #0a2914;border-radius:18px;padding:20px">
        <h3 style="font-size:18px;color:#d1fae5;margin-bottom:10px">RFQ & Quotes</h3>
        <p style="color:#86efac;line-height:1.7">Post buyer requests, receive supplier quotes, and negotiate bulk procurement in one workflow.</p>
      </div>
      <div style="background:#052e16;border:1px solid #0a2914;border-radius:18px;padding:20px">
        <h3 style="font-size:18px;color:#d1fae5;margin-bottom:10px">Saved Suppliers</h3>
        <p style="color:#86efac;line-height:1.7">Bookmark trusted suppliers to accelerate future sourcing decisions and manage repeat buys.</p>
      </div>
      <div style="background:#052e16;border:1px solid #0a2914;border-radius:18px;padding:20px">
        <h3 style="font-size:18px;color:#d1fae5;margin-bottom:10px">Product Comparison</h3>
        <p style="color:#86efac;line-height:1.7">Compare product specs, price, stock and seller performance before placing an order.</p>
      </div>
    </div>
  </section>

  <section style="display:grid;grid-template-columns:1fr 1fr;gap:18px;align-items:start;margin-bottom:40px">
    <div style="background:#052e16;border:1px solid #0c2a15;border-radius:18px;padding:24px">
      <h2 style="font-size:22px;color:#d1fae5;margin-bottom:12px">Marketplace analytics</h2>
      <p style="color:#86efac;line-height:1.8">Analyze buyer demand, supplier performance, and frictionless trade across Africa's agricultural supply chain.</p>
      <p style="margin-top:18px;color:#a7f3d0;font-weight:700">Top performing supplier</p>
      <p style="color:#c7f9d1"><?= h($topSeller['name'] ?? 'N/A') ?> — <?= $topSeller['avg_rating'] ? $topSeller['avg_rating'].'⭐' : 'No reviews yet' ?></p>
    </div>
    <div style="background:#052e16;border:1px solid #0c2a15;border-radius:18px;padding:24px">
      <h2 style="font-size:22px;color:#d1fae5;margin-bottom:12px">Start trading faster</h2>
      <div style="display:grid;gap:12px">
        <a href="?tab=shop" class="btn btn-green" style="padding:14px 20px">Browse products</a>
        <a href="?tab=b2b" class="btn btn-outline" style="padding:14px 20px">Post an RFQ</a>
        <a href="?tab=compare" class="btn btn-outline" style="padding:14px 20px">Compare products</a>
        <a href="?tab=savedsuppliers" class="btn btn-outline" style="padding:14px 20px">Saved suppliers</a>
      </div>
    </div>
  </section>
</main>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>

