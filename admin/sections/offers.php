<?php
// Admin section: offers (included by admin/index.php; shares its variables)
      $offers = \DB::fetchAll('SELECT o.*,p.name AS product_name,b.name AS buyer_name,s.name AS seller_name FROM offers o JOIN products p ON p.id=o.product_id JOIN users b ON b.id=o.buyer_id JOIN users s ON s.id=o.seller_id ORDER BY o.created_at DESC LIMIT 150');
    ?>
    <div class="page-title">🤝 Offer Negotiations</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Product</th><th>Buyer</th><th>Seller</th><th>Offer</th><th>Counter</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($offers as $o): ?>
          <tr>
            <td style="color:#1B1D1A"><?=h($o['product_name'])?></td><td><?=h($o['buyer_name'])?></td><td><?=h($o['seller_name'])?></td>
            <td>₦<?=number_format($o['offer_price'],2)?> × <?=$o['qty']?></td><td><?=$o['counter_price']?'₦'.number_format($o['counter_price'],2):'—'?></td>
            <td><span class="badge badge-blue"><?=h($o['status'])?></span></td>
            <td><form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="offer_status"/><input type="hidden" name="oid" value="<?=$o['id']?>"/><select name="status" aria-label="Status for offer #<?= (int)$o['id'] ?>" class="form-input" style="margin:0;padding:6px 8px;width:120px;font-size:13px;min-height:36px"><?php foreach(['pending','countered','accepted','declined','expired','cancelled'] as $s): ?><option value="<?=$s?>" <?=$o['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
