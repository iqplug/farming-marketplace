<?php
// Admin section: orders (included by admin/index.php; shares its variables)
      $sf = preg_replace('/[^a-z]/','', $_GET['s'] ?? '');
      $oWhere = $sf ? "WHERE o.status='$sf'" : '';
      $allOrders = \DB::fetchAll(
          "SELECT o.id,o.order_ref,u.name AS buyer_name,u.email AS buyer_email,
                  o.total,o.status,o.payment_status,o.shipping_name,o.shipping_phone,
                  COUNT(oi.id) AS item_count, o.created_at
           FROM orders o
           JOIN users u ON u.id=o.buyer_id
           LEFT JOIN order_items oi ON oi.order_id=o.id
           $oWhere
           GROUP BY o.id
           ORDER BY o.created_at DESC
           LIMIT 200"
      );
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div class="page-title" style="margin:0">📦 Orders</div>
      <div style="display:flex;gap:5px;flex-wrap:wrap">
        <?php foreach([''=> 'All','pending'=>'Pending','processing'=>'Processing','shipped'=>'Shipped','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $v=>$l): ?>
          <a href="?section=orders&s=<?=$v?>" class="btn <?=($sf===$v)?'btn-green':'btn-gray'?> btn-sm"><?=$l?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Ref</th><th>Buyer</th><th>Ship To</th><th>Items</th><th>Total</th><th>Status</th><th>Payment</th><th>Date</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($allOrders as $o):
          $bc=match($o['status']){'delivered'=>'badge-green','cancelled','refunded'=>'badge-red','shipped'=>'badge-blue',default=>'badge-yellow'};
          $pc=$o['payment_status']==='paid'?'badge-green':'badge-yellow';
        ?>
        <tr>
          <td style="color:#12633A;font-weight:700;font-size:12px;white-space:nowrap"><?=h($o['order_ref'])?></td>
          <td><div style="font-weight:600"><?=h(mb_substr($o['buyer_name'],0,16))?></div><div style="color:#5E655C;font-size:13px"><?=h($o['buyer_email'])?></div></td>
          <td style="color:#5E655C;font-size:12px"><?=h(mb_substr($o['shipping_name']??'',0,16))?><br><?=h($o['shipping_phone']??'')?></td>
          <td style="text-align:center"><?=$o['item_count']?></td>
          <td style="font-weight:700;white-space:nowrap">₦<?=number_format($o['total'],0)?></td>
          <td><span class="badge <?=$bc?>"><?=ucfirst($o['status'])?></span></td>
          <td><span class="badge <?=$pc?>"><?=ucfirst($o['payment_status'])?></span></td>
          <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M Y',strtotime($o['created_at']))?></td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <form method="POST" style="display:flex;gap:3px;align-items:center">
                <?=csrfField()?><input type="hidden" name="act" value="order_status"/><input type="hidden" name="oid" value="<?=$o['id']?>"/>
                <select name="status" aria-label="Status for order <?= h($o['order_ref'] ?? (string)$o['id']) ?>" class="form-input" style="margin:0;padding:6px 8px;width:120px;font-size:13px;min-height:36px">
                  <?php foreach(array_merge([$o['status']], \IqpBox\Support\StateMachine::allowed('order', (string)$o['status'])) as $s): ?>
                    <option value="<?=$s?>" <?=$o['status']===$s?'selected':''?>><?=ucfirst($s)?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn btn-blue btn-sm">✓</button>
              </form>
              <?php if($o['payment_status']!=='paid' && \IqpBox\Security\Permission::can('payment.mark_paid')): ?>
              <details style="margin-top:4px"><summary class="btn btn-gray btn-sm" style="cursor:pointer">Mark paid by hand</summary>
              <form method="POST" style="margin:6px 0 0;display:grid;gap:4px;min-width:220px"><?=csrfField()?><input type="hidden" name="act" value="payment_status"/><input type="hidden" name="oid" value="<?=$o['id']?>"/>
                <span style="color:#7A5A00;font-size:13px">The gateway did not confirm this payment. Only do this if you can see the money.</span>
                <input name="reason" class="form-input" minlength="10" required placeholder="Reason, e.g. bank transfer on statement" aria-label="Reason" style="margin:0;font-size:12px"/>
                <input name="reference" class="form-input" required placeholder="Bank or gateway reference" aria-label="Reference" style="margin:0;font-size:12px"/>
                <button class="btn btn-green btn-sm">Mark paid</button></form></details>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
