<?php
// Admin section: approvals and staff roles (v15.11; included by admin/index.php; shares its variables)
use IqpBox\Security\StaffAccess;
use IqpBox\Services\AdminApprovalService as Approvals;

$isCeo = StaffAccess::isCeo(auth());
$tab = in_array($_GET['tab'] ?? 'pending', ['pending', 'all'], true) ? ($_GET['tab'] ?? 'pending') : 'pending';
$rows = $isCeo ? Approvals::list($tab, 200) : Approvals::mine((int)auth()['id'], 50);
$staff = $isCeo ? \DB::fetchAll("SELECT id, name, email, role, staff_role, status FROM users WHERE role IN ('admin','superadmin') ORDER BY role DESC, name") : [];
$myRole = StaffAccess::staffRole(auth());
$badge = ['pending' => 'badge-gray', 'approved' => 'badge-green', 'declined' => 'badge-red', 'cancelled' => 'badge-gray'];
?>
<div class="page-title">🛡️ Approvals<?= $isCeo ? '' : ': your requests' ?></div>
<?php if ($isCeo): ?>
  <p style="color:#5E655C;font-size:14px;margin:0 0 14px">When a staff member pays out, releases or refunds escrow, decides a money dispute, marks a payment by hand, changes a role, an exchange rate, a crypto payment, a partner API key or rider pay, it waits here for you. Approve carries it out exactly as they sent it, as you; decline tells them your reason.</p>
  <p style="margin:0 0 14px"><a class="btn btn-sm <?= $tab === 'pending' ? 'btn-green' : '' ?>" href="?section=approvals&amp;tab=pending">Waiting</a> <a class="btn btn-sm <?= $tab === 'all' ? 'btn-green' : '' ?>" href="?section=approvals&amp;tab=all">History</a></p>
<?php else: ?>
  <p style="color:#5E655C;font-size:14px;margin:0 0 14px">Your role: <b><?= h($myRole ? StaffAccess::ROLES[$myRole][0] : 'All staff work') ?></b><?= $myRole ? ' — ' . h(StaffAccess::ROLES[$myRole][1]) : '' ?>. Money moves you make wait here until the CEO approves them.</p>
<?php endif; ?>

<div class="card" style="overflow-x:auto;margin-bottom:24px" tabindex="0" role="region" aria-label="Approval requests (scrolls sideways)">
  <table>
    <thead><tr><th>When</th><?php if ($isCeo): ?><th>Asked by</th><?php endif; ?><th>What</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$rows): ?><tr><td colspan="5" style="color:#5E655C;padding:18px">Nothing <?= $tab === 'pending' && $isCeo ? 'waiting for you' : 'here yet' ?>.</td></tr><?php endif; ?>
    <?php foreach ($rows as $a): ?>
      <tr>
        <td style="white-space:nowrap;font-size:13px;color:#5E655C"><?= h(date('d M H:i', strtotime((string)$a['created_at']))) ?></td>
        <?php if ($isCeo): ?><td><?= h($a['requester'] ?? '?') ?></td><?php endif; ?>
        <td style="max-width:460px"><?= h($a['summary']) ?><?php if ($a['note']): ?><div style="font-size:13px;color:#5E655C">Note: <?= h($a['note']) ?></div><?php endif; ?></td>
        <td><span class="badge <?= $badge[$a['status']] ?? 'badge-gray' ?>"><?= h($a['status']) ?></span><?php if (!empty($a['decider'])): ?><div style="font-size:12px;color:#5E655C">by <?= h($a['decider']) ?></div><?php endif; ?></td>
        <td style="white-space:nowrap">
          <?php if ($a['status'] === 'pending' && $isCeo && (int)$a['requested_by'] !== (int)auth()['id']): ?>
            <form method="post" style="display:inline-flex;gap:6px;flex-wrap:wrap;align-items:center"><?= csrfField() ?>
              <input type="hidden" name="act" value="approval_decide"><input type="hidden" name="approval_id" value="<?= (int)$a['id'] ?>">
              <label class="sr-only" for="note<?= (int)$a['id'] ?>">Note</label>
              <input id="note<?= (int)$a['id'] ?>" name="note" placeholder="Note (needed to decline)" style="width:180px">
              <button class="btn btn-green btn-sm" name="decision" value="approve" onclick="return confirm('Approve and carry this out now?')">Approve</button>
              <button class="btn btn-red btn-sm" name="decision" value="decline">Decline</button>
            </form>
          <?php elseif ($a['status'] === 'pending' && (int)$a['requested_by'] === (int)auth()['id']): ?>
            <form method="post" style="display:inline"><?= csrfField() ?><input type="hidden" name="act" value="approval_cancel"><input type="hidden" name="approval_id" value="<?= (int)$a['id'] ?>"><button class="btn btn-sm">Withdraw</button></form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>

<?php if ($isCeo): ?>
<div class="page-title" style="font-size:20px">👥 Admin team and roles</div>
<p style="color:#5E655C;font-size:14px;margin:0 0 10px">A role limits which admin pages a staff member sees. "All staff work" is how admin accounts worked before. The CEO-only pages (Settings, Go-live, Audit trail, AI, Business OS, Finance, HR) stay yours whatever you choose. To add a staff member, make their account an admin in Users first.</p>
<div class="card" style="overflow-x:auto" tabindex="0" role="region" aria-label="Admin team (scrolls sideways)">
  <table>
    <thead><tr><th>Name</th><th>Email</th><th>Account</th><th>Role</th></tr></thead>
    <tbody>
    <?php foreach ($staff as $s): ?>
      <tr>
        <td><?= h($s['name']) ?></td>
        <td style="font-size:13px"><?= h($s['email']) ?></td>
        <td><?= $s['role'] === 'superadmin' ? '<span class="badge badge-green">CEO</span>' : 'Staff admin' ?><?= strtolower((string)$s['status']) !== 'active' ? ' <span class="badge badge-gray">' . h($s['status']) . '</span>' : '' ?></td>
        <td>
          <?php if ($s['role'] === 'superadmin'): ?>Everything<?php else: ?>
          <form method="post" style="display:flex;gap:6px;align-items:center"><?= csrfField() ?>
            <input type="hidden" name="act" value="staff_role"><input type="hidden" name="uid" value="<?= (int)$s['id'] ?>">
            <label class="sr-only" for="sr<?= (int)$s['id'] ?>">Role for <?= h($s['name']) ?></label>
            <select id="sr<?= (int)$s['id'] ?>" name="staff_role">
              <option value="">All staff work</option>
              <?php foreach (StaffAccess::ROLES as $k => [$label, $what]): ?><option value="<?= h($k) ?>" <?= ($s['staff_role'] ?? '') === $k ? 'selected' : '' ?> title="<?= h($what) ?>"><?= h($label) ?></option><?php endforeach; ?>
            </select>
            <button class="btn btn-sm">Save</button>
          </form>
          <?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <ul style="margin:12px 18px;color:#5E655C;font-size:13px">
    <?php foreach (StaffAccess::ROLES as [$label, $what]): ?><li><b><?= h($label) ?>:</b> <?= h($what) ?></li><?php endforeach; ?>
  </ul>
</div>
<?php endif; ?>
