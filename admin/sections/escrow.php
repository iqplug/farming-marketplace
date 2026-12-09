<?php
// Admin section: escrow (included by admin/index.php; shares its variables)
      $wallets = \DB::fetchAll('SELECT ew.*,o.order_ref,b.name AS buyer_name,s.name AS seller_name FROM escrow_wallets ew JOIN orders o ON o.id=ew.order_id JOIN users b ON b.id=ew.buyer_id JOIN users s ON s.id=ew.seller_id ORDER BY ew.created_at DESC LIMIT 150');
      $milestones = \DB::fetchAll('SELECT em.*,ew.order_id,o.order_ref FROM escrow_milestones em JOIN escrow_wallets ew ON ew.id=em.escrow_wallet_id JOIN orders o ON o.id=ew.order_id ORDER BY em.created_at DESC LIMIT 200');
    ?>
    <div class="page-title">🔐 Escrow Control Center</div>
    <?php
      $reviewIds = array_filter(array_map('intval', explode(',', (string)(\DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key='escrow_review_orders'")['setting_value'] ?? ''))));
      $reviewRefs = $reviewIds ? \DB::fetchAll('SELECT order_ref FROM orders WHERE id IN (' . implode(',', $reviewIds) . ')') : [];
    ?>
    <?php if ($reviewRefs): ?>
    <div class="card" role="alert" style="border-color:#7A5A00;margin-bottom:16px"><strong>Needs manual review:</strong> these paid orders hold items from more than one seller, and their escrow was created before the upgrade (all of it to the first seller). Check each seller's share by hand: <?= h(implode(', ', array_column($reviewRefs, 'order_ref'))) ?>.</div>
    <?php endif; ?>
    <div class="card" style="overflow-x:auto;margin-bottom:20px">
      <table>
        <thead><tr><th>Order</th><th>Buyer</th><th>Seller</th><th>Total</th><th>Released</th><th>Held</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($wallets as $w): ?>
          <tr>
            <td style="color:#12633A"><?=h($w['order_ref'])?></td><td><?=h($w['buyer_name'])?></td><td><?=h($w['seller_name'])?></td>
            <td>₦<?=number_format($w['amount_total'],2)?></td><td style="color:#12633A">₦<?=number_format($w['amount_released'],2)?></td><td style="color:#7A5A00">₦<?=number_format($w['amount_held'],2)?></td>
            <td><span class="badge badge-blue"><?=h($w['status'])?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="escrow_wallet_status"/><input type="hidden" name="wid" value="<?=$w['id']?>"/>
                <select name="status" aria-label="Escrow status for wallet #<?= (int)$w['id'] ?>" class="form-input" style="margin:0;padding:4px 6px;font-size:13px;width:130px"><?php foreach(array_merge([$w['status']], \IqpBox\Support\StateMachine::allowed('escrow', (string)$w['status'])) as $s): ?><option value="<?=$s?>" <?=$w['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select>
                <button class="btn btn-blue btn-sm">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Order</th><th>Milestone</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($milestones as $m): ?>
          <tr>
            <td style="color:#12633A"><?=h($m['order_ref'])?></td><td><?=h($m['title'])?></td><td>₦<?=number_format($m['amount'],2)?></td>
            <td><span class="badge badge-yellow"><?=h($m['status'])?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="escrow_milestone_status"/><input type="hidden" name="mid" value="<?=$m['id']?>"/>
                <select name="status" aria-label="Status for milestone #<?= (int)$m['id'] ?>" class="form-input" style="margin:0;padding:4px 6px;font-size:13px;width:120px"><?php foreach(array_merge([$m['status']], \IqpBox\Support\StateMachine::allowed('milestone', (string)$m['status'])) as $s): ?><option value="<?=$s?>" <?=$m['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select>
                <button class="btn btn-blue btn-sm">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
