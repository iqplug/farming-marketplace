<?php
// v15.0 IQP Rider admin: check applications (NIN, ID photo, selfie), approve / reject with a reason / suspend,
// set the delivery rates, and see recent deliveries. Design: docs/superpowers/specs/2026-12-18-iqp-rider-design.md
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
requireAdmin('/admin/login.php');
use IqpBox\Services\RiderService as R;
$me = auth();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = (string)($_POST['act'] ?? ''); $id = (int)($_POST['id'] ?? 0);
    try {
        if ($act === 'approve') { R::review((int)$me['id'], $id, true); flash('success', 'Approved. The rider was notified.'); }
        elseif ($act === 'reject') { R::review((int)$me['id'], $id, false, (string)($_POST['reason'] ?? '')); flash('success', 'Sent back with your reason.'); }
        elseif ($act === 'phone_ok') { R::staffConfirmPhone((int)$me['id'], $id); flash('success', 'Phone marked as confirmed. The rider was notified.'); }
        elseif ($act === 'suspend') { R::suspend((int)$me['id'], $id, (string)($_POST['reason'] ?? '')); flash('success', 'Suspended.'); }
        elseif ($act === 'rates') { R::saveSettings($_POST, (int)$me['id']); \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('rider_rates_reviewed','1') ON DUPLICATE KEY UPDATE setting_value='1'"); flash('success', 'Rates saved.'); }
    } catch (\DomainException $e) { flash('error', $e->getMessage()); }
    catch (\Throwable $e) { error_log('admin riders: ' . $e->getMessage()); flash('error', 'Could not save. Nothing changed.'); }
    redirect('/admin/riders.php' . (isset($_GET['status']) ? '?status=' . rawurlencode((string)$_GET['status']) : ''));
}

$status = in_array($_GET['status'] ?? 'applied', ['applied', 'approved', 'rejected', 'suspended', 'all'], true) ? ($_GET['status'] ?? 'applied') : 'applied';
$list = R::adminList($status);
$s = R::settings();
$reviewed = (\DB::fetch("SELECT setting_value v FROM app_settings WHERE setting_key='rider_rates_reviewed'")['v'] ?? '') === '1';
$jobs = R::adminJobs(60);
$showNin = (int)($_GET['nin'] ?? 0);
$flashes = getFlash();
$tok = h(csrfToken());
$counts = array_column(\DB::fetchAll('SELECT status, COUNT(*) n FROM riders GROUP BY status'), 'n', 'status');
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>IQP Riders · IQP Admin</title>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
body{margin:0;font-family:system-ui,sans-serif;background:#F3F5F1;color:#1B1D1A}
.w{max-width:1100px;margin:0 auto;padding:24px 16px 60px}a{color:#0D4D2C}
h1{margin:0 0 4px}h2{margin:28px 0 10px}p.s{color:#5E655C;margin:0 0 16px}
.c{background:#fff;border:1px solid #E2E6DF;border-radius:14px;padding:14px;margin-bottom:10px;display:flex;gap:14px;flex-wrap:wrap}
.c img{width:220px;max-width:100%;height:160px;object-fit:cover;border-radius:8px;border:1px solid #E2E6DF}.c .t{flex:1;min-width:220px}
.btn{background:#12633A;color:#fff;border:0;border-radius:8px;padding:9px 14px;cursor:pointer;font:inherit}.btn.x{background:#C8341C}
input[type=text],input[type=number]{padding:8px;border:1px solid #c9d0c5;border-radius:8px;font:inherit}
.f{padding:10px 14px;border-radius:10px;margin-bottom:12px}.f.success{background:#E2E6DF}.f.error{background:#FBEAE6}.warn{background:#FFF4CC;padding:10px 14px;border-radius:10px}
table{width:100%;border-collapse:collapse;font-size:14px;background:#fff}td,th{padding:8px;border-bottom:1px solid #E2E6DF;text-align:left}
.tabs a{display:inline-block;padding:6px 12px;border-radius:999px;margin-right:6px;text-decoration:none;border:1px solid #12633A}.tabs a.on{background:#12633A;color:#fff}
.rates label{display:inline-block;margin:0 14px 10px 0}
</style></head><body>
<?php include __DIR__ . '/partials/top.php'; ?><div class="w">
<a href="/admin/">← Admin</a>
<h1>🛵 IQP Riders</h1><p class="s">Riders collect goods from sellers' pickup points and deliver them; the buyer pays the fee at checkout and it is earned when the buyer's code is entered. <a href="<?= h(riderUrl()) ?>" target="_blank" rel="noopener">Open the rider app (<?= h(parse_url(riderUrl(), PHP_URL_HOST)) ?>)</a></p>
<?php foreach ($flashes as $f): ?><div class="f <?= h($f['type']) ?>"><?= h($f['msg']) ?></div><?php endforeach; ?>

<h2>Delivery rates</h2>
<?php if (!$reviewed): ?><p class="warn">These are starting values, not market rates. Check them against what riders in your cities charge, then save.</p><?php endif; ?>
<form method="post" class="rates"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="rates">
<label>Base fee (₦) <input type="number" name="base_fee" min="0" step="10" value="<?= h((string)$s['base_fee']) ?>"></label>
<label>Per km (₦) <input type="number" name="per_km" min="0" step="5" value="<?= h((string)$s['per_km']) ?>"></label>
<label>Longest trip (km) <input type="number" name="max_km" min="1" step="1" value="<?= h((string)$s['max_km']) ?>"></label>
<label>Road allowance (× straight line) <input type="number" name="road_factor" min="1" max="3" step="0.05" value="<?= h((string)$s['road_factor']) ?>"></label>
<label>Deliveries a rider may carry at once <input type="number" name="max_active" min="1" max="20" step="1" value="<?= h((string)$s['max_active']) ?>"></label>
<p class="s" style="flex-basis:100%">Large loads (over <?= \IqpBox\Services\RiderService::LARGE_KG ?> kg of kg/litre items) go to riders with a van or truck. Leave the base fee at 0 to keep large loads off IQP Rider.</p>
<label>Large load base fee (₦) <input type="number" name="large_base_fee" min="0" step="100" value="<?= h((string)$s['large_base_fee']) ?>"></label>
<label>Large load per km (₦) <input type="number" name="large_per_km" min="0" step="10" value="<?= h((string)$s['large_per_km']) ?>"></label>
<br><button class="btn">Save rates</button></form>
<p class="s">Example: a 6 km trip costs ₦<?= number_format($s['base_fee'] + $s['per_km'] * 6, 2) ?> today.</p>

<h2>Riders</h2>
<p class="tabs"><?php foreach (['applied' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Sent back', 'suspended' => 'Suspended', 'all' => 'All'] as $k => $l): ?>
<a href="?status=<?= $k ?>" class="<?= $status === $k ? 'on' : '' ?>"><?= $l ?><?= $k !== 'all' ? ' (' . (int)($counts[$k] ?? 0) . ')' : '' ?></a><?php endforeach; ?></p>
<?php foreach ($list as $r): $uid = (int)$r['user_id']; ?>
<div class="c">
  <a href="/api/rider.php?action=doc&amp;rider=<?= $uid ?>&amp;which=id_photo" target="_blank" rel="noopener"><img src="/api/rider.php?action=doc&amp;rider=<?= $uid ?>&amp;which=id_photo" alt="ID photo of <?= h($r['name']) ?>" loading="lazy"></a>
  <a href="/api/rider.php?action=doc&amp;rider=<?= $uid ?>&amp;which=selfie" target="_blank" rel="noopener"><img src="/api/rider.php?action=doc&amp;rider=<?= $uid ?>&amp;which=selfie" alt="Selfie of <?= h($r['name']) ?>" loading="lazy"></a>
  <div class="t"><b><?= h($r['name']) ?></b> · <?= h($r['status']) ?><br>
    <?= h($r['email']) ?> · <?= h((string)$r['phone']) ?> · <?= $r['phone_verified_at'] ? 'phone confirmed' : '<b>phone not confirmed</b>' ?><br>
    NIN ending <?= h($r['nin_last4']) ?> · <?php if ($showNin === $uid): $n = R::ninFor($uid); ?><b><?= h($n ?? 'cannot be read (APP_KEY changed?)') ?></b><?php else: ?><a href="?status=<?= h($status) ?>&amp;nin=<?= $uid ?>">show full NIN</a><?php endif; ?><br>
    <?= h(R::VEHICLES[$r['vehicle']] ?? $r['vehicle']) ?><?= $r['plate'] ? ' · ' . h($r['plate']) : '' ?> · <?= h($r['state']) ?><?= $r['lga'] ? ', ' . h($r['lga']) : '' ?><br>
    Applied <?= h($r['created_at']) ?> · <?= (int)$r['deliveries'] ?> deliveries<?= $r['reject_reason'] ? '<br>Reason: ' . h($r['reject_reason']) : '' ?>
    <p>
    <?php if (!$r['phone_verified_at'] && $r['phone']): ?><form method="post" style="display:inline" onsubmit="return confirm('Did you call <?= h((string)$r['phone']) ?> and speak to <?= h($r['name']) ?>?')"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="phone_ok"><input type="hidden" name="id" value="<?= $uid ?>"><button class="btn">I called them: phone confirmed</button></form><?php endif; ?>
    <?php if ($r['status'] !== 'approved'): ?><form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="approve"><input type="hidden" name="id" value="<?= $uid ?>"><button class="btn">Approve</button></form><?php endif; ?>
    <form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="id" value="<?= $uid ?>">
      <input type="text" name="reason" placeholder="Reason (the rider sees it)" aria-label="Reason" maxlength="255">
      <?php if ($r['status'] !== 'approved'): ?><button class="btn x" name="act" value="reject">Send back</button><?php else: ?><button class="btn x" name="act" value="suspend">Suspend</button><?php endif; ?>
    </form></p>
  </div>
</div>
<?php endforeach; if (!$list) echo '<p class="s">Nobody here.</p>'; ?>

<h2>Recent deliveries</h2>
<table><tr><th>#</th><th>Order</th><th>Seller</th><th>Rider</th><th>Status</th><th>Fee</th><th>km</th><th>Accepted</th><th>Picked up</th><th>Delivered</th><th>Earned</th></tr>
<?php foreach ($jobs as $j): ?><tr><td><?= (int)$j['id'] ?></td><td><?= h($j['order_ref']) ?></td><td><?= h($j['seller']) ?></td><td><?= h((string)$j['rider']) ?></td><td><?= h($j['status']) ?></td>
<td>₦<?= number_format((float)$j['fee'], 2) ?></td><td><?= h((string)$j['km']) ?></td><td><?= h((string)$j['accepted_at']) ?></td><td><?= h((string)$j['picked_up_at']) ?></td><td><?= h((string)$j['delivered_at']) ?></td><td><?= h((string)$j['earned_at']) ?></td></tr><?php endforeach; ?>
<?php if (!$jobs) echo '<tr><td colspan="11">No deliveries yet.</td></tr>'; ?></table>
</div></body></html>
