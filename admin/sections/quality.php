<?php
// v13 A2: grade guides per category (A/B/C) and inspector grades for an order line.
$qCats = \DB::fetchAll('SELECT id, name FROM categories WHERE active=1 ORDER BY name');
$qGuides = dbTableExists('quality_guides') ? \IqpBox\Services\QualityService::guides() : [];
$qRecent = dbTableExists('order_item_grades') ? \DB::fetchAll('SELECT g.*, oi.product_name, o.order_ref, u.name AS seller FROM order_item_grades g JOIN order_items oi ON oi.id=g.order_item_id JOIN orders o ON o.id=oi.order_id JOIN users u ON u.id=g.seller_id ORDER BY g.id DESC LIMIT 50') : [];
?>
<div class="page-title">🏷️ Quality grades</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">Write what A, B and C mean for each category, and where that comes from (a standard, a buyer's specification or your own check list). Sellers grade each order line with photos; you can set an inspector grade, which buyers see instead.</p>
<form method="POST" class="card" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><?= csrfField() ?>
  <input type="hidden" name="act" value="quality_guide"/>
  <select name="category_id" aria-label="Category" required><option value="">Category</option><?php foreach ($qCats as $c): ?><option value="<?= (int)$c['id'] ?>"><?= h($c['name']) ?></option><?php endforeach; ?></select>
  <select name="grade" aria-label="Grade"><option>A</option><option>B</option><option>C</option></select>
  <input name="description" placeholder="What this grade means" aria-label="Description" required style="width:280px;padding:6px"/>
  <input name="source" placeholder="Source of the rule" aria-label="Source" style="width:180px;padding:6px"/>
  <button class="btn btn-green btn-sm">Save guide</button>
</form>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:16px">
  <table><thead><tr><th>Category</th><th>Grade</th><th>Means</th><th>Source</th></tr></thead><tbody>
  <?php if (!$qGuides): ?><tr><td colspan="4" style="color:#5E655C">No guides yet.</td></tr><?php endif; ?>
  <?php foreach ($qGuides as $g): ?><tr><td><?= h($g['category']) ?></td><td><?= h($g['grade']) ?></td><td style="white-space:normal"><?= h($g['description']) ?></td><td><?= h((string)$g['source']) ?></td></tr><?php endforeach; ?>
  </tbody></table>
</div>
<div class="card" style="padding:0;overflow-x:auto">
  <table><thead><tr><th>Order</th><th>Line</th><th>Seller</th><th>Grade</th><th>Photos</th><th>Inspector grade</th></tr></thead><tbody>
  <?php if (!$qRecent): ?><tr><td colspan="6" style="color:#5E655C">No grades yet.</td></tr><?php endif; ?>
  <?php foreach ($qRecent as $g): ?>
    <tr><td><?= h($g['order_ref']) ?></td><td><?= h($g['product_name']) ?></td><td><?= h($g['seller']) ?></td>
      <td><?= h($g['grade']) ?> <span class="badge <?= $g['role'] === 'inspector' ? 'badge-blue' : 'badge-gray' ?>"><?= h($g['role']) ?></span><?= $g['disputed'] ? ' <span class="badge badge-red">disputed</span>' : '' ?></td>
      <td><?php foreach (json_decode((string)$g['photos_json'], true) ?: [] as $k => $p): ?><a href="/<?= h($p) ?>" target="_blank" rel="noopener">Photo <?= $k + 1 ?></a> <?php endforeach; ?></td>
      <td><form method="POST" style="margin:0;display:flex;gap:4px"><?= csrfField() ?><input type="hidden" name="act" value="quality_inspect"/><input type="hidden" name="item" value="<?= (int)$g['order_item_id'] ?>"/>
        <select name="grade" aria-label="Inspector grade"><option>A</option><option>B</option><option>C</option></select><button class="btn btn-gray btn-sm">Set</button></form></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
