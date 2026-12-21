<?php
// Farm World admin: paid-ad review (approve / reject with automatic wallet refund), ad rate card, image moderation,
// billboards, stalls, payments and webhook log, manual reconciliation.
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/database.php';
requireAdmin('/admin/login.php');
\IqpBox\Security\StaffAccess::guardPage('world');

$world = new \IqpBox\Services\WorldService();
$me = auth();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = sanitize($_POST['act'] ?? '');
    $id = (int)($_POST['id'] ?? 0);
    try {
        if ($act === 'approve' || $act === 'reject') {
            $world->moderate(sanitize($_POST['kind'] ?? ''), $id, $act === 'approve');
            flash('success', $act === 'approve' ? 'Image approved.' : 'Image rejected and deleted.');
        } elseif ($act === 'end_board') {
            $world->cancelBoard($me, $id);
            flash('success', 'Billboard removed.');
        } elseif ($act === 'ad_approve') {
            \IqpBox\Services\AdService::approveBoard($id);
            flash('success', 'Billboard approved and live.');
        } elseif ($act === 'ad_reject') {
            flash('success', \IqpBox\Services\AdService::rejectBoard($id, mb_substr(trim((string)($_POST['reason'] ?? '')), 0, 120)));
        } elseif ($act === 'save_rates') {
            foreach ((array)($_POST['price'] ?? []) as $rid => $price) {
                \DB::run('UPDATE ad_rates SET price_per_day=?, active=?, is_placeholder=0 WHERE id=?', [max(0, round((float)$price, 2)), isset($_POST['active'][$rid]) ? 1 : 0, (int)$rid]);
            }
            \DB::run('INSERT INTO app_settings (setting_key,setting_value) VALUES ("ads_vat_percent",?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [(string)max(0, min(50, (float)($_POST['vat'] ?? 0)))]);
            flash('success', 'Prices saved. They are no longer marked provisional.');
        } elseif ($act === 'promo_end') {
            \DB::run("UPDATE world_promos SET status='ended', ends_at=NOW() WHERE id=? AND status='live'", [$id]);
            flash('success', 'Promotion ended (no refund).');
        } elseif ($act === 'osm_import') {
            $r = \IqpBox\Services\MarketImportService::fromOsm((int)($_POST['city_id'] ?? 0));
            flash('success', 'OpenStreetMap: ' . $r['found'] . ' named market(s) found, ' . $r['added'] . ' added as "to be confirmed", ' . $r['skipped'] . ' already listed or skipped.');
        } elseif ($act === 'market_save') {
            $name = trim(mb_substr((string)($_POST['name'] ?? ''), 0, 120));
            if ($name === '') throw new \InvalidArgumentException('Name required.');
            \DB::run('UPDATE world_markets SET name=?, verified=?, active=? WHERE id=?', [$name, isset($_POST['verified']) ? 1 : 0, isset($_POST['active']) ? 1 : 0, $id]);
            flash('success', 'Market saved.');
        } elseif ($act === 'report_dismiss') {
            \DB::run("UPDATE world_chat_reports SET status='dismissed' WHERE id=?", [$id]);
            flash('success', 'Report dismissed.');
        } elseif ($act === 'report_ban') {
            $r = \DB::fetch('SELECT author_id FROM world_chat_reports WHERE id=?', [$id]);
            if ($r) { \DB::run('INSERT INTO world_chat_bans (user_id,until_at,reason) VALUES (?,NOW() + INTERVAL 7 DAY,?) ON DUPLICATE KEY UPDATE until_at=NOW() + INTERVAL 7 DAY, reason=VALUES(reason)', [(int)$r['author_id'], 'reported message']);
              \DB::run('DELETE FROM world_chat WHERE user_id=?', [(int)$r['author_id']]); \DB::run("UPDATE world_chat_reports SET status='actioned' WHERE author_id=? AND status='open'", [(int)$r['author_id']]); }
            flash('success', 'Author muted for 7 days and their open messages removed.');
        } elseif ($act === 'reconcile') {
            $r = (new \IqpBox\Services\PaymentGatewayService())->reconcile();
            flash('success', 'Checked ' . $r['checked'] . ' pending payments: ' . $r['paid'] . ' confirmed, ' . $r['expired'] . ' expired, ' . $r['holds_released'] . ' ad holds released.');
        } elseif ($act === 'remove_stall') {
            $world->releaseStall($me, $id);
            flash('success', 'Stall removed.');
        }
    } catch (\Throwable $e) {
        if ($e instanceof \PDOException) error_log('admin world: ' . $e->getMessage());
        flash('error', $e instanceof \PDOException ? 'Could not save. Nothing changed.' : $e->getMessage());
    }
    redirect('/admin/world.php');
}

$pending = $world->pendingImages();
$review = \IqpBox\Services\AdService::reviewQueue();
$rates = \IqpBox\Services\AdService::rates();
$vat = \IqpBox\Services\AdService::vatPercent();
$payments = \DB::fetchAll('SELECT i.reference,i.gateway,i.purpose,i.amount,i.status,i.last_error,i.created_at,i.paid_at,u.name FROM payment_intents i LEFT JOIN users u ON u.id=i.user_id ORDER BY i.id DESC LIMIT 40');
$events = \DB::fetchAll('SELECT gateway,event_type,reference,result,received_at FROM payment_events ORDER BY id DESC LIMIT 25');
$promos = \DB::fetchAll("SELECT p.*,s.title AS stall,u.name AS seller FROM world_promos p JOIN world_stalls s ON s.id=p.stall_id JOIN users u ON u.id=p.seller_id WHERE p.status IN ('live','pending_payment') ORDER BY p.id DESC LIMIT 50");
$reports = \DB::fetchAll("SELECT r.*, (SELECT COUNT(*) FROM world_chat_reports r2 WHERE r2.author_id=r.author_id) AS times FROM world_chat_reports r WHERE r.status='open' ORDER BY r.id DESC LIMIT 100");
$unverified = \DB::fetchAll('SELECT m.id,m.name,m.verified,m.active,m.source,m.osm_id,c.name AS city,c.country,r.name AS region FROM world_markets m JOIN world_cities c ON c.id=m.city_id LEFT JOIN world_regions r ON r.code=c.region_code WHERE m.verified=0 OR m.active=0 ORDER BY c.country="Nigeria" DESC, c.country, r.name, c.name LIMIT 300');
$hasKeys = ['Paystack secret' => getenv('PAYSTACK_SECRET_KEY') !== false && getenv('PAYSTACK_SECRET_KEY') !== '', 'Flutterwave secret' => getenv('FLW_SECRET_KEY') !== false && getenv('FLW_SECRET_KEY') !== '', 'Flutterwave webhook hash' => getenv('FLW_SECRET_HASH') !== false && getenv('FLW_SECRET_HASH') !== ''];
$site = \IqpBox\Services\PaymentGatewayService::siteUrl();
$boards = \DB::fetchAll("SELECT b.*,u.name AS seller,m.name AS market FROM world_billboards b JOIN users u ON u.id=b.seller_id JOIN world_markets m ON m.id=b.market_id ORDER BY b.ends_at DESC LIMIT 100");
$stalls = \DB::fetchAll("SELECT s.id,s.title,s.visits,u.name AS seller,m.name AS market FROM world_stalls s JOIN users u ON u.id=s.seller_id JOIN world_markets m ON m.id=s.market_id ORDER BY s.id DESC LIMIT 100");
$flashes = getFlash();
$tok = h(csrfToken());
$btn = static function (string $act, int $id, string $label, string $kind = '', string $cls = 'btn') use ($tok): string {
    return '<form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="' . $tok . '"><input type="hidden" name="act" value="' . $act . '"><input type="hidden" name="id" value="' . $id . '">'
        . ($kind ? '<input type="hidden" name="kind" value="' . $kind . '">' : '') . '<button class="' . $cls . '">' . $label . '</button></form> ';
};
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Farm World moderation · IQP Admin</title>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
body{margin:0;font-family:system-ui,sans-serif;background:#F3F5F1;color:#0D4D2C}
.w{max-width:1100px;margin:0 auto;padding:24px 16px 60px}a{color:#0D4D2C}
h1{margin:0 0 4px}h2{margin:28px 0 10px;color:#1B1D1A}p.s{color:#0D4D2C;margin:0 0 16px}
.c{background:#F3F5F1;border:1px solid #12633A;border-radius:14px;padding:14px;margin-bottom:10px;display:flex;gap:14px;align-items:center;flex-wrap:wrap}
.c img{width:220px;max-width:100%;border-radius:8px;border:1px solid #12633A}.c .t{flex:1;min-width:200px}
.btn{background:#12633A;color:#fff;border:0;border-radius:8px;padding:8px 14px;cursor:pointer}.btn.x{background:#C8341C}
.f{padding:10px 14px;border-radius:10px;margin-bottom:12px}.f.success{background:#E2E6DF}.f.error{background:#FBEAE6}
table{width:100%;border-collapse:collapse;font-size:14px}td,th{padding:8px;border-bottom:1px solid #12633A;text-align:left}.m{color:#0D4D2C}
</style></head><body>
<?php include __DIR__ . '/partials/top.php'; ?><div class="w">
<a href="/admin/">← Admin</a>
<h1>🌍 Farm World moderation</h1><p class="s">Seller images stay hidden in the world until approved. <a href="/world/" target="_blank" rel="noopener">Open Farm World</a></p>
<?php foreach ($flashes as $f): ?><div class="f <?= h($f['type']) ?>"><?= h($f['msg']) ?></div><?php endforeach; ?>

<h2>Paid billboards waiting for review (<?= count($review) ?>)</h2>
<?php foreach ($review as $r): ?>
<div class="c"><?php if ($r['image_path']): ?><img src="/<?= h($r['image_path']) ?>" alt=""><?php endif; ?>
<div class="t"><b><?= h($r['headline']) ?></b><br><?= h((string)$r['body']) ?><br><span class="m"><?= h($r['seller']) ?> · <?= h($r['market']) ?> · board <?= (int)$r['slot'] + 1 ?> · <?= (int)$r['days'] ?> days · paid ₦<?= number_format((float)$r['price_total'], 2) ?> (<?= h((string)$r['paid_ref']) ?>)</span>
<?php if ($r['image_status'] === 'pending'): ?><br><span class="m">Image also needs approval below.</span><?php endif; ?></div>
<div><?= $btn('ad_approve', (int)$r['id'], 'Approve & go live') ?>
<form method="post" style="display:inline"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="ad_reject"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input name="reason" aria-label="Reason (shown to seller)" placeholder="Reason (shown to seller)" style="padding:7px;border-radius:8px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C"> <button class="btn x">Reject & refund</button></form></div></div>
<?php endforeach; if (!$review) echo '<p class="m">Nothing waiting.</p>'; ?>

<h2>Ad prices</h2>
<form method="post" class="c" style="display:block"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="save_rates">
<table><tr><th>Placement</th><th>₦ per day</th><th>On sale</th><th></th></tr>
<?php foreach ($rates as $r): ?><tr><td><?= h($r['label']) ?></td><td><input name="price[<?= (int)$r['id'] ?>]" aria-label="Price per day for <?= h($r['label']) ?>" type="number" min="0" step="50" value="<?= h((string)$r['price_per_day']) ?>" style="width:110px;padding:6px;border-radius:8px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C"></td>
<td><input type="checkbox" name="active[<?= (int)$r['id'] ?>]" aria-label="Offer <?= h($r['label']) ?>" <?= (int)$r['active'] ? 'checked' : '' ?>></td><td class="m"><?= (int)$r['is_placeholder'] ? 'provisional price (set by the installer)' : '' ?></td></tr><?php endforeach; ?>
</table><p>VAT % added to ad prices: <input name="vat" aria-label="VAT percent added to ad prices" type="number" min="0" max="50" step="0.5" value="<?= h((string)$vat) ?>" style="width:80px;padding:6px;border-radius:8px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C"> <button class="btn">Save prices</button></p></form>

<h2>Payments</h2>
<p class="m">Webhook URLs to paste in the gateway dashboards: <b><?= h($site) ?>/api/webhooks/paystack.php</b> and <b><?= h($site) ?>/api/webhooks/flutterwave.php</b>.
Keys present: <?php foreach ($hasKeys as $k => $ok) echo h($k) . ' ' . ($ok ? '✓' : '✗ missing') . ' · '; ?></p>
<?= $btn('reconcile', 0, 'Re-check pending payments now') ?>
<table><tr><th>Reference</th><th>For</th><th>Gateway</th><th>Amount</th><th>Status</th><th>User</th><th>Created</th><th>Note</th></tr>
<?php foreach ($payments as $p): ?><tr><td><?= h($p['reference']) ?></td><td><?= h($p['purpose']) ?></td><td><?= h($p['gateway']) ?></td><td>₦<?= number_format((float)$p['amount'], 2) ?></td><td><?= h($p['status']) ?></td><td><?= h((string)$p['name']) ?></td><td><?= h($p['created_at']) ?></td><td class="m"><?= h((string)$p['last_error']) ?></td></tr><?php endforeach; ?>
</table>
<h2>Webhook events</h2>
<table><tr><th>Received</th><th>Gateway</th><th>Event</th><th>Reference</th><th>Result</th></tr>
<?php foreach ($events as $e): ?><tr><td><?= h($e['received_at']) ?></td><td><?= h($e['gateway']) ?></td><td><?= h((string)$e['event_type']) ?></td><td><?= h((string)$e['reference']) ?></td><td><?= h((string)$e['result']) ?></td></tr><?php endforeach; if (!$events) echo '<tr><td colspan="5" class="m">None yet.</td></tr>'; ?>
</table>
<h2>Promotions (featured stalls, sponsored search)</h2>
<table><tr><th>Kind</th><th>Stall</th><th>Seller</th><th>Status</th><th>Ends</th><th>Views</th><th>Clicks</th><th></th></tr>
<?php foreach ($promos as $p): ?><tr><td><?= h($p['kind']) ?></td><td><?= h($p['stall']) ?></td><td><?= h($p['seller']) ?></td><td><?= h($p['status']) ?></td><td><?= h((string)$p['ends_at']) ?></td><td><?= (int)$p['impressions'] ?></td><td><?= (int)$p['clicks'] ?></td><td><?= $p['status'] === 'live' ? $btn('promo_end', (int)$p['id'], 'End', '', 'btn x') : '' ?></td></tr><?php endforeach; ?>
</table>

<h2>Reported messages (<?= count($reports) ?>)</h2>
<p class="m">Chat disappears 15 minutes after a conversation goes quiet; only reported messages are kept here, for 7 days.</p>
<table><tr><th>When</th><th>Author</th><th>Message</th><th>Reason</th><th></th></tr>
<?php foreach ($reports as $r): ?><tr><td><?= h($r['sent_at']) ?></td><td><?= h($r['author_name']) ?> <span class="m">(#<?= (int)$r['author_id'] ?>, reported <?= (int)$r['times'] ?>×)</span></td><td><?= h($r['body']) ?></td><td class="m"><?= h((string)$r['reason']) ?></td>
<td><?= $btn('report_dismiss', (int)$r['id'], 'Dismiss') ?><?= $btn('report_ban', (int)$r['id'], 'Mute 7 days', '', 'btn x') ?></td></tr><?php endforeach; if (!$reports) echo '<tr><td colspan="5" class="m">None.</td></tr>'; ?>
</table>

<h2>Add real markets from OpenStreetMap</h2>
<p class="m">Finds every market with a name in OpenStreetMap within 15 km of the city centre and adds the ones not listed yet, as "Name to be confirmed". Check each one below before ticking Verified. Data © OpenStreetMap contributors (ODbL).</p>
<form method="post" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="osm_import">
<label for="osm-city">City</label><select id="osm-city" name="city_id" style="padding:6px;border-radius:8px"><?php foreach (\DB::fetchAll('SELECT c.id, c.name, c.country, (SELECT COUNT(*) FROM world_markets m WHERE m.city_id=c.id) n FROM world_cities c WHERE c.lat IS NOT NULL ORDER BY c.country, c.name') as $oc): ?><option value="<?= (int)$oc['id'] ?>"><?= h($oc['name'] . ', ' . $oc['country'] . ' (' . $oc['n'] . ' markets)') ?></option><?php endforeach; ?></select>
<button class="btn">Find markets</button></form>

<h2>Market names to confirm (<?= count($unverified) ?>)</h2>
<p class="m">Markets added in v3 come from a curated list and show "Name to be confirmed" in the world until you tick Verified. Rename any that are wrong; untick Active to hide one. Use "Check on OpenStreetMap" to see whether the market exists where it says.</p>
<table><tr><th>Country · state · city</th><th>Market name</th><th>Verified</th><th>Active</th><th></th></tr>
<?php foreach ($unverified as $u): ?><tr><form method="post"><input type="hidden" name="csrf_token" value="<?= $tok ?>"><input type="hidden" name="act" value="market_save"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
<td><?= h($u['country']) ?> · <?= h((string)$u['region']) ?> · <?= h($u['city']) ?><br><a class="m" target="_blank" rel="noopener" href="https://www.openstreetmap.org/search?query=<?= rawurlencode($u['name'] . ', ' . $u['city'] . ', ' . $u['country']) ?>">Check on OpenStreetMap</a><?php $ou = \IqpBox\Services\MarketImportService::osmUrl($u['source'] ?? null, $u['osm_id'] ?? null); if ($ou): ?> · <a class="m" target="_blank" rel="noopener" href="<?= h($ou) ?>">OpenStreetMap entry</a><?php elseif (!empty($u['source'])): ?> · <span class="m">source: <?= h($u['source']) ?></span><?php endif; ?></td><td><input name="name" aria-label="Market name (ID <?= (int)$u['id'] ?>)" value="<?= h($u['name']) ?>" style="width:100%;padding:6px;border-radius:8px;border:1px solid #12633A;background:#F3F5F1;color:#0D4D2C"></td>
<td><input type="checkbox" name="verified" aria-label="Verified: <?= h($u['name']) ?>" <?= (int)$u['verified'] ? 'checked' : '' ?>></td><td><input type="checkbox" name="active" aria-label="Active: <?= h($u['name']) ?>" <?= (int)$u['active'] ? 'checked' : '' ?>></td><td><button class="btn">Save</button></td></form></tr><?php endforeach; ?>
</table>

<h2>Pending images (<?= count($pending['banners']) + count($pending['boards']) ?>)</h2>
<?php foreach (['banner' => $pending['banners'], 'board' => $pending['boards']] as $kind => $rows): foreach ($rows as $r): ?>
<div class="c"><img src="/<?= h($r['path']) ?>" alt="">
<div class="t"><b><?= $kind === 'banner' ? 'Stall banner' : 'Billboard' ?>:</b> <?= h($r['title']) ?><br><span class="m"><?= h($r['seller']) ?> · <?= h($r['email']) ?></span></div>
<div><?= $btn('approve', (int)$r['id'], 'Approve', $kind) ?><?= $btn('reject', (int)$r['id'], 'Reject', $kind, 'btn x') ?></div></div>
<?php endforeach; endforeach; if (!$pending['banners'] && !$pending['boards']) echo '<p class="m">Nothing waiting.</p>'; ?>

<h2>Billboards</h2>
<table><tr><th>Market</th><th>Slot</th><th>Headline</th><th>Seller</th><th>Ends</th><th>Views</th><th>Clicks</th><th></th></tr>
<?php foreach ($boards as $b): ?><tr><td><?= h($b['market']) ?> <span class="m">(<?= h($b['status']) ?>)</span></td><td><?= (int)$b["slot"] + 1 ?></td><td><?= h($b['headline']) ?></td><td><?= h($b['seller']) ?></td><td><?= h($b['ends_at']) ?></td><td><?= (int)$b['impressions'] ?></td><td><?= (int)$b['clicks'] ?></td><td><?= $btn('end_board', (int)$b['id'], 'Remove', '', 'btn x') ?></td></tr><?php endforeach; ?>
</table>

<h2>Claimed stalls</h2>
<table><tr><th>Stall</th><th>Seller</th><th>Market</th><th>Visits</th><th></th></tr>
<?php foreach ($stalls as $s): ?><tr><td><?= h($s['title']) ?></td><td><?= h($s['seller']) ?></td><td><?= h($s['market']) ?></td><td><?= (int)$s['visits'] ?></td><td><?= $btn('remove_stall', (int)$s['id'], 'Remove', '', 'btn x') ?></td></tr><?php endforeach; ?>
</table>
</div></body></html>
