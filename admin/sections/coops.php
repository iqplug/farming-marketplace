<?php
// v13 C3: verify cooperatives (for example against their registration number) before others can join them.
$coRows = dbTableExists('cooperatives') ? \IqpBox\Services\CooperativeService::all() : [];
?>
<div class="page-title">🏛️ Cooperatives</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">Check each cooperative (registration with the state or CAC, or a visit) before verifying it. Members sell under their own accounts, so their orders, escrow and payouts stay separate.</p>
<div class="card" style="padding:0;overflow-x:auto"><table>
  <thead><tr><th>Name</th><th>State</th><th>Registration</th><th>Admin</th><th>Members</th><th>Status</th></tr></thead><tbody>
  <?php if (!$coRows): ?><tr><td colspan="6" style="color:#5E655C">No cooperatives yet.</td></tr><?php endif; ?>
  <?php foreach ($coRows as $c): ?><tr><td><?= h($c['name']) ?></td><td><?= h($c['state']) ?></td><td><?= h((string)$c['registration_no']) ?></td><td><?= h($c['admin_name']) ?><br><span style="font-size:13px;color:#5E655C"><?= h($c['admin_email']) ?></span></td><td><?= (int)$c['members'] ?></td>
    <td><form method="POST" style="margin:0"><?= csrfField() ?><input type="hidden" name="act" value="coop_verify"/><input type="hidden" name="id" value="<?= (int)$c['id'] ?>"/>
      <?php if ($c['verified_at']): ?><span class="badge badge-green">verified</span> <button class="btn btn-gray btn-sm" name="ok" value="0">Remove</button><?php else: ?><button class="btn btn-green btn-sm" name="ok" value="1">Verify</button><?php endif; ?></form></td></tr>
  <?php endforeach; ?></tbody></table></div>
