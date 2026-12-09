<?php
// Admin section: products (included by admin/index.php; shares its variables)
      $sf      = preg_replace('/[^a-z]/','', $_GET['s'] ?? '');
      if ($sf === 'pricing') { include __DIR__ . '/products_pricing.php'; return; }
      $pq      = trim((string)($_GET['q'] ?? ''));
      $pPage   = max(1, (int)($_GET['pg'] ?? 1));
      $pPer    = 25;
      $conds   = []; $binds = [];
      if ($sf === 'changes') { $conds[] = "(p.pending_changes IS NOT NULL OR p.pending_image IS NOT NULL)"; }
      elseif ($sf !== '') { $conds[] = "p.status = ?"; $binds[] = $sf; }
      if ($pq !== '') { $conds[] = "p.name LIKE ?"; $binds[] = '%' . $pq . '%'; }
      $sfWhere = $conds ? ('WHERE ' . implode(' AND ', $conds)) : '';
      $pTotal  = (int)(\DB::fetch("SELECT COUNT(*) AS n FROM products p $sfWhere", $binds)['n'] ?? 0);
      $pPages  = max(1, (int)ceil($pTotal / $pPer));
      if ($pPage > $pPages) { $pPage = $pPages; }
      $pOff    = ($pPage - 1) * $pPer;
      $allProds = \DB::fetchAll(
          "SELECT p.id,p.name,p.price,p.unit,p.stock,p.status,p.badge,p.rating,p.reviews_count,
                  p.image,p.image_path,COALESCE(p.listing_type,'company') AS listing_type,c.name AS cat,u.name AS seller,u.id AS seller_id,p.created_at,
                  p.description,p.origin,p.pending_changes,p.pending_image
           FROM products p
           JOIN categories c ON c.id=p.category_id
           JOIN users u ON u.id=p.seller_id
           $sfWhere
           ORDER BY (p.status='pending') DESC, p.created_at DESC
           LIMIT $pPer OFFSET $pOff", $binds
      );
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div class="page-title" style="margin:0">🌿 Products</div>
      <div style="display:flex;gap:5px;flex-wrap:wrap">
        <?php $nChanges = (int)(\DB::fetch('SELECT COUNT(*) n FROM products WHERE pending_changes IS NOT NULL OR pending_image IS NOT NULL')['n'] ?? 0); ?>
        <a href="?section=products&s=pricing" class="btn btn-green btn-sm">🏷️ Price and approve in bulk</a>
        <?php foreach([''=> 'All','pending'=>'Pending','active'=>'Active','changes'=>'Changes waiting (' . $nChanges . ')','rejected'=>'Rejected','inactive'=>'Inactive'] as $v=>$l): ?>
          <a href="?section=products&s=<?=$v?>&pg=1" class="btn <?=($sf===$v)?'btn-green':'btn-gray'?> btn-sm"><?=$l?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>#</th><th>Product</th><th>Category</th><th>Seller</th><th>Price</th><th>Stock</th><th>Rating</th><th>Status</th><th>Badge</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($allProds as $p):
          $bc=match($p['status']){'active'=>'badge-green','pending'=>'badge-yellow','rejected'=>'badge-red',default=>'badge-gray'};
        ?>
        <tr>
          <td style="color:#5E655C"><?=$p['id']?></td>
          <td>
            <div style="display:flex;align-items:center;gap:8px">
              <?php $imgV = !empty($p['image_path']) ? @filemtime(dirname(__DIR__, 2).'/'.$p['image_path']) ?: time() : 0; ?>
              <img id="pimg<?=$p['id']?>"
                   src="<?= !empty($p['image_path']) ? '/'.h(ltrim($p['image_path'],'/')).'?v='.$imgV : '' ?>"
                   alt="" style="width:46px;height:46px;object-fit:cover;border-radius:8px;border:1px solid #E2E6DF;<?= empty($p['image_path']) ? 'display:none' : '' ?>"/>
              <span id="pemoji<?=$p['id']?>" style="width:46px;height:46px;display:<?= empty($p['image_path']) ? 'flex' : 'none' ?>;align-items:center;justify-content:center;background:#F3F5F1;border-radius:8px;font-size:20px"><?=h($p['image'])?></span>
              <div style="min-width:0">
                <div style="font-weight:600;color:#1B1D1A;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($p['name'])?></div>
                <?php if ($p['pending_changes'] !== null || $p['pending_image'] !== null):
                  $pcW = json_decode((string)$p['pending_changes'], true) ?: [];
                  $labelsW = ['name' => 'Name', 'description' => 'Description', 'category_id' => 'Category', 'origin' => 'Origin']; ?>
                  <div style="margin-top:6px;padding:8px;border:1px solid #E8C46A;background:#FFF8E5;border-radius:8px;font-size:12px;max-width:320px;white-space:normal">
                    <strong>Seller's changes waiting:</strong>
                    <?php foreach ($pcW as $kW => $vW): if (!isset($labelsW[$kW])) continue;
                      if ($kW === 'category_id') { $vW = \DB::fetch('SELECT name FROM categories WHERE id=?', [(int)$vW])['name'] ?? ('#' . (int)$vW); } ?>
                      <div><?= h($labelsW[$kW]) ?>: <span style="color:#5E655C;text-decoration:line-through"><?= h(mb_substr((string)($kW === 'category_id' ? $p['cat'] : $p[$kW]), 0, 80)) ?></span> → <?= h(mb_substr((string)$vW, 0, 200)) ?></div>
                    <?php endforeach; ?>
                    <?php if ($p['pending_image']): ?><div>New photo: <img src="/<?= h(ltrim((string)$p['pending_image'], '/')) ?>" alt="New photo" style="width:46px;height:46px;object-fit:cover;border-radius:6px;vertical-align:middle"/></div><?php endif; ?>
                    <div style="display:flex;gap:6px;margin-top:6px">
                      <form method="POST" style="margin:0"><?= csrfField() ?><input type="hidden" name="act" value="product_changes"/><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>"/><input type="hidden" name="decision" value="approve"/><button class="btn btn-green btn-sm">Approve changes</button></form>
                      <form method="POST" style="margin:0"><?= csrfField() ?><input type="hidden" name="act" value="product_changes"/><input type="hidden" name="pid" value="<?= (int)$p['id'] ?>"/><input type="hidden" name="decision" value="reject"/><button class="btn btn-red btn-sm">Reject</button></form>
                    </div>
                  </div>
                <?php endif; ?>
                <label class="btn btn-gray btn-sm" style="padding:2px 8px;font-size:13px;cursor:pointer;margin-top:3px;display:inline-block" id="plbl<?=$p['id']?>">📷 Photo
                  <input type="file" accept="image/jpeg,image/png,image/webp" style="display:none"
                    onchange="iqpUploadPhoto(this, <?=$p['id']?>)"/>
                </label>
              </div>
            </div>
          </td>
          <td style="color:#5E655C"><?=h($p['cat'])?></td>
          <td><a href="?section=users&search=<?=urlencode($p['seller'])?>" style="color:#0D4D2C"><?=h(mb_substr($p['seller'],0,18))?></a></td>
          <td style="white-space:nowrap">₦<?=number_format($p['price'],0)?>/<?=h($p['unit'])?></td>
          <td style="color:<?=$p['stock']<10?'#C8341C':'#12633A'?>;font-weight:700"><?=number_format($p['stock'])?></td>
          <td style="color:#7A5A00">★ <?=number_format($p['rating'],1)?> (<?=$p['reviews_count']?>)</td>
          <td>
            <span class="badge <?=$bc?>"><?=ucfirst($p['status'])?></span>
            <div style="margin-top:5px">
              <?php $isB2b = ($p['listing_type'] ?? 'company') === 'b2b'; ?>
              <span class="badge <?= $isB2b ? 'badge-yellow' : 'badge-green' ?>" style="font-size:13px"><?= $isB2b ? '🤝 B2B' : '🏢 Market' ?></span>
              <form method="POST" style="display:inline;margin-left:3px">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="product_listing"/>
                <input type="hidden" name="product_id" value="<?=$p['id']?>"/>
                <input type="hidden" name="listing_type" value="<?= $isB2b ? 'company' : 'b2b' ?>"/>
                <button type="submit" class="btn btn-gray btn-sm" style="padding:1px 5px;font-size:13px" title="Switch platform">⇄</button>
              </form>
            </div>
          </td>
          <td style="color:#5E655C;font-size:13px"><?=h($p['badge']??'—')?></td>
          <td>
            <div style="display:flex;gap:3px;flex-wrap:wrap">
              <a href="<?= SITE_URL ?>/products.php?p=<?=$p['id']?>" target="_blank" class="btn btn-gray btn-sm">👁</a>
              <?php if($p['status']==='pending'): ?>
                <form method="POST" style="margin:0;display:flex;gap:3px;align-items:center" title="Set the price and approve"><?=csrfField()?><input type="hidden" name="act" value="product_price_approve"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><span style="font-size:13px;color:#5E655C">₦</span><input type="number" name="price" aria-label="Price for product #<?= (int)$p['id'] ?>" min="1" step="any" required value="<?= (float)$p['price'] > 0 ? h((string)(float)$p['price']) : '' ?>" placeholder="Price" aria-label="Price per <?= h($p['unit']) ?> for <?= h($p['name']) ?>" style="width:86px;background:#fff;border:1px solid #E2E6DF;border-radius:7px;padding:4px 6px;font-size:12px"/><button class="btn btn-green btn-sm">✓ Approve</button></form>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="rejected"/><button class="btn btn-red btn-sm">✕</button></form>
              <?php elseif($p['status']==='active'): ?>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="inactive"/><button class="btn btn-yellow btn-sm">Pause</button></form>
              <?php elseif($p['status']==='inactive'||$p['status']==='rejected'): ?>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="active"/><button class="btn btn-green btn-sm">Restore</button></form>
              <?php endif; ?>
              <!-- Set badge -->
              <form method="POST" style="margin:0;display:flex;gap:3px">
                <?=csrfField()?><input type="hidden" name="act" value="feature_product"/><input type="hidden" name="pid" value="<?=$p['id']?>"/>
                <input type="text" name="badge" aria-label="Badge for product #<?= (int)$p['id'] ?>" placeholder="Badge…" value="<?=h($p['badge']??'')?>" style="background:#F3F5F1;border:1px solid #E2E6DF;border-radius:7px;color:#1B1D1A;padding:4px 7px;font-size:13px;width:80px"/>
                <button class="btn btn-purple btn-sm">★</button>
              </form>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="delete_product"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><button class="btn btn-red btn-sm" onclick="return confirm('Delete this product?')">🗑</button></form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;flex-wrap:wrap;gap:10px">
      <form method="GET" action="/admin/" style="display:flex;gap:6px;align-items:center">
        <input type="hidden" name="section" value="products"/>
        <?php if ($sf): ?><input type="hidden" name="s" value="<?=h($sf)?>"/><?php endif; ?>
        <input type="text" name="q" aria-label="Search products" value="<?=h($pq)?>" placeholder="Search product name…" style="padding:7px 10px;border-radius:8px;border:1px solid #E2E6DF;background:#F3F5F1;color:#1B1D1A;font-size:12px"/>
        <button class="btn btn-green btn-sm" type="submit">🔍 Search</button>
        <?php if ($pq !== ''): ?><a class="btn btn-gray btn-sm" href="/admin/?section=products<?= $sf ? '&s='.h($sf) : '' ?>">✕ Clear</a><?php endif; ?>
      </form>
      <div style="display:flex;gap:8px;align-items:center;font-size:12px;color:#0D4D2C">
        <?php $qs = ($pq !== '' ? '&q=' . rawurlencode($pq) : '') . ($sf ? '&s=' . h($sf) : ''); ?>
        <?php if ($pPage > 1): ?><a class="btn btn-gray btn-sm" href="/admin/?section=products&pg=<?=$pPage-1?><?=$qs?>">← Prev</a><?php endif; ?>
        <span>Page <?=$pPage?> of <?=$pPages?> · <?=$pTotal?> products</span>
        <?php if ($pPage < $pPages): ?><a class="btn btn-gray btn-sm" href="/admin/?section=products&pg=<?=$pPage+1?><?=$qs?>">Next →</a><?php endif; ?>
      </div>
    </div>

    <?php
