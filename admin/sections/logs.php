<?php
// Admin section: logs (included by admin/index.php; shares its variables)
      $auditFilter = sanitize($_GET['audit_action'] ?? '');
      $audits = function_exists('dbTableExists') && dbTableExists('audit_trail')
        ? (class_exists(\IqpBox\Services\AuditTrailService::class)
            ? \IqpBox\Services\AuditTrailService::get()->listRecent(300, null, $auditFilter !== '' ? $auditFilter : null)
            : \DB::fetchAll('SELECT at.*, u.name AS actor_name FROM audit_trail at LEFT JOIN users u ON u.id=at.user_id ORDER BY at.created_at DESC LIMIT 300'))
        : [];
      $logs = \DB::fetchAll('SELECT al.*,u.name AS uname FROM activity_log al LEFT JOIN users u ON u.id=al.user_id ORDER BY al.created_at DESC LIMIT 100');
    ?>
    <div class="page-title">📋 Audit Trail</div>
    <p style="color:#5E655C;font-size:13px;margin-bottom:16px">Immutable record of changes — user, timestamp, IP, action, before &amp; after state.</p>
    <?php if (!empty($audits)): ?>
    <div class="card" style="overflow-x:auto;margin-bottom:24px" tabindex="0" role="region" aria-label="Audit records (scrolls sideways)">
      <div style="padding:14px 18px;border-bottom:1px solid #E2E6DF;font-weight:700;color:#1B1D1A">Audit Records (<?= count($audits) ?>)</div>
      <table tabindex="0" aria-label="Log entries">
        <thead><tr><th>Time</th><th>User</th><th>IP</th><th>Action</th><th>Entity</th><th>Before</th><th>After</th></tr></thead>
        <tbody>
        <?php foreach($audits as $a):
          $before = $a['before_json'] ? json_decode((string)$a['before_json'], true) : null;
          $after = $a['after_json'] ? json_decode((string)$a['after_json'], true) : null;
          $beforeStr = $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : '—';
          $afterStr = $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : '—';
        ?>
        <tr>
          <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M Y H:i',strtotime($a['created_at']))?></td>
          <td><?=h($a['user_name'] ?? $a['actor_name'] ?? 'System')?></td>
          <td style="color:#5E655C;font-size:13px"><?=h($a['ip']??'')?></td>
          <td><span class="badge badge-green"><?=h($a['action'])?></span></td>
          <td style="font-size:13px;color:#0D4D2C"><?=h($a['entity_type'])?><?= $a['entity_id'] ? ' #'.h($a['entity_id']) : '' ?></td>
          <td style="color:#5E655C;font-size:13px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=h($beforeStr)?>"><?=h(mb_substr($beforeStr,0,80))?></td>
          <td style="color:#0D4D2C;font-size:13px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=h($afterStr)?>"><?=h(mb_substr($afterStr,0,80))?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="card" style="padding:24px;margin-bottom:24px;color:#5E655C;text-align:center">
      No audit records yet. Run <code>php scripts/migrate.php</code> to create the <code>audit_trail</code> table, then perform admin actions.
    </div>
    <?php endif; ?>
    <div class="page-title" style="font-size:18px;margin-top:8px">🗒️ Legacy Activity Log</div>
    <div class="card" style="overflow-x:auto" tabindex="0" role="region" aria-label="Legacy activity log (scrolls sideways)">
      <table tabindex="0" aria-label="Log entries">
        <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Detail</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach($logs as $l): ?>
        <tr>
          <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M Y H:i',strtotime($l['created_at']))?></td>
          <td><?=h($l['uname']??'Guest')?></td>
          <td><span class="badge badge-green"><?=h($l['action'])?></span></td>
          <td style="color:#5E655C;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($l['detail']??'—')?></td>
          <td style="color:#5E655C;font-size:13px"><?=h($l['ip']??'')?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
