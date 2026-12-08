<?php
// v13 C5: harvest calendar. Every entry needs a source with a link; the shop's "In season now" filter uses it.
$hvRows = dbTableExists('harvest_calendar') ? \IqpBox\Services\HarvestService::all() : [];
$hvM = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
?>
<div class="page-title">🗓️ Harvest calendar</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">Add a crop only with a source you can link to (FAO, NAERLS, a state ministry, a research institute). Keywords are matched against product names.</p>
<form method="POST" class="card" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><?= csrfField() ?><input type="hidden" name="act" value="harvest_add"/>
  <input name="crop" placeholder="Crop" aria-label="Crop" required style="width:140px;padding:6px"/>
  <input name="keywords" placeholder="Words in product names, e.g. yam,tuber" aria-label="Keywords" required style="width:220px;padding:6px"/>
  <input name="region" placeholder="Region" aria-label="Region" required style="width:140px;padding:6px"/>
  <span><?php foreach ($hvM as $k => $m): ?><label style="margin-right:4px"><input type="checkbox" name="months[]" value="<?= $k + 1 ?>"/><?= $m ?></label><?php endforeach; ?></span>
  <input name="source_title" placeholder="Source title" aria-label="Source title" required style="width:220px;padding:6px"/>
  <input name="source_url" placeholder="https://…" aria-label="Source link" required style="width:220px;padding:6px"/>
  <button class="btn btn-green btn-sm">Add</button>
</form>
<div class="card" style="padding:0;overflow-x:auto"><table><thead><tr><th>Crop</th><th>Region</th><th>Months</th><th>Matches</th><th>Source</th><th></th></tr></thead><tbody>
<?php foreach ($hvRows as $r): ?><tr><td><?= h($r['crop']) ?></td><td><?= h($r['region']) ?></td><td><?= h(implode(', ', array_map(fn($m) => $hvM[(int)$m - 1] ?? '', explode(',', (string)$r['months'])))) ?></td><td><?= h($r['keywords']) ?></td>
  <td style="white-space:normal;max-width:280px"><a href="<?= h($r['source_url']) ?>" target="_blank" rel="noopener noreferrer"><?= h($r['source_title']) ?></a></td>
  <td><form method="POST" style="margin:0"><?= csrfField() ?><input type="hidden" name="act" value="harvest_delete"/><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"/><button class="btn btn-red btn-sm">Delete</button></form></td></tr><?php endforeach; ?>
</tbody></table></div>
