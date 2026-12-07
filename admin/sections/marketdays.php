<?php
// Admin section: market days in Farm World (v12 Next). Included by admin/index.php.
$mdList = \IqpBox\Services\MarketDayService::all();
$mdMarkets = \DB::fetchAll('SELECT m.id, m.name, c.name AS city FROM world_markets m JOIN world_cities c ON c.id=m.city_id WHERE m.active=1 ORDER BY c.name, m.name LIMIT 500');
?>
<div class="page-title">📅 Market days</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">A market day shows as a banner to everyone in that city in Farm World, from a week before until it ends, with the sellers taking part and their offers. Sellers with a stall in that market get a notification. Times are in <?= h(date_default_timezone_get()) ?>.</p>
<form method="POST" class="card" style="padding:18px;display:grid;gap:8px;max-width:560px;margin-bottom:16px"><?= csrfField() ?>
  <input type="hidden" name="act" value="market_day_schedule"/>
  <label>Market <select name="market_id" required style="width:100%;padding:6px"><option value="">Choose…</option>
    <?php foreach ($mdMarkets as $m): ?><option value="<?= (int)$m['id'] ?>"><?= h($m['city'] . ' · ' . $m['name']) ?></option><?php endforeach; ?></select></label>
  <label>Title <input name="title" required minlength="4" maxlength="120" placeholder="Garri and beans market day" style="width:100%;padding:6px"/></label>
  <label>Starts <input type="datetime-local" name="starts_at" required style="padding:6px"/></label>
  <label>Ends <input type="datetime-local" name="ends_at" required style="padding:6px"/></label>
  <label>What is on (optional) <input name="description" maxlength="500" style="width:100%;padding:6px"/></label>
  <button class="btn btn-green">Schedule market day</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
  <table><thead><tr><th>Market day</th><th>Where</th><th>When</th><th>Sellers</th><th>Status</th><th></th></tr></thead><tbody>
  <?php if (!$mdList): ?><tr><td colspan="6" style="color:#5E655C">None yet.</td></tr><?php endif; ?>
  <?php foreach ($mdList as $d): $over = strtotime($d['ends_at']) < time(); ?>
    <tr><td><b><?= h($d['title']) ?></b><div style="font-size:12px;color:#5E655C"><?= h((string)$d['description']) ?></div></td>
      <td><?= h($d['city'] . ' · ' . $d['market']) ?></td><td style="font-size:12px"><?= h($d['starts_at']) ?><br>to <?= h($d['ends_at']) ?></td>
      <td><?= (int)$d['sellers'] ?></td><td><?= $d['status'] === 'cancelled' ? 'Cancelled' : ($over ? 'Over' : 'Scheduled') ?></td>
      <td><?php if ($d['status'] === 'scheduled' && !$over): ?><form method="POST" style="margin:0"><?= csrfField() ?><input type="hidden" name="act" value="market_day_cancel"/><input type="hidden" name="id" value="<?= (int)$d['id'] ?>"/><button class="btn btn-red btn-sm">Cancel</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
