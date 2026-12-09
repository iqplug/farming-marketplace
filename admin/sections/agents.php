<?php
// v13 A4: approve agents and set their commission; see what each agent's farmers have been paid.
$agRows = dbTableExists('agents') ? \IqpBox\Services\AgentService::all() : [];
?>
<div class="page-title">🧑🏾‍🌾 Agents</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">Agents list produce and handle orders for farmers without smartphones. Farmers are always paid to their own bank account; the commission below is for staff to pay the agent by hand.</p>
<div class="card" style="padding:0;overflow-x:auto">
  <table>
    <thead><tr><th>Agent</th><th>Area</th><th>Farmers</th><th>Released to farmers</th><th>Commission owed</th><th>Status and commission</th></tr></thead>
    <tbody>
    <?php if (!$agRows): ?><tr><td colspan="6" style="color:#5E655C">No agent applications yet.</td></tr><?php endif; ?>
    <?php foreach ($agRows as $a): $c = \IqpBox\Services\AgentService::commission((int)$a['user_id']); ?>
      <tr>
        <td><?= h($a['name']) ?><br><span style="font-size:13px;color:#5E655C"><?= h($a['email']) ?> · <?= h((string)$a['phone']) ?></span></td>
        <td><?= h($a['area']) ?></td><td><?= (int)$a['farmers'] ?></td>
        <td>₦<?= h(number_format($c['released'], 2)) ?></td><td>₦<?= h(number_format($c['commission'], 2)) ?></td>
        <td>
          <form method="POST" style="margin:0;display:flex;gap:4px;align-items:center"><?= csrfField() ?>
            <input type="hidden" name="act" value="agent_update"/><input type="hidden" name="id" value="<?= (int)$a['id'] ?>"/>
            <select name="status" aria-label="Status"><?php foreach (['pending', 'approved', 'suspended'] as $s): ?><option <?= $a['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
            <input name="pct" aria-label="Commission percent for <?= h($a['name'] ?? (string)$a['id']) ?>" value="<?= h((string)$a['commission_pct']) ?>" aria-label="Commission percent" style="width:60px;padding:6px"/>%
            <button class="btn btn-green btn-sm">Save</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
