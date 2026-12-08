<?php
// Admin section: Farm World speed on visitors' real devices (v12). Read-only. Included by admin/index.php.
$wpSum = \IqpBox\Services\WorldPerfService::summary();
$wpRecent = \IqpBox\Services\WorldPerfService::recent(40);
?>
<div class="page-title">📱 Farm World speed</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">
  Each visit sends one anonymous report after about a minute: device kind, system, browser, graphics chip and frames per second.
  30 fps or more feels smooth; under 20 feels choppy. No names, accounts or IP addresses are stored.
</p>
<div class="card" style="padding:18px;margin-bottom:16px">
  <h3 style="margin:0 0 10px;font-size:15px;color:#1B1D1A">Last 30 days by device</h3>
  <?php if (!$wpSum): ?>
    <p style="color:#5E655C;font-size:13px;margin:0">No reports yet. They arrive as people open Farm World.</p>
  <?php else: ?>
  <table>
    <thead><tr><th>Device</th><th>System</th><th>Quality</th><th>Visits</th><th>Average fps</th><th>Worst 5%</th><th>Smooth</th><th>Choppy</th></tr></thead>
    <tbody>
    <?php foreach ($wpSum as $r): ?>
      <tr><td><?= h($r['device']) ?></td><td><?= h($r['os']) ?></td><td><?= h($r['quality']) ?></td><td><?= (int)$r['n'] ?></td>
          <td><?= h($r['fps']) ?></td><td><?= h($r['worst']) ?></td><td><?= (int)$r['smooth'] ?></td><td><?= (int)$r['choppy'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <?php endif; ?>
</div>
<?php if ($wpRecent): ?>
<div class="card" style="padding:18px">
  <h3 style="margin:0 0 10px;font-size:15px;color:#1B1D1A">Latest reports</h3>
  <table>
    <thead><tr><th>When</th><th>Device</th><th>Browser</th><th>Graphics</th><th>Cores</th><th>Memory</th><th>Quality</th><th>fps</th><th>Worst</th></tr></thead>
    <tbody>
    <?php foreach ($wpRecent as $r): ?>
      <tr><td><?= h($r['created_at']) ?></td><td><?= h($r['device'] . ' · ' . $r['os']) ?></td><td><?= h($r['browser']) ?></td>
          <td style="white-space:normal;max-width:220px"><?= h($r['gpu'] ?: '—') ?></td><td><?= h($r['cores'] ?? '—') ?></td>
          <td><?= $r['memory_gb'] !== null ? h($r['memory_gb']) . ' GB' : '—' ?></td><td><?= h($r['quality']) ?></td>
          <td><?= h($r['fps_median']) ?></td><td><?= h($r['fps_low']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php endif; ?>
