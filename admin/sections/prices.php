<?php
// Admin section: market prices (v12 Next). Shows each product's shop price beside its latest researched or checked
// market price, estimates first, and lets staff record a price they checked themselves. Included by admin/index.php.
$mpOnly = (string)($_GET['only'] ?? 'estimate');
$mpRows = \DB::fetchAll(
    "SELECT p.id, p.name, p.slug, p.unit, p.price, p.status, c.name AS category, pr.price AS market_price, pr.confidence, pr.basis,
            pr.source_title, pr.source_url, pr.source_date, pr.created_at
     FROM products p
     LEFT JOIN categories c ON c.id = p.category_id
     LEFT JOIN (SELECT product_id, MAX(id) id FROM price_records WHERE product_id IS NOT NULL GROUP BY product_id) m ON m.product_id = p.id
     LEFT JOIN price_records pr ON pr.id = m.id
     WHERE p.status IN ('active','pending')
     ORDER BY (pr.confidence = 'estimate') DESC, (pr.id IS NULL) DESC, c.name, p.name LIMIT 500");
$mpCount = ['all' => count($mpRows), 'estimate' => 0, 'none' => 0];
foreach ($mpRows as $r) { if ($r['confidence'] === 'estimate') $mpCount['estimate']++; if ($r['confidence'] === null) $mpCount['none']++; }
$mpShown = array_values(array_filter($mpRows, fn($r) => $mpOnly === 'all' || ($mpOnly === 'estimate' && $r['confidence'] === 'estimate') || ($mpOnly === 'none' && $r['confidence'] === null)));
$mpLabel = ['quoted' => ['Published', 'badge-green'], 'derived' => ['Worked out', 'badge-green'], 'listing' => ['Seller listing', 'badge-blue'],
            'checked' => ['Checked by staff', 'badge-green'], 'estimate' => ['Estimate: check it', 'badge-red']];
?>
<div class="page-title">🏷️ Market prices</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">
  Each product's shop price next to the latest market price we have, and where that price came from.
  <b>Estimates</b> had no published source: check them at the market or with a supplier, record what you found, and only then put the product live.
  The public page <a href="/prices" target="_blank">/prices</a> never shows estimates.
</p>
<div style="display:flex;gap:8px;margin-bottom:14px;flex-wrap:wrap">
  <?php foreach (['estimate' => 'Estimates to check (' . $mpCount['estimate'] . ')', 'none' => 'No market price (' . $mpCount['none'] . ')', 'all' => 'All (' . $mpCount['all'] . ')'] as $k => $t): ?>
    <a class="btn btn-sm <?= $mpOnly === $k ? 'btn-green' : 'btn-gray' ?>" href="/admin/?section=prices&only=<?= h($k) ?>"><?= h($t) ?></a>
  <?php endforeach; ?>
</div>
<div class="card" style="padding:0;overflow-x:auto">
  <table>
    <thead><tr><th>Product</th><th>Shop price</th><th>Market price</th><th>Where it came from</th><th>Record a price you checked</th></tr></thead>
    <tbody>
    <?php if (!$mpShown): ?><tr><td colspan="5" style="color:#5E655C">Nothing here.</td></tr><?php endif; ?>
    <?php foreach ($mpShown as $r): [$lbl, $cls] = $mpLabel[$r['confidence']] ?? ['None', 'badge-gray']; ?>
      <tr>
        <td style="white-space:normal;min-width:160px"><b><?= h($r['name']) ?></b><div style="font-size:12px;color:#5E655C"><?= h((string)$r['category']) ?> · <?= h($r['status']) ?></div></td>
        <td>₦<?= number_format((float)$r['price']) ?> / <?= h($r['unit']) ?></td>
        <td><?= $r['market_price'] !== null ? '₦' . number_format((float)$r['market_price']) : '—' ?><div><span class="badge <?= h($cls) ?>"><?= h($lbl) ?></span></div></td>
        <td style="white-space:normal;max-width:300px;font-size:12px">
          <?php if ($r['source_url']): ?><a href="<?= h($r['source_url']) ?>" target="_blank" rel="noopener"><?= h((string)($r['source_title'] ?: 'source')) ?></a><?php if ($r['source_date']): ?> (<?= h($r['source_date']) ?>)<?php endif; ?><br><?php endif; ?>
          <?= h((string)$r['basis']) ?>
        </td>
        <td>
          <form method="POST" style="margin:0;display:grid;gap:4px;min-width:220px"><?= csrfField() ?>
            <input type="hidden" name="act" value="price_check"/><input type="hidden" name="pid" value="<?= (int)$r['id'] ?>"/><input type="hidden" name="only" value="<?= h($mpOnly) ?>"/>
            <input name="price" aria-label="Checked market price for <?= h($r['name'] ?? '') ?>" inputmode="decimal" placeholder="₦ per <?= h($r['unit']) ?>" aria-label="Price you checked, naira per <?= h($r['unit']) ?>" required style="padding:6px"/>
            <input name="basis" placeholder="Where and when (e.g. Bodija market, 3 Dec)" aria-label="Where and when you checked" required minlength="5" style="padding:6px"/>
            <input name="region" placeholder="State (optional)" aria-label="State" style="padding:6px"/>
            <input name="url" placeholder="Link (optional, https://)" aria-label="Source link" style="padding:6px"/>
            <label style="font-size:12px"><input type="checkbox" name="apply" value="1"/> Also set the shop price to this</label>
            <button class="btn btn-green btn-sm">Save price check</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
