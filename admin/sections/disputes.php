<?php
// Admin section: disputes (included by admin/index.php; shares its variables)
      $disputes = \DB::fetchAll('SELECT d.*,o.order_ref,u.name AS opened_name,a.name AS against_name FROM disputes d JOIN orders o ON o.id=d.order_id JOIN users u ON u.id=d.opened_by LEFT JOIN users a ON a.id=d.against_user_id ORDER BY d.created_at DESC LIMIT 120');
    ?>
    <div class="page-title">⚖️ Dispute Center</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Order</th><th>Opened By</th><th>Against</th><th>Category</th><th>Subject</th><th>Status</th><th>Resolution</th></tr></thead>
        <tbody>
        <?php foreach($disputes as $d): ?>
          <tr>
            <td style="color:#12633A"><?=h($d['order_ref'])?></td><td><?=h($d['opened_name'])?></td><td><?=h($d['against_name']??'N/A')?></td>
            <td><?=h($d['category'])?></td><td style="max-width:220px"><?=h($d['subject'])?></td><td><span class="badge badge-yellow"><?=h($d['status'])?></span></td>
            <td><form method="POST" style="display:grid;grid-template-columns:1fr auto;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="dispute_status"/><input type="hidden" name="did" value="<?=$d['id']?>"/><select name="status" aria-label="Decision for dispute #<?= (int)$d['id'] ?>" class="form-input" style="margin:0;padding:6px 8px;font-size:13px;min-height:36px"><?php foreach(array_merge([$d['status']], \IqpBox\Support\StateMachine::allowed('dispute', (string)$d['status'])) as $s): ?><option value="<?=$s?>" <?=$d['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button><input name="resolution_note" aria-label="Resolution note for dispute #<?= (int)$d['id'] ?>" class="form-input" placeholder="Resolution note" style="grid-column:1/-1;margin:0" value="<?=h($d['resolution_note']??'')?>"/></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
