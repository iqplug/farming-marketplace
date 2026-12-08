<?php
// Admin section: crm (included by admin/index.php; shares its variables)
      $crmEnabled = dbTableExists('crm_contacts');
      $crmSummary = $crmEnabled ? \DB::fetch(
        'SELECT COUNT(*) AS total,
                SUM(type = "lead") AS leads,
                SUM(type = "buyer") AS buyers,
                SUM(type = "client") AS clients,
                SUM(type = "supplier") AS suppliers
         FROM crm_contacts'
      ) : ['total'=>0,'leads'=>0,'buyers'=>0,'clients'=>0,'suppliers'=>0];
      $dueFollowups = dbTableExists('crm_followups') ? \DB::fetch('SELECT COUNT(*) AS n FROM crm_followups WHERE completed=0 AND due_at <= NOW()')['n'] ?? 0 : 0;
      $recentContacts = $crmEnabled ? \DB::fetchAll('SELECT id,name,type,pipeline_stage FROM crm_contacts ORDER BY created_at DESC LIMIT 10') : [];
    ?>
    <div class="page-title">🧾 CRM</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= h((string)$crmSummary['total']) ?></div><div class="stat-lbl">CRM contacts</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$crmSummary['leads']) ?></div><div class="stat-lbl">Leads</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$crmSummary['buyers']) ?></div><div class="stat-lbl">Buyers</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$dueFollowups) ?></div><div class="stat-lbl">Due follow-ups</div></div>
    </div>
    <?php if ($crmEnabled): ?>
    <div class="card" style="margin-bottom:20px;overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#1B1D1A">Recent CRM Contacts</span><a href="../admin/crm.php" class="btn btn-blue btn-sm">Open CRM</a></div>
      <table>
        <thead><tr><th>Name</th><th>Type</th><th>Pipeline</th><th>Action</th></tr></thead>
        <tbody>
          <?php if (empty($recentContacts)): ?>
            <tr><td colspan="4" style="color:#5E655C">No CRM contacts found.</td></tr>
          <?php else: foreach ($recentContacts as $contact): ?>
            <tr>
              <td><?= h($contact['name']) ?></td>
              <td><?= h(ucfirst($contact['type'])) ?></td>
              <td><?= h(ucfirst($contact['pipeline_stage'])) ?></td>
              <td><a href="crm.php?id=<?= h((string)$contact['id']) ?>" class="btn btn-sm btn-outline">View</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="flash flash-error">CRM is unavailable. Import the latest schema to enable CRM contacts, notes, and follow-ups.</div>
    <?php endif; ?>

    <?php
