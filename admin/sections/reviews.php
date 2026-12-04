<?php
// Admin section: reviews (v12). Staff hide a review with a reason, or show it again. Included by admin/index.php.
$rvFilter = ($_GET['s'] ?? '') === 'hidden' ? 'hidden' : (($_GET['s'] ?? '') === 'low' ? 'low' : '');
$rvWhere = $rvFilter === 'hidden' ? "WHERE r.status='hidden'" : ($rvFilter === 'low' ? "WHERE r.rating <= 2" : '');
$rvRows = \DB::fetchAll(
    "SELECT r.id, r.rating, r.comment, r.photo_path, r.seller_reply, r.status, r.hidden_reason, r.created_at,
            p.name AS product_name, p.slug, b.name AS buyer, s.name AS seller, o.order_ref
     FROM reviews r
     JOIN products p ON p.id = r.product_id
     JOIN users b ON b.id = r.user_id
     LEFT JOIN users s ON s.id = r.seller_id
     LEFT JOIN orders o ON o.id = r.order_id
     $rvWhere ORDER BY r.created_at DESC, r.id DESC LIMIT 100"
);
?>
<div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
  <div class="page-title" style="margin:0">⭐ Reviews</div>
  <div style="display:flex;gap:5px">
    <?php foreach (['' => 'All', 'low' => '1–2 stars', 'hidden' => 'Hidden'] as $v => $l): ?>
      <a href="?section=reviews&s=<?= $v ?>" class="btn <?= $rvFilter === $v ? 'btn-green' : 'btn-gray' ?> btn-sm"><?= $l ?></a>
    <?php endforeach; ?>
  </div>
</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">Only buyers of delivered, paid orders can review. Hide a review only for abuse, personal details or content that is not about the order; a low score alone is not a reason.</p>
<div class="card" style="overflow-x:auto">
  <table>
    <thead><tr><th>When</th><th>Stars</th><th>Product</th><th>Buyer → seller</th><th>Review</th><th>Status</th><th>Action</th></tr></thead>
    <tbody>
    <?php if (!$rvRows): ?><tr><td colspan="7" style="color:#5E655C">No reviews yet.</td></tr><?php endif; ?>
    <?php foreach ($rvRows as $r): ?>
      <tr>
        <td style="white-space:nowrap;color:#5E655C"><?= date('d M Y', strtotime($r['created_at'])) ?><br><small><?= h((string)$r['order_ref']) ?></small></td>
        <td style="color:#7A5A00;white-space:nowrap"><?= str_repeat('★', (int)$r['rating']) ?></td>
        <td><a href="/product/<?= h(rawurlencode((string)$r['slug'])) ?>" target="_blank" style="color:#0D4D2C"><?= h(mb_substr($r['product_name'], 0, 40)) ?></a></td>
        <td style="font-size:12px"><?= h((string)$r['buyer']) ?> → <?= h((string)$r['seller']) ?></td>
        <td style="max-width:320px;font-size:12px;white-space:normal"><?= h((string)$r['comment']) ?>
          <?php if ($r['photo_path']): ?><br><img src="/<?= h(ltrim((string)$r['photo_path'], '/')) ?>" alt="Buyer's photo" style="width:56px;height:56px;object-fit:cover;border-radius:6px;margin-top:4px"/><?php endif; ?>
          <?php if ($r['seller_reply']): ?><div style="color:#5E655C;margin-top:4px">Seller: <?= h((string)$r['seller_reply']) ?></div><?php endif; ?></td>
        <td><?php if ($r['status'] === 'hidden'): ?><span class="badge badge-red">Hidden</span><div style="font-size:11px;color:#5E655C"><?= h((string)$r['hidden_reason']) ?></div><?php else: ?><span class="badge badge-green">Visible</span><?php endif; ?></td>
        <td>
          <form method="POST" style="margin:0;display:flex;gap:4px;flex-wrap:wrap"><?= csrfField() ?>
            <input type="hidden" name="act" value="review_visibility"/><input type="hidden" name="rid" value="<?= (int)$r['id'] ?>"/>
            <?php if ($r['status'] === 'hidden'): ?>
              <input type="hidden" name="hide" value="0"/><button class="btn btn-gray btn-sm">Show again</button>
            <?php else: ?>
              <input type="hidden" name="hide" value="1"/>
              <input type="text" name="reason" required maxlength="200" placeholder="Reason" aria-label="Reason for hiding" style="width:110px;padding:4px 6px;border:1px solid #E2E6DF;border-radius:7px;font-size:12px"/>
              <button class="btn btn-red btn-sm">Hide</button>
            <?php endif; ?>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
