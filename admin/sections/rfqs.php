<?php
// Admin section: rfqs (included by admin/index.php; shares its variables)
      $rfqs = \DB::fetchAll('SELECT r.*,u.name AS buyer,c.name AS cat FROM rfqs r JOIN users u ON u.id=r.buyer_id LEFT JOIN categories c ON c.id=r.category_id ORDER BY r.created_at DESC LIMIT 120');
      $quotes = \DB::fetchAll('SELECT q.id,q.rfq_id,q.unit_price,q.qty_offer,q.status,q.created_at,u.name AS seller,r.title AS rfq_title FROM rfq_quotes q JOIN users u ON u.id=q.seller_id JOIN rfqs r ON r.id=q.rfq_id ORDER BY q.created_at DESC LIMIT 120');
    ?>
    <div class="page-title">🧾 RFQ Management</div>
    <div class="card" style="overflow-x:auto;margin-bottom:20px">
      <table>
        <thead><tr><th>ID</th><th>Title</th><th>Buyer</th><th>Category</th><th>Qty</th><th>Target</th><th>Status</th><th>Expires</th></tr></thead>
        <tbody>
        <?php foreach($rfqs as $r): ?>
          <tr>
            <td>#<?=$r['id']?></td><td style="color:#1B1D1A;font-weight:600"><?=h($r['title'])?></td><td><?=h($r['buyer'])?></td>
            <td><?=h($r['cat']??'General')?></td><td><?=$r['quantity']?> <?=h($r['unit'])?></td>
            <td><?=$r['target_price']?'₦'.number_format($r['target_price'],2):'Negotiable'?></td>
            <td><span class="badge badge-blue"><?=h($r['status'])?></span></td>
            <td style="font-size:13px;color:#5E655C"><?=h($r['expires_at']??'N/A')?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>RFQ</th><th>Seller</th><th>Price</th><th>Qty</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($quotes as $q): ?>
          <tr>
            <td style="color:#1B1D1A"><?=h(mb_substr($q['rfq_title'],0,40))?></td>
            <td><?=h($q['seller'])?></td>
            <td>₦<?=number_format($q['unit_price'],2)?></td>
            <td><?=number_format($q['qty_offer'])?></td>
            <td><span class="badge badge-yellow"><?=h($q['status'])?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="quote_status"/><input type="hidden" name="qid" value="<?=$q['id']?>"/>
                <select name="status" aria-label="Status for quote #<?= (int)$q['id'] ?>" class="form-input" style="margin:0;padding:4px 6px;width:120px;font-size:13px"><?php foreach(['submitted','shortlisted','accepted','rejected','withdrawn'] as $s): ?><option value="<?=$s?>" <?=$q['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select>
                <button class="btn btn-blue btn-sm">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
