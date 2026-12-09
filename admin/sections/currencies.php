<?php
// Admin section: exchange rates (v12 Next). Naira per one unit of each currency, with where the rate came from.
// Used for "about $3.31" next to naira prices and, when switched on, for mobile-money payments. Included by admin/index.php.
$fxRates = \IqpBox\Services\CurrencyService::rates();
$fxMomo = \IqpBox\Services\CurrencyService::momoEnabled();
?>
<div class="page-title">💱 Currencies</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">
  Shop prices and payments stay in naira. These rates show buyers an approximate price in their own currency.
  Mobile money is <b><?= $fxMomo ? 'ON' : 'OFF' ?></b><?= $fxMomo ? '' : ' (set MOBILE_MONEY=1 in .env; Flutterwave must be set up)' ?>:
  buyers can pay by mobile money only in currencies that have a rate here. Update rates at least weekly: a stale rate means you receive less than the naira price.
</p>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:16px">
  <table>
    <thead><tr><th>Currency</th><th>Naira per unit</th><th>Set on</th><th>Source</th><th>Mobile money</th><th>Change</th></tr></thead>
    <tbody>
    <?php foreach (\IqpBox\Services\CurrencyService::CURRENCIES as $code => [$name, $sym, $dec, $opt]): if ($code === 'NGN') continue; $r = $fxRates[$code] ?? null; ?>
      <tr>
        <td><b><?= h($code) ?></b> <?= h($name) ?></td>
        <td><?= $r ? '₦' . h(rtrim(rtrim(number_format($r['rate'], 4), '0'), '.')) : '<span style="color:#5E655C">not set</span>' ?></td>
        <td><?= h($r['date'] ?? '') ?></td>
        <td style="white-space:normal;max-width:220px;font-size:12px"><?= h($r['source'] ?? '') ?></td>
        <td><?= $opt ? ($fxMomo && $r ? '<span class="badge badge-green">available</span>' : '<span class="badge badge-gray">possible</span>') : '—' ?></td>
        <td>
          <form method="POST" style="margin:0;display:flex;gap:4px;flex-wrap:wrap"><?= csrfField() ?>
            <input type="hidden" name="act" value="fx_rate"/><input type="hidden" name="code" value="<?= h($code) ?>"/>
            <input name="rate" aria-label="Naira per 1 <?= h($code) ?>" inputmode="decimal" placeholder="₦ per 1 <?= h($code) ?>" aria-label="Naira per one <?= h($code) ?>" style="width:110px;padding:6px" required/>
            <input name="source" placeholder="Source (bank, CBN…)" aria-label="Where the rate came from" style="width:150px;padding:6px"/>
            <button class="btn btn-green btn-sm">Save</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<p style="color:#5E655C;font-size:12px">To stop showing a currency, save its rate as 0.</p>
