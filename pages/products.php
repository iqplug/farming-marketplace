<?php
require dirname(__DIR__) . '/config/helpers.php';
require_once dirname(__DIR__) . '/config/database.php';

use IqpBox\Repositories\ProductRepository;
use IqpBox\Repositories\WishlistRepository;

$user = isLoggedIn() ? auth() : null;
$wishlistIds = [];
if ($user && dbTableExists('wishlist')) {
    $wishlistIds = (new WishlistRepository())->productIdsForUser((int)$user['id']);
}

$productId = (int)($_GET['p'] ?? 0);
$viewProduct = null;
$listing = [];

$repo = new ProductRepository();
$catalogUnavailable = false;
if ($productId > 0) {
    try {
        $viewProduct = $repo->findDetail($productId);
    } catch (Throwable $e) {
        $viewProduct = null;
        $catalogUnavailable = true;
    }
    if (!$viewProduct) {
        flash('error', $catalogUnavailable ? 'The product catalog is temporarily unavailable.' : 'Product not found.');
        redirect('/products.php');
    }
} else {
    $search = trim((string)($_GET['q'] ?? ''));
    try {
        $listing = $repo->listActive(120, $search !== '' ? $search : null);
    } catch (Throwable $e) {
        $listing = [];
        $catalogUnavailable = true;
    }
}
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<?php seoMeta('Products — ' . SITE_NAME, 'Browse product categories, fresh market listings, and certified farm produce on the IQP Farms marketplace.'); ?>
<link rel="stylesheet" href="/assets/css/slider.css" />
<link rel="stylesheet" href="<?= asset_url('/assets/css/main.min.css') ?>" />
</head><body>
<?php include dirname(__DIR__) . '/partials/header.php'; ?>
<?php include dirname(__DIR__) . '/partials/flash.php'; ?>

<?php if ($viewProduct): ?>
<?php
  $p = $viewProduct;
  $certs = !empty($p['cert']) ? explode(',', (string)$p['cert']) : [];
  $inWish = in_array((int)$p['id'], $wishlistIds, true);
  $emoji = $p['image'] ?? '🌿';
  if (strlen((string)$emoji) > 4) { $emoji = '🌿'; }
?>
<div style="max-width:1100px;margin:24px auto;padding:0 16px">
<div style="display:grid;grid-template-columns:1fr 1fr;gap:32px;align-items:start" class="prod-detail">
  <div class="card" style="display:flex;align-items:center;justify-content:center;min-height:320px;font-size:120px">
    <?= h($emoji) ?>
  </div>
  <div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:12px">
      <?php foreach ($certs as $c): ?>
        <span class="tag tag-green"><?= h(trim($c)) ?></span>
      <?php endforeach; ?>
      <?php if (!empty($p['badge'])): ?><span style="background:#f59e0b;color:#000;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:800"><?= h($p['badge']) ?></span><?php endif; ?>
    </div>
    <h1 style="font-size:26px;font-weight:900;color:#f0fdf4;margin-bottom:8px"><?= h($p['name']) ?></h1>
    <div style="margin-bottom:12px">
      <span class="stars"><?= stars((float)($p['rating'] ?? 0)) ?></span>
      <span style="color:#6b7280;font-size:13px"> (<?= (int)($p['reviews_count'] ?? 0) ?> reviews)</span>
    </div>
    <div style="font-size:30px;font-weight:900;color:#22c55e;margin-bottom:4px">
      <?= fmt((float)$p['price']) ?><span style="font-size:16px;color:#6b7280">/<?= h($p['unit']) ?></span>
    </div>
    <p style="color:#86efac;font-size:14px;margin-bottom:16px;line-height:1.6"><?= h($p['description'] ?? '') ?></p>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px;margin-bottom:20px">
      <?php foreach ([['📍 Origin',$p['origin'] ?? 'Nigeria'],['🏪 Seller',$p['seller_name'] ?? ''],['📦 MOQ',($p['moq'] ?? 1).' '.($p['unit'] ?? 'MT')],['🚚 Delivery',($p['delivery_days'] ?? 7).' days'],['📊 Stock',number_format((float)($p['stock'] ?? 0)).' '.($p['unit'] ?? 'MT')]] as [$k,$v]): ?>
      <div style="background:#052e16;border-radius:10px;padding:10px 13px">
        <div style="color:#6b7280;font-size:11px"><?= $k ?></div>
        <div style="color:#d1fae5;font-weight:600;font-size:13px"><?= h((string)$v) ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div style="display:flex;gap:10px;flex-wrap:wrap">
      <form method="POST" action="actions/process.php" style="flex:1">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="add_to_cart"/>
        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>"/>
        <input type="number" name="qty" value="<?= (int)($p['moq'] ?? 1) ?>" min="<?= (int)($p['moq'] ?? 1) ?>" max="<?= (int)($p['stock'] ?? 1) ?>"
               class="form-input" style="margin-bottom:8px"/>
        <button class="btn btn-green" style="width:100%">🛒 Add to Cart</button>
      </form>
      <?php if ($user): ?>
      <form method="POST" action="actions/process.php" style="flex-shrink:0">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="toggle_wishlist"/>
        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>"/>
        <button class="btn" style="background:#052e16;border:1px solid #166534;color:<?= $inWish?'#ef4444':'#6b7280' ?>;padding:14px 18px">
          <?= $inWish?'❤️':'🤍' ?>
        </button>
      </form>
      <?php endif; ?>
    </div>
    <?php if ($user): ?>
    <div class="card" style="padding:14px;margin-top:12px">
      <div style="color:#d1fae5;font-weight:700;font-size:13px;margin-bottom:8px">🤝 Negotiate a Bulk Offer</div>
      <form method="POST" action="actions/process.php" style="display:grid;grid-template-columns:repeat(4,1fr);gap:8px">
        <?= csrfField() ?>
        <input type="hidden" name="action" value="submit_offer"/>
        <input type="hidden" name="product_id" value="<?= (int)$p['id'] ?>"/>
        <input class="form-input" type="number" name="qty" min="<?= (int)($p['moq'] ?? 1) ?>" value="<?= (int)($p['moq'] ?? 1) ?>" style="margin:0" placeholder="Qty"/>
        <input class="form-input" type="number" name="offer_price" min="1" step="0.01" style="margin:0" placeholder="Offer price"/>
        <input class="form-input" type="number" name="expires_days" min="1" max="14" value="3" style="margin:0" placeholder="Expiry"/>
        <button class="btn btn-outline btn-sm">Send Offer</button>
        <textarea class="form-input" name="note" rows="2" style="margin:0;grid-column:1/-1" placeholder="Optional note for seller"></textarea>
      </form>
    </div>
    <?php endif; ?>
    <a href="/products.php" style="display:inline-block;margin-top:14px;color:#6b7280;font-size:13px">← Back to products</a>
  </div>
</div>

<?php if (!empty($p['reviews'])): ?>
<div class="card" style="padding:28px;margin-top:28px">
  <h3 style="color:#d1fae5;font-weight:700;margin-bottom:20px;font-size:18px">Customer Reviews</h3>
  <?php foreach ($p['reviews'] as $r): ?>
  <div style="padding:14px 0;border-bottom:1px solid #0f1f0f">
    <div style="display:flex;align-items:center;gap:10px;margin-bottom:6px">
      <span style="font-weight:700;color:#d1fae5"><?= h($r['reviewer'] ?? 'Buyer') ?></span>
      <span class="stars" style="font-size:12px"><?= stars((float)($r['rating'] ?? 0)) ?></span>
      <span style="color:#6b7280;font-size:11px;margin-left:auto"><?= date('d M Y', strtotime((string)$r['created_at'])) ?></span>
    </div>
    <?php if (!empty($r['comment'])): ?><p style="color:#86efac;font-size:13px;line-height:1.6"><?= h($r['comment']) ?></p><?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
</div>

<?php else: ?>
<main style="max-width:1100px;margin:24px auto;padding:0 16px">
  <h1 style="font-size:32px;color:#22c55e;margin-bottom:16px">Products</h1>
  <p style="color:#86efac;margin-bottom:20px">Explore verified agricultural products from Nigerian farms — export-ready quality with buyer protection.</p>
  <form method="GET" style="margin-bottom:24px;display:flex;gap:10px;flex-wrap:wrap">
    <input class="form-input" name="q" value="<?= h($_GET['q'] ?? '') ?>" placeholder="Search products…" style="flex:1;min-width:220px;margin:0"/>
    <button class="btn btn-green">Search</button>
    <a href="/index.html?tab=shop" class="btn btn-outline">Open Marketplace App</a>
  </form>
  <?php if (empty($listing)): ?>
    <div class="card" style="padding:32px;text-align:center;color:#6b7280">
      <?php if ($catalogUnavailable): ?>
        The product catalog is temporarily unavailable. Please check back soon or connect the database in cPanel.
      <?php else: ?>
        No products found. Try the marketplace app or check back soon.
      <?php endif; ?>
    </div>
  <?php else: ?>
  <div style="display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px">
    <?php foreach ($listing as $p):
      $emoji = $p['image'] ?? '🌿';
      if (strlen((string)$emoji) > 4) { $emoji = '🌿'; }
    ?>
    <a href="/products.php?p=<?= (int)$p['id'] ?>" class="card" style="padding:16px;text-decoration:none;display:block">
      <div style="font-size:48px;text-align:center;margin-bottom:10px"><?= h($emoji) ?></div>
      <div style="font-weight:700;color:#d1fae5;margin-bottom:6px"><?= h($p['name']) ?></div>
      <div style="color:#22c55e;font-weight:800;font-size:18px"><?= fmt((float)$p['price']) ?><span style="font-size:12px;color:#6b7280">/<?= h($p['unit']) ?></span></div>
      <div style="color:#6b7280;font-size:12px;margin-top:6px">📍 <?= h($p['origin'] ?? 'Nigeria') ?> · <?= h($p['seller_name'] ?? '') ?></div>
    </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</main>
<?php endif; ?>

<?php include dirname(__DIR__) . '/partials/footer.php'; ?>
<?php include dirname(__DIR__) . '/partials/floating_icons.php'; ?>
</body></html>
