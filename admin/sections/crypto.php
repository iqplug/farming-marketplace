<?php
// Admin section: stablecoin payments through ForgeLayer (v12 Later). Included by admin/index.php.
$flOn = \IqpBox\Services\ForgeLayerService::enabled();
$flRows = dbTableExists('crypto_payments') ? \IqpBox\Services\ForgeLayerService::ledger(200) : [];
$flBadge = ['paid' => 'badge-green', 'pending' => 'badge-blue', 'partial' => 'badge-blue', 'late_review' => 'badge-red', 'returned' => 'badge-gray'];
?>
<div class="page-title">🪙 Crypto payments</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">
  USDT and USDC through ForgeLayer are <b><?= $flOn ? 'ON' : 'OFF' ?></b><?= $flOn ? '' : ' (set FORGELAYER_API_KEY and FORGELAYER_WEBHOOK_SECRET in .env)' ?>.
  Each order gets its own address; the dollar price is fixed for 15 minutes at the USD rate in Currencies plus FORGELAYER_FX_MARGIN (default 1%).
  Orders are marked paid only by a signed ForgeLayer confirmation. <b>Late payments, wrong tokens and extra payments are never accepted automatically</b>:
  they appear here in red and by email. Returning coins is done by hand from your ForgeLayer account.
</p>
<div class="card" style="padding:0;overflow-x:auto">
  <table>
    <thead><tr><th>When</th><th>Order</th><th>Token</th><th>Expected</th><th>Received</th><th>Naira (rate)</th><th>Address</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$flRows): ?><tr><td colspan="9" style="color:#5E655C">No crypto payments yet.</td></tr><?php endif; ?>
    <?php foreach ($flRows as $r): ?>
      <tr>
        <td style="font-size:12px"><?= h($r['created_at']) ?></td>
        <td><?= h($r['order_ref']) ?><br><span style="font-size:13px;color:#5E655C">order <?= h($r['payment_status']) ?></span></td>
        <td><?= h($r['symbol']) ?> <span style="font-size:13px;color:#5E655C"><?= h(\IqpBox\Services\ForgeLayerService::CHAINS[$r['chain']] ?? $r['chain']) ?></span></td>
        <td><?= h(number_format((float)$r['amount_expected'], 2)) ?></td>
        <td><?= h(rtrim(rtrim(number_format((float)$r['amount_received'], 6), '0'), '.')) ?> <span style="font-size:13px;color:#5E655C">(<?= (int)$r['deposits'] ?> tx)</span></td>
        <td>₦<?= h(number_format((float)$r['naira'], 2)) ?><br><span style="font-size:13px;color:#5E655C">₦<?= h(number_format((float)$r['usd_rate'], 2)) ?>/$</span></td>
        <td style="font-size:13px;word-break:break-all;max-width:180px"><?= h($r['address']) ?><?php if ($r['tx_hash']): ?><br>tx <?= h($r['tx_hash']) ?><?php endif; ?></td>
        <td><span class="badge <?= $flBadge[$r['status']] ?? 'badge-gray' ?>"><?= h(str_replace('_', ' ', $r['status'])) ?></span></td>
        <td>
          <?php if ($r['status'] === 'late_review'): ?>
          <form method="POST" style="margin:0;display:flex;gap:4px"><?= csrfField() ?>
            <input type="hidden" name="act" value="crypto_resolve"/><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"/>
            <button class="btn btn-green btn-sm" name="do" value="accept" onclick="return confirm('Mark the order paid with this crypto payment?')">Accept</button>
            <button class="btn btn-gray btn-sm" name="do" value="returned">Returned</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
