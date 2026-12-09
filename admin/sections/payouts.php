<?php
// Admin section: payouts (included by admin/index.php; shares its variables)
      $payouts = \DB::fetchAll('SELECT sp.*,u.name AS seller_name, spa.verified_at AS account_verified FROM seller_payouts sp JOIN users u ON u.id=sp.seller_id LEFT JOIN seller_payout_accounts spa ON spa.seller_id=sp.seller_id AND spa.account_number=sp.account_number ORDER BY sp.created_at DESC LIMIT 120');
      $poAuto = \IqpBox\Services\PayoutService::autoEnabled();
    ?>
    <div class="page-title">💸 Seller Payout Queue</div>
    <p style="color:#5E655C;font-size:13px;margin-top:-8px"><?= $poAuto
      ? 'Automatic payouts are ON: cron/payouts.php sends requested payouts through Paystack Transfers; Paystack tells us when each one lands.'
      : 'Automatic payouts are OFF (set PAYOUTS_AUTO=1 and PAYSTACK_SECRET_KEY in .env once Paystack has enabled Transfers). Pay each request from your bank, then mark it Paid with the bank reference.' ?></p>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Seller</th><th>Amount</th><th>Bank</th><th>Account</th><th>Status</th><th>Reference</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($payouts as $p): ?>
          <tr>
            <td><?=h($p['seller_name'])?></td><td style="color:#12633A;font-weight:700">₦<?=number_format($p['amount'],2)?></td>
            <td><?=h($p['bank_name']??'—')?></td><td><?=h($p['account_name']??'')?> (<?=h($p['account_number']??'')?>)<div style="font-size:13px;color:<?= !empty($p['account_verified']) ? '#12633A' : '#B3261E' ?>"><?= !empty($p['account_verified']) ? 'Name confirmed by bank' : 'Name NOT confirmed: check before paying' ?></div></td>
            <td><span class="badge badge-blue"><?=h($p['status'])?></span><?php if (!empty($p['auto'])): ?> <span class="badge badge-gray">auto</span><?php endif; ?><?php if (!empty($p['failure_reason'])): ?><div style="font-size:13px;color:#B3261E"><?=h($p['failure_reason'])?></div><?php endif; ?></td><td><?=h($p['reference']??'—')?></td>
            <td><form method="POST" style="display:grid;grid-template-columns:1fr auto;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="payout_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><select name="status" aria-label="Status for payout #<?= (int)$p['id'] ?>" class="form-input" style="margin:0;padding:4px 6px;font-size:13px"><?php foreach(array_merge([$p['status']], \IqpBox\Support\StateMachine::allowed('payout', (string)$p['status'])) as $s): ?><option value="<?=$s?>" <?=$p['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button><input name="reference" aria-label="Transaction reference for payout #<?= (int)$p['id'] ?>" class="form-input" style="grid-column:1/-1;margin:0" placeholder="Transaction reference" value="<?=h($p['reference']??'')?>"/></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
