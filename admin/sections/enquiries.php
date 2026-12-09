<?php
// Admin section: enquiries (included by admin/index.php; shares its variables)
      $enquiries = \DB::fetchAll('SELECT * FROM enquiries ORDER BY status="new" DESC, created_at DESC LIMIT 100');
    ?>
    <div class="page-title">📬 Enquiries</div>
    <?php if(empty($enquiries)): ?>
      <p style="color:#5E655C">No enquiries yet.</p>
    <?php else: ?>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Name</th><th>Email</th><th>Subject</th><th>Message</th><th>Status</th><th>Date</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($enquiries as $e):
          $bc=match($e['status']){'replied'=>'badge-green','read'=>'badge-blue',default=>'badge-yellow'};
        ?>
        <tr>
          <td style="font-weight:600"><?=h($e['name'])?></td>
          <td><a href="mailto:<?=h($e['email'])?>" style="color:#12633A"><?=h($e['email'])?></a></td>
          <td style="color:#0D4D2C;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($e['subject']??'—')?></td>
          <td style="max-width:220px;color:#5E655C;font-size:12px"><?=h(mb_substr($e['message'],0,80))?>…</td>
          <td><span class="badge <?=$bc?>"><?=ucfirst($e['status'])?></span></td>
          <td style="color:#5E655C;font-size:13px;white-space:nowrap"><?=date('d M Y',strtotime($e['created_at']))?></td>
          <td>
            <div style="display:flex;gap:3px">
              <?php if($e['status']==='new'): ?>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="mark_enquiry_read"/><input type="hidden" name="eid" value="<?=$e['id']?>"/><button class="btn btn-blue btn-sm">Read</button></form>
              <?php endif; ?>
              <a href="mailto:<?=h($e['email'])?>?subject=Re: <?=urlencode($e['subject']??'Your Enquiry')?>" class="btn btn-green btn-sm">Reply</a>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="delete_enquiry"/><input type="hidden" name="eid" value="<?=$e['id']?>"/><button class="btn btn-red btn-sm" onclick="return confirm('Delete?')">🗑</button></form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php
