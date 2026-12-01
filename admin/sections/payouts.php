<?php
// Admin section: payouts (included by admin/index.php; shares its variables)
      $payouts = \DB::fetchAll('SELECT sp.*,u.name AS seller_name FROM seller_payouts sp JOIN users u ON u.id=sp.seller_id ORDER BY sp.created_at DESC LIMIT 120');
    ?>
    <div class="page-title">💸 Seller Payout Queue</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Seller</th><th>Amount</th><th>Bank</th><th>Account</th><th>Status</th><th>Reference</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($payouts as $p): ?>
          <tr>
            <td><?=h($p['seller_name'])?></td><td style="color:#12633A;font-weight:700">₦<?=number_format($p['amount'],2)?></td>
            <td><?=h($p['bank_name']??'—')?></td><td><?=h($p['account_name']??'')?> (<?=h($p['account_number']??'')?>)</td>
            <td><span class="badge badge-blue"><?=h($p['status'])?></span></td><td><?=h($p['reference']??'—')?></td>
            <td><form method="POST" style="display:grid;grid-template-columns:1fr auto;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="payout_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><select name="status" class="form-input" style="margin:0;padding:4px 6px;font-size:11px"><?php foreach(array_merge([$p['status']], \IqpBox\Support\StateMachine::allowed('payout', (string)$p['status'])) as $s): ?><option value="<?=$s?>" <?=$p['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button><input name="reference" class="form-input" style="grid-column:1/-1;margin:0" placeholder="Transaction reference" value="<?=h($p['reference']??'')?>"/></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
