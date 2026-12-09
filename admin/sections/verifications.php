<?php
// Admin section: verifications (included by admin/index.php; shares its variables)
      $verifications = \DB::fetchAll('SELECT sv.*,u.name,u.email,u.role FROM seller_verification sv JOIN users u ON u.id=sv.seller_id ORDER BY sv.updated_at DESC LIMIT 120');
    ?>
    <div class="page-title">✅ Seller Verifications</div>
    <?php $nafdacRows = \DB::fetchAll("SELECT p.id,p.name,p.nafdac_no,p.nafdac_status,u.name AS seller FROM products p JOIN users u ON u.id=p.seller_id WHERE p.status='active' ORDER BY FIELD(p.nafdac_status,'pending','none','rejected','approved'), p.name LIMIT 300"); ?>
    <div class="card" style="overflow-x:auto;margin-bottom:20px">
      <h3 style="margin:0 0 6px">NAFDAC numbers</h3>
      <p style="color:#5E655C;font-size:13px;margin:0 0 12px">A product shows "NAFDAC approved" only after you check its number on the NAFDAC register and approve it here.</p>
      <table>
        <thead><tr><th>Product</th><th>Seller</th><th>Status</th><th>NAFDAC number and decision</th></tr></thead>
        <tbody>
        <?php foreach ($nafdacRows as $np): ?>
          <tr><td><?= h($np['name']) ?></td><td><?= h($np['seller']) ?></td><td><?= h($np['nafdac_status']) ?></td>
            <td><form method="POST" style="display:flex;gap:6px;flex-wrap:wrap;margin:0"><?= csrfField() ?><input type="hidden" name="act" value="product_nafdac"/><input type="hidden" name="pid" value="<?= (int)$np['id'] ?>"/>
              <input name="nafdac_no" class="form-input" aria-label="NAFDAC number for <?= h($np['name']) ?>" value="<?= h((string)$np['nafdac_no']) ?>" placeholder="e.g. A1-1234" style="margin:0;width:120px;font-size:12px"/>
              <select name="nafdac_status" class="form-input" aria-label="Decision" style="margin:0;width:120px;font-size:12px"><?php foreach (\IqpBox\Services\VerificationService::NAFDAC_STATUSES as $ns): ?><option value="<?= $ns ?>" <?= $np['nafdac_status'] === $ns ? 'selected' : '' ?>><?= ucfirst($ns) ?></option><?php endforeach; ?></select>
              <button class="btn btn-blue btn-sm">Save</button></form></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Seller</th><th>Role</th><th>Company</th><th>CAC</th><th>Tax ID</th><th>Level</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($verifications as $v): ?>
          <tr>
            <td><div style="font-weight:600"><?=h($v['name'])?></div><div style="font-size:13px;color:#5E655C"><?=h($v['email'])?></div></td>
            <td><?=h($v['role'])?></td><td><?=h($v['company_name']??'—')?></td><td><?=h($v['cac_number']??'—')?></td><td><?=h($v['tax_id']??'—')?></td>
            <td><span class="badge badge-green"><?=h($v['verification_level'])?></span></td>
            <td><form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="verification_level"/><input type="hidden" name="seller_id" value="<?=$v['seller_id']?>"/><select name="verification_level" aria-label="Verification level for seller #<?= (int)($v['seller_id'] ?? $v['id'] ?? 0) ?>" class="form-input" style="margin:0;padding:4px 6px;font-size:13px"><?php foreach(['none','basic','premium'] as $s): ?><option value="<?=$s?>" <?=$v['verification_level']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
