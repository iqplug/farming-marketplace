<?php
// Admin section: newsletter (included by admin/index.php; shares its variables)
      $subs = \DB::fetchAll("SELECT * FROM newsletter_subscribers WHERE status='active' ORDER BY subscribed_at DESC LIMIT 100");
    ?>
    <div class="page-title">📧 Newsletter</div>
    <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;margin-bottom:20px">
      <div class="card" style="overflow:hidden">
        <div style="padding:14px 18px;border-bottom:1px solid #E2E6DF;display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:700;color:#1B1D1A">Subscribers (<?=count($subs)?> of <?=$stats['subscribers']?>)</span>
          <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="newsletter_export"/><button class="btn btn-blue btn-sm">⬇ Export CSV</button></form>
        </div>
        <table>
          <thead><tr><th>Email</th><th>Subscribed</th></tr></thead>
          <tbody>
          <?php foreach($subs as $s): ?>
          <tr>
            <td style="color:#1B1D1A"><?=h($s['email'])?></td>
            <td style="color:#5E655C;font-size:13px"><?=date('d M Y H:i',strtotime($s['subscribed_at']))?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="card" style="padding:22px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px">📤 Send Newsletter</h3>
        <div class="flash flash-info" style="font-size:12px">Sends plain text email to all <?=$stats['subscribers']?> active subscribers.</div>
        <form method="POST" style="margin-top:12px">
          <?=csrfField()?><input type="hidden" name="act" value="send_newsletter"/>
          <label class="form-label">Subject *</label><input aria-label="Subject" class="form-input" name="subject" placeholder="Weekly Market Prices — IQP Farms" required/>
          <label class="form-label">Body *</label><textarea aria-label="Body" class="form-input" name="body" rows="8" placeholder="Write your newsletter content here…" required></textarea>
          <button class="btn btn-green" style="width:100%;padding:12px" onclick="return confirm('Send to <?=$stats['subscribers']?> subscribers?')">Send Newsletter →</button>
        </form>
      </div>
    </div>

    <?php
