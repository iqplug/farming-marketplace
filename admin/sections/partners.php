<?php
// Admin section: partner requests (pay later, cash advance, storage, inspection) and identity checks (v12 Later).
$pOn = \IqpBox\Services\PartnerService::enabled();
$pRows = dbTableExists('partner_requests') ? \IqpBox\Services\PartnerService::all(300) : [];
$idRows = dbTableExists('identity_checks') ? \DB::fetchAll('SELECT c.*, u.name, u.email FROM identity_checks c JOIN users u ON u.id=c.user_id ORDER BY c.id DESC LIMIT 100') : [];
?>
<div class="page-title">🤝 Partners</div>
<p style="color:#5E655C;font-size:13px;margin-top:-8px">
  Each service is switched on by naming the partner in .env (PARTNER_&lt;KIND&gt;_NAME and PARTNER_&lt;KIND&gt;_EMAIL).
  Requests are emailed to the partner; record their answer here and the user is told.
</p>
<div class="card" style="margin-bottom:16px">
  <?php foreach (\IqpBox\Services\PartnerService::KINDS as $k => $label): ?>
    <span class="badge <?= isset($pOn[$k]) ? 'badge-green' : 'badge-gray' ?>" style="margin-right:6px"><?= h($label) ?>: <?= isset($pOn[$k]) ? h($pOn[$k]) : 'off (PARTNER_' . strtoupper($k) . '_NAME / _EMAIL)' ?></span>
  <?php endforeach; ?>
  <span class="badge <?= \IqpBox\Services\IdentityService::enabled() ? 'badge-green' : 'badge-gray' ?>">ID checks (NIN, BVN, passport, licence, voter's card): <?= \IqpBox\Services\IdentityService::enabled() ? 'Dojah' : 'off (DOJAH_APP_ID / DOJAH_SECRET_KEY)' ?></span>
</div>
<div class="card" style="padding:0;overflow-x:auto;margin-bottom:16px">
  <table>
    <thead><tr><th>#</th><th>When</th><th>Service</th><th>Who</th><th>Amount / order</th><th>Details</th><th>Partner</th><th>Status and answer</th></tr></thead>
    <tbody>
    <?php if (!$pRows): ?><tr><td colspan="8" style="color:#5E655C">No requests yet.</td></tr><?php endif; ?>
    <?php foreach ($pRows as $r): $det = json_decode((string)$r['details_json'], true) ?: []; ?>
      <tr>
        <td><?= (int)$r['id'] ?></td><td style="font-size:12px"><?= h($r['created_at']) ?></td>
        <td><?= h(\IqpBox\Services\PartnerService::KINDS[$r['kind']] ?? $r['kind']) ?></td>
        <td><?= h($r['name']) ?><br><span style="font-size:13px;color:#5E655C"><?= h($r['email']) ?></span></td>
        <td><?= $r['amount'] !== null ? '₦' . h(number_format((float)$r['amount'], 2)) : '' ?> <?= h((string)$r['order_ref']) ?></td>
        <td style="font-size:12px;white-space:normal;max-width:220px"><?php foreach ($det as $k => $v): ?><?= h($k) ?>: <?= h(is_scalar($v) ? (string)$v : json_encode($v)) ?><br><?php endforeach; ?></td>
        <td><?= h($r['partner']) ?></td>
        <td>
          <form method="POST" style="margin:0;display:flex;gap:4px;flex-wrap:wrap"><?= csrfField() ?>
            <input type="hidden" name="act" value="partner_update"/><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"/>
            <select name="status" aria-label="Status"><?php foreach (['sent', 'approved', 'declined', 'done', 'withdrawn'] as $s): ?><option <?= $r['status'] === $s ? 'selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select>
            <input name="note" aria-label="Staff note for request #<?= (int)$r['id'] ?>" value="<?= h((string)$r['staff_note']) ?>" placeholder="Partner's answer" aria-label="Note for the user" style="width:160px;padding:6px"/>
            <button class="btn btn-green btn-sm">Save</button>
          </form>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<div class="card" style="padding:0;overflow-x:auto">
  <table>
    <thead><tr><th>When</th><th>User</th><th>ID</th><th>Result</th><th>Name score</th></tr></thead>
    <tbody>
    <?php if (!$idRows): ?><tr><td colspan="5" style="color:#5E655C">No identity checks yet.</td></tr><?php endif; ?>
    <?php foreach ($idRows as $c): ?>
      <tr><td style="font-size:12px"><?= h($c['created_at']) ?></td><td><?= h($c['name']) ?> <span style="font-size:13px;color:#5E655C"><?= h($c['email']) ?></span></td>
        <td><?= h(\IqpBox\Support\IdTypes::short($c['id_type'])) ?> …<?= h($c['id_last4']) ?></td>
        <td><span class="badge <?= $c['result'] === 'match' ? 'badge-green' : ($c['result'] === 'no_match' ? 'badge-red' : 'badge-gray') ?>"><?= h(str_replace('_', ' ', $c['result'])) ?></span></td>
        <td><?= $c['name_score'] !== null ? (int)$c['name_score'] . '%' : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<?php $apiKeys = \IqpBox\Services\PartnerApiService::keys(); $newKey = $_SESSION['new_api_key'] ?? null; unset($_SESSION['new_api_key']); ?>
<h3 style="margin:22px 0 8px">Partner API keys</h3>
<p style="color:#5E655C;font-size:13px;margin:0 0 10px">
  Read-only access to live listings and checked prices at <code>/api/v1/partner.php?resource=products</code> or <code>?resource=prices</code>,
  with the key in the <code>X-API-Key</code> header. No buyer, seller contact or order data. 600 requests an hour per key.
  <b>business totals</b> (<code>?resource=business&amp;topic=orders</code>) gives counts and naira sums only, for the owner's IQP voice
  assistant; tick it only on that key. <b>open disputes</b> (<code>?resource=support</code>) lets the assistant's support agent read open
  disputes (what was reported, the order and items, both sides by first name only, no contacts) to draft replies the owner approves.
</p>
<?php if ($newKey): ?>
  <div class="card" style="border:2px solid #12633A;margin-bottom:12px">Copy this key now; it will not be shown again:<br><code style="font-size:15px;word-break:break-all" data-new-key><?= h($newKey) ?></code></div>
<?php endif; ?>
<form method="POST" class="card" style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-bottom:12px"><?= csrfField() ?>
  <input type="hidden" name="act" value="api_key_create"/>
  <input name="name" placeholder="Partner name" aria-label="Partner name" required style="padding:6px;width:200px"/>
  <label><input type="checkbox" name="scopes[]" value="products" checked/> products</label>
  <label><input type="checkbox" name="scopes[]" value="prices" checked/> prices</label>
  <label title="Totals only, for the owner's IQP voice assistant: orders paid and their value, rider jobs, payouts paid, open disputes. No names or contacts."><input type="checkbox" name="scopes[]" value="business"/> business totals (IQP assistant only)</label>
  <label title="Open disputes for the IQP assistant's support agent: what was reported, the order and items, and both sides by role and first name only. No emails, phones, addresses or surnames."><input type="checkbox" name="scopes[]" value="support"/> open disputes (IQP assistant only)</label>
  <button class="btn btn-green btn-sm">Create key</button>
</form>
<div class="card" style="padding:0;overflow-x:auto">
  <table>
    <thead><tr><th>Partner</th><th>Key starts</th><th>May read</th><th>Last used</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php if (!$apiKeys): ?><tr><td colspan="6" style="color:#5E655C">No keys yet.</td></tr><?php endif; ?>
    <?php foreach ($apiKeys as $k): ?>
      <tr><td><?= h($k['name']) ?></td><td><code><?= h((string)$k['key_prefix']) ?>…</code></td><td><?= h($k['scopes']) ?></td><td style="font-size:12px"><?= h((string)$k['last_used_at']) ?></td>
        <td><span class="badge <?= $k['active'] ? 'badge-green' : 'badge-gray' ?>"><?= $k['active'] ? 'active' : 'revoked' ?></span></td>
        <td><?php if ($k['active']): ?><form method="POST" style="margin:0"><?= csrfField() ?><input type="hidden" name="act" value="api_key_revoke"/><input type="hidden" name="id" value="<?= (int)$k['id'] ?>"/><button class="btn btn-red btn-sm">Revoke</button></form><?php endif; ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
