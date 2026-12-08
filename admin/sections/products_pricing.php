<?php
// Admin → Products → Price and approve: pending listings in bulk, with the checked market price beside each.
// A row is approved only when its box is ticked and it has a price above ₦0 (handler: product_bulk_price_approve).
$rows = \DB::fetchAll("SELECT p.id, p.name, p.price, p.unit, c.name AS cat, u.name AS seller FROM products p
    JOIN categories c ON c.id = p.category_id JOIN users u ON u.id = p.seller_id WHERE p.status = 'pending' ORDER BY p.price = 0 DESC, p.name LIMIT 200");
?>
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px;flex-wrap:wrap;gap:10px">
  <div class="page-title" style="margin:0">🏷️ Price and approve (<?= count($rows) ?> waiting)</div>
  <a href="?section=products&s=pending" class="btn btn-gray btn-sm">Back to pending list</a>
</div>
<p style="max-width:760px;color:#5E655C;font-size:14px;margin:0 0 14px">Type a price for each product, tick the ones to approve, then press the button once. A product goes live only with a price above ₦0. The checked market price is shown when one exists; the box is filled with it only when it is for the same unit.</p>
<?php if (!$rows): ?><div class="card">No products are waiting for approval.</div><?php else: ?>
<form method="POST">
  <?= csrfField() ?><input type="hidden" name="act" value="product_bulk_price_approve"/>
  <div class="card" style="overflow-x:auto">
    <table>
      <thead><tr><th>Approve</th><th>Product</th><th>Seller</th><th>Checked market price</th><th>Price (₦ per unit)</th></tr></thead>
      <tbody>
      <?php foreach ($rows as $r): $hint = \IqpBox\Services\SellerToolsService::priceHint((int)$r['id']);
            $same = $hint && strcasecmp((string)$hint['unit'], (string)$r['unit']) === 0;
            $val = (float)$r['price'] > 0 ? (float)$r['price'] : ($same ? (float)$hint['price'] : ''); ?>
        <tr>
          <td><input type="checkbox" name="approve[<?= (int)$r['id'] ?>]" value="1" aria-label="Approve <?= h($r['name']) ?>"/></td>
          <td><div style="font-weight:600"><?= h($r['name']) ?></div><div style="font-size:12px;color:#5E655C"><?= h($r['cat']) ?> · per <?= h($r['unit']) ?></div></td>
          <td><?= h($r['seller']) ?></td>
          <td style="font-size:13px"><?php if ($hint): ?>₦<?= number_format((float)$hint['price']) ?>/<?= h((string)$hint['unit']) ?> · <?= h((string)($hint['region'] ?? '')) ?>, <?= h((string)($hint['date'] ?? '')) ?><?php if (!empty($hint['url'])): ?> · <a href="<?= h((string)$hint['url']) ?>" target="_blank" rel="noopener">source</a><?php endif; ?><?php else: ?><span style="color:#5E655C">none checked yet</span><?php endif; ?></td>
          <td><input type="number" min="1" step="any" name="price[<?= (int)$r['id'] ?>]" value="<?= $val === '' ? '' : h((string)$val) ?>" aria-label="Price for <?= h($r['name']) ?>" style="width:130px;background:#F3F5F1;border:1px solid #E2E6DF;border-radius:7px;padding:6px 8px"/></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <button class="btn btn-green" style="margin-top:12px">Approve the ticked products</button>
</form>
<?php endif; ?>
