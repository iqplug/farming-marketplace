<?php
// Admin section: go-live checklist (v12). Read-only: every check looks at the server now. Included by admin/index.php.
$glChecks = \IqpBox\Support\GoLive::checks();
$glSum = \IqpBox\Support\GoLive::summary($glChecks);
$glIcon = ['ok' => '✅', 'warn' => '⚠️', 'fail' => '❌'];
$glGroups = [];
foreach ($glChecks as $c) $glGroups[$c['group']][] = $c;
?>
<div class="page-title">🚦 Go-live checklist</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">
  <?= (int)$glSum['ok'] ?> ready · <?= (int)$glSum['warn'] ?> to improve · <?= (int)$glSum['fail'] ?> to fix before taking real money.
  This page only reads settings; it never shows a key or password. Refresh it after each fix.
</p>
<?php foreach ($glGroups as $group => $rows): ?>
  <div class="card" style="padding:18px;margin-bottom:16px">
    <h3 style="margin:0 0 10px;font-size:15px;color:#1B1D1A"><?= h($group) ?></h3>
    <table>
      <tbody>
      <?php foreach ($rows as $c): ?>
        <tr>
          <td style="width:28px;font-size:16px" aria-label="<?= h($c['status']) ?>"><?= $glIcon[$c['status']] ?? '' ?></td>
          <td style="width:240px;font-weight:600;color:#1B1D1A"><?= h($c['label']) ?></td>
          <td style="color:#1B1D1A;font-size:13px;white-space:normal"><?= h($c['detail']) ?>
            <?php if ($c['status'] !== 'ok' && $c['fix'] !== ''): ?><div style="color:#5E655C;font-size:12px;margin-top:3px">Fix: <?= h($c['fix']) ?></div><?php endif; ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endforeach; ?>
<?php $glHealth = \IqpBox\Services\HealthService::all(); ?>
<div class="card" style="padding:18px;margin-bottom:16px">
  <h3 style="margin:0 0 4px;font-size:15px;color:#1B1D1A">Health watch (every 10 minutes)</h3>
  <?php if (!$glHealth): ?>
    <p style="color:#5E655C;font-size:13px;margin:0">Not running yet. Add the cron job: <code>*/10 * * * * php <?= h(dirname(__DIR__, 2)) ?>/cron/health.php</code></p>
  <?php else: ?>
  <p style="color:#5E655C;font-size:12px;margin:0 0 8px">You get one email (and a text if SMS is set up) when a check starts failing, and one when it is fixed.</p>
  <table><tbody>
  <?php foreach ($glHealth as $hc): ?>
    <tr><td style="width:28px"><?= $glIcon[$hc['status']] ?? '' ?></td><td style="width:200px;font-weight:600"><?= h($hc['check_key']) ?></td>
        <td style="font-size:13px;white-space:normal"><?= h($hc['detail']) ?></td><td style="font-size:12px;color:#5E655C"><?= h($hc['updated_at']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
  <?php endif; ?>
</div>
<div class="card" style="padding:18px">
  <h3 style="margin:0 0 8px;font-size:15px;color:#1B1D1A">Done by hand (this page cannot check them)</h3>
  <ol style="margin:0;padding-left:20px;font-size:13px;color:#1B1D1A;line-height:1.8">
    <li>Make one small real payment with Paystack and one with Flutterwave, then refund them from Admin → Orders.</li>
    <li>Send a test SMS and a test email from Admin → Settings to your own phone and Gmail; check the email is not in spam.</li>
    <li>Open Farm World on a mid-range Android phone for two minutes; its frame rate appears in Admin → Farm World speed.</li>
    <li>Verify iqpbox.com in Google Search Console and submit https://iqpbox.com/sitemap.xml.</li>
    <li>Rotate every key or password that was ever pasted into a chat or email.</li>
  </ol>
</div>
