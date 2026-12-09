<?php
// Admin → Export rules: what each destination needs, shown in the Export page's destination checker and used by the AI.
$rules = \IqpBox\Services\ExportRuleService::all(false);
?>
<div class="page-title">🗺️ Export rules</div>
<p style="max-width:780px;color:#5E655C;font-size:14px;margin:0 0 14px">These are the documents and notes buyers and sellers see in the Export page's destination checker. Every rule should have at least one official source. Open each source, check the rule still holds, then tick "I checked the sources today" so the page shows the date. Rules start as "not yet checked".</p>
<?php foreach ($rules as $r): ?>
<details class="card" style="margin-bottom:10px">
  <summary style="cursor:pointer;font-weight:700"><?= h($r['flag'] . ' ' . $r['name']) ?> <span class="badge <?= $r['checked_at'] ? 'badge-green' : 'badge-gray' ?>"><?= $r['checked_at'] ? 'checked ' . h((string)$r['checked_at']) : 'not yet checked' ?></span><?= $r['active'] ? '' : ' <span class="badge badge-red">hidden</span>' ?></summary>
  <form method="POST" style="display:grid;gap:8px;margin-top:10px">
    <?= csrfField() ?><input type="hidden" name="act" value="export_rule_save"/><input type="hidden" name="code" value="<?= h($r['code']) ?>"/>
    <label>Name <input name="name" value="<?= h($r['name']) ?>" class="admin-input" style="width:100%"/></label>
    <label>Documents (one per line) <textarea name="documents" rows="5" class="admin-input" style="width:100%"><?= h(implode("\n", $r['documents'])) ?></textarea></label>
    <label>Note <textarea name="note" rows="3" class="admin-input" style="width:100%"><?= h($r['note']) ?></textarea></label>
    <label>Sources (one per line: Title | https://link) <textarea name="sources" rows="3" class="admin-input" style="width:100%"><?= h(implode("\n", array_map(fn($x) => $x[0] . ' | ' . $x[1], $r['sources']))) ?></textarea></label>
    <label><input type="checkbox" name="checked" value="1"/> I checked the sources today</label>
    <label><input type="checkbox" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?>/> Show on the Export page</label>
    <button class="btn btn-green btn-sm" style="justify-self:start">Save</button>
  </form>
</details>
<?php endforeach; ?>
