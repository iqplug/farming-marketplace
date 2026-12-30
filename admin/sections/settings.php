<?php
// Admin section: settings (included by admin/index.php; shares its variables)
      $isCeo = (auth()['role'] ?? '') === 'superadmin';
      $phpVersion = phpversion();
      $dbName = \DB::fetch('SELECT DATABASE() AS db')['db'] ?? 'Unavailable';
      $serverSoftware = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
      $dbSize = 0;
      try { $dbSize = (float)(\DB::fetch("SELECT ROUND(SUM(data_length+index_length)/1048576,1) AS mb FROM information_schema.TABLES WHERE table_schema=DATABASE()")['mb'] ?? 0); } catch (\Throwable) {}
      $excCount = 0; $excFile = dirname(__DIR__, 2).'/storage/logs/exceptions.log';
      if (is_file($excFile)) { $excCount = count(file($excFile)); }
      $S = [];
      if (dbTableExists('app_settings')) { foreach (\DB::fetchAll('SELECT setting_key,setting_value FROM app_settings') as $row) { $S[$row['setting_key']] = $row['setting_value']; } }
      $sv = fn($k,$d='') => h($S[$k] ?? $d);
    ?>
    <div class="page-title">⚙️ Settings</div>
    <div class="stat-grid">
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">🐘</div><div class="stat-val" style="color:#12633A"><?= h($phpVersion) ?></div><div class="stat-lbl">PHP Version</div></div>
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">🗄️</div><div class="stat-val" style="color:#1F5FA8"><?= h($dbSize) ?> MB</div><div class="stat-lbl">Database Size</div></div>
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">🖥️</div><div class="stat-val" style="color:#5B2C91;font-size:13px"><?= h(explode(' ',$serverSoftware)[0]) ?></div><div class="stat-lbl">Web Server</div></div>
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">⚠️</div><div class="stat-val" style="color:<?= $excCount>0?'#7A5A00':'#12633A' ?>"><?= h($excCount) ?></div><div class="stat-lbl">Logged Exceptions</div></div>
    </div>
    <?php if (!$isCeo): ?>
      <div class="card" style="padding:22px"><p style="color:#7A5A00;font-size:14px">⚠️ Settings are editable by the CEO (superadmin) account only. System health above is read-only.</p></div>
    <?php else: ?>
    <form method="POST" action="/admin/?section=settings">
      <?= csrfField() ?>
      <input type="hidden" name="act" value="save_settings"/>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">🏢 General</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Site Name</span><input name="site_name" value="<?= $sv('site_name','IQP Farms Limited') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Contact Email</span><input name="contact_email" type="email" value="<?= $sv('contact_email','admin@iqpbox.com') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">WhatsApp Number</span><input name="whatsapp_number" value="<?= $sv('whatsapp_number','2348148559017') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Homepage numbers: show a count only from</span><input name="stats_min_display" type="number" min="1" value="<?= $sv('stats_min_display','10') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Unpaid orders expire after (hours)</span><input name="order_expiry_hours" type="number" min="1" value="<?= $sv('order_expiry_hours','24') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Escrow releases this many days after shipping, if no problem is reported</span><input name="escrow_auto_release_days" type="number" min="1" value="<?= $sv('escrow_auto_release_days','7') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Extra features to show (comma list, normally empty; "farmpass" adds a Farm passport tab to sellers' dashboards)</span><input name="features_enabled" value="<?= $sv('features_enabled','') ?>" class="admin-input" style="width:100%"/></label>
        </div>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">🤖 AI Configuration</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px">
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Model</span><input name="ai_model" value="<?= $sv('ai_model','claude-sonnet-4-6') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Max Tokens</span><input name="ai_max_tokens" type="number" value="<?= $sv('ai_max_tokens','900') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Temperature</span><input name="ai_temperature" value="<?= $sv('ai_temperature','0.7') ?>" class="admin-input" style="width:100%"/></label>
        </div>
        <p style="color:#5E655C;font-size:13px;margin-top:10px">API key stays in server environment (<code>ANTHROPIC_API_KEY</code>), never in the database.</p>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">💳 Payment Gateways</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <?php foreach ([['gateway_paystack','Paystack','1'],['gateway_flutterwave','Flutterwave','1'],['gateway_wallet','IQPBox Wallet','1']] as [$gk,$gl,$gd]): ?>
          <label style="display:flex;align-items:center;gap:10px;background:#F3F5F1;border:1px solid #E2E6DF;border-radius:10px;padding:12px 14px;cursor:pointer">
            <input type="hidden" name="<?= $gk ?>" value="0"/>
            <input type="checkbox" name="<?= $gk ?>" value="1" <?= ($S[$gk] ?? $gd)==='1'?'checked':'' ?> style="width:18px;height:18px;accent-color:#12633A"/>
            <span style="color:#1B1D1A;font-size:14px;font-weight:600"><?= h($gl) ?></span>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:10px;font-size:15px">💰 IQP commission</h3>
        <p style="color:#5E655C;font-size:13px;margin-bottom:10px">Taken from the seller's money when escrow releases it (buyers pay the listed price). Shown to sellers in their payouts and in the Terms.</p>
        <label style="display:block;margin-bottom:18px">Commission (% of each sale) <input type="number" name="commission_percent" min="0" max="20" step="0.1" class="admin-input" value="<?= h((string)($S['commission_percent'] ?? '1')) ?>" style="max-width:120px"></label>
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:10px;font-size:15px">🔐 Sign-in codes on new devices</h3>
        <p style="color:#5E655C;font-size:13px;margin-bottom:10px">After the password, a phone or computer not used in the last 30 days asks for a 6-digit code: emailed by default, or from the person's authenticator app or a text if they chose that. Switch off only while email is not working.</p>
        <label style="display:block;margin-bottom:18px"><select name="login_verify" class="admin-input" aria-label="Sign-in codes on new devices"><option value="1" <?= ($S['login_verify'] ?? '1') !== '0' ? 'selected' : '' ?>>On (recommended)</option><option value="0" <?= ($S['login_verify'] ?? '1') === '0' ? 'selected' : '' ?>>Off</option></select></label>
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">📧 Email Delivery (SMTP)</h3>
        <p style="color:#5E655C;font-size:13px;margin-bottom:14px">Recommended: create <code>noreply@iqpbox.com</code> in cPanel → Email Accounts, then enter host <code>mail.iqpbox.com</code>, port 465 (SSL). Blank host = PHP mail() fallback (poor deliverability).</p>
        <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:12px;margin-bottom:12px">
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">SMTP Host</span><input name="smtp_host" value="<?= $sv('smtp_host') ?>" placeholder="mail.iqpbox.com" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Port</span><input name="smtp_port" value="<?= $sv('smtp_port','465') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Security</span>
            <select name="smtp_secure" class="admin-input" style="width:100%">
              <option value="ssl" <?= $sv('smtp_secure','ssl')==='ssl'?'selected':'' ?>>SSL (465)</option>
              <option value="tls" <?= $sv('smtp_secure')==='tls'?'selected':'' ?>>STARTTLS (587)</option>
            </select></label>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px">
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">SMTP Username</span><input name="smtp_user" value="<?= $sv('smtp_user') ?>" placeholder="noreply@iqpbox.com" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">SMTP Password</span><input name="smtp_pass" type="password" value="" placeholder="<?= $sv('smtp_pass')!=='' ? '•••••• (unchanged)' : 'enter password' ?>" class="admin-input" style="width:100%" autocomplete="new-password"/></label>
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">From</span><input name="smtp_from" value="<?= $sv('smtp_from') ?>" placeholder="IQP Farms Limited &lt;noreply@iqpbox.com&gt;" class="admin-input" style="width:100%"/></label>
        </div>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:16px;font-size:15px">🔔 Notifications</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:center">
          <label><span style="color:#0D4D2C;font-size:12px;display:block;margin-bottom:5px">Telegram Chat ID</span><input name="telegram_chat_id" value="<?= $sv('telegram_chat_id') ?>" class="admin-input" style="width:100%"/></label>
          <label style="display:flex;align-items:center;gap:10px;background:#F3F5F1;border:1px solid #E2E6DF;border-radius:10px;padding:12px 14px;cursor:pointer;margin-top:18px">
            <input type="hidden" name="email_notifications" value="0"/>
            <input type="checkbox" name="email_notifications" value="1" <?= ($S['email_notifications'] ?? '1')==='1'?'checked':'' ?> style="width:18px;height:18px;accent-color:#12633A"/>
            <span style="color:#1B1D1A;font-size:14px;font-weight:600">Email on order events</span>
          </label>
        </div>
      </div>
      <button type="submit" class="btn btn-green" style="padding:12px 28px;font-size:15px">💾 Save Settings</button>
    </form>
    <div class="card" style="padding:22px;margin-bottom:18px">
      <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:12px;font-size:15px">📨 Test & Recent Sends</h3>
      <form method="POST" style="display:flex;gap:8px;align-items:center;margin-bottom:14px;flex-wrap:wrap">
        <?= csrfField() ?>
        <input type="hidden" name="act" value="email_test"/>
        <input type="email" name="test_to" aria-label="Send a test email to" placeholder="you@iqpbox.com" class="admin-input" style="min-width:240px"/>
        <button class="btn btn-green btn-sm" type="submit">📧 Send test email</button>
        <span style="color:#5E655C;font-size:13px">Uses the SMTP settings above (save first).</span>
      </form>
      <?php $elog = dbTableExists('email_log') ? \DB::fetchAll('SELECT to_email, subject, status, error, created_at FROM email_log ORDER BY id DESC LIMIT 12') : []; ?>
      <?php if (!$elog): ?>
        <div style="color:#5E655C;font-size:12px">No emails sent yet — sends will be logged here with their delivery result.</div>
      <?php else: ?>
        <table style="width:100%;font-size:12px">
          <thead><tr><th style="text-align:left;color:#0D4D2C;padding:6px 8px">When</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">To</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Subject</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Status</th></tr></thead>
          <tbody>
          <?php foreach ($elog as $el): ?>
            <tr style="border-top:1px solid rgba(22,67,52,.4)">
              <td style="padding:6px 8px;color:#5E655C;white-space:nowrap"><?= date('d M H:i', strtotime($el['created_at'])) ?></td>
              <td style="padding:6px 8px;color:#1B1D1A"><?= h($el['to_email']) ?></td>
              <td style="padding:6px 8px;color:#1B1D1A;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($el['subject']) ?></td>
              <td style="padding:6px 8px"><?php if ($el['status']==='sent'): ?><span class="badge badge-green">sent</span><?php else: ?><span class="badge badge-red" title="<?= h((string)$el['error']) ?>">failed</span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php
      // SMS: shows whether each setting is present (never the values), a test button and the last 12 texts
      // v14.6: one row per route — the default provider and each SMS_PROVIDER_<country code> — with what is missing
      $smsRoutes = ['Everyone else' => strtolower((string)(getenv('SMS_PROVIDER') ?: 'twilio'))];
      foreach (array_merge($_ENV, getenv() ?: []) as $k => $v) {
          if (is_string($k) && preg_match('/^SMS_PROVIDER_(\d{1,4})$/', $k, $mm) && is_string($v) && trim($v) !== '') {
              $smsRoutes['+' . $mm[1]] = strtolower(trim($v));
          }
      }
      $smsRows = [];
      foreach ($smsRoutes as $who => $prov) {
          $need = smsProviderNeeds($prov);
          $smsRows[] = ['who' => $who, 'prov' => $prov, 'known' => $need !== null,
                        'missing' => $need === null ? [] : array_values(array_filter($need, fn($k) => (string)getenv($k) === ''))];
      }
      $smsAnyReady = (bool)smsProvidersReady();
      $smsProv = implode(' + ', array_map('ucfirst', array_unique(array_column($smsRows, 'prov'))));
      $slog = dbTableExists('sms_log') ? \DB::fetchAll('SELECT to_phone, body, provider, status, error, created_at FROM sms_log ORDER BY id DESC LIMIT 12') : [];
    ?>
    <div class="card" style="padding:22px;margin-bottom:18px">
      <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:12px;font-size:15px">📱 SMS (<?= h(ucfirst($smsProv)) ?>)</h3>
      <table style="width:100%;font-size:13px;margin-bottom:10px" aria-label="Which provider texts which numbers">
        <thead><tr><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Numbers</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Provider</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Status</th></tr></thead>
        <tbody>
        <?php foreach ($smsRows as $r): ?>
          <tr style="border-top:1px solid rgba(22,67,52,.2)">
            <td style="padding:6px 8px"><?= h($r['who']) ?></td>
            <td style="padding:6px 8px"><?= h(ucfirst($r['prov'])) ?></td>
            <td style="padding:6px 8px"><?php if (!$r['known']): ?><span style="color:#A12B1F">Not supported. Use twilio, termii, africastalking or vonage.</span><?php elseif ($r['missing']): ?><span style="color:#8A5A00">Add to .env: <strong><?= h(implode(', ', $r['missing'])) ?></strong></span><?php else: ?><span style="color:#12633A">✅ Ready</span><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <div style="color:#5E655C;font-size:12px;margin-bottom:6px">
        <?= $smsAnyReady ? 'If a provider refuses a text, it is tried once more through another provider that is ready' . ((string)getenv('SMS_FALLBACK') === '0' ? ' (off: SMS_FALLBACK=0)' : '') . '.' : 'SMS is off until one provider is ready.' ?>
        To send a country through another provider, add a line like <code>SMS_PROVIDER_234=termii</code> (234 = Nigeria) to .env.
      </div>
      <form method="POST" style="display:flex;gap:8px;align-items:center;margin:12px 0 14px;flex-wrap:wrap">
        <?= csrfField() ?>
        <input type="hidden" name="act" value="sms_test"/>
        <input type="tel" name="test_phone" aria-label="Send a test text message to" placeholder="0803 123 4567" class="admin-input" style="min-width:200px" required/>
        <button class="btn btn-green btn-sm" type="submit">📱 Send test SMS</button>
      </form>
      <?php if (!$slog): ?>
        <div style="color:#5E655C;font-size:12px">No texts sent yet. Each one will be listed here with its result.</div>
      <?php else: ?>
        <table style="width:100%;font-size:12px">
          <thead><tr><th style="text-align:left;color:#0D4D2C;padding:6px 8px">When</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">To</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Message</th><th style="text-align:left;color:#0D4D2C;padding:6px 8px">Result</th></tr></thead>
          <tbody>
          <?php foreach ($slog as $sl): ?>
            <tr style="border-top:1px solid rgba(22,67,52,.4)">
              <td style="padding:6px 8px;color:#5E655C;white-space:nowrap"><?= date('d M H:i', strtotime($sl['created_at'])) ?></td>
              <td style="padding:6px 8px;color:#1B1D1A;white-space:nowrap"><?= h($sl['to_phone']) ?></td>
              <td style="padding:6px 8px;color:#1B1D1A;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($sl['body']) ?></td>
              <td style="padding:6px 8px"><span style="color:#5E655C"><?= h(ucfirst((string)($sl['provider'] ?? ''))) ?></span> <?php if ($sl['status'] === 'sent'): ?><span class="badge badge-green">sent</span><?php else: ?><span class="badge badge-red">failed</span> <span style="color:#8A220F"><?= h((string)$sl['error']) ?></span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <?php $otpPaused = \IqpBox\Security\OtpGuard::paused(); $otpHour = \IqpBox\Security\OtpGuard::lastHour(); $otpCap = \IqpBox\Security\OtpGuard::hourlyCap(); ?>
    <div class="card" style="padding:22px;margin-top:18px<?= $otpPaused ? ';border:2px solid #A12B1F' : '' ?>">
      <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:12px;font-size:15px">🔐 One-time codes</h3>
      <?php if ($otpPaused): ?>
        <p style="color:#A12B1F;font-weight:700;font-size:14px">Sending is paused since <?= h($otpPaused['since'] ?? '') ?>: <?= (int)($otpPaused['count'] ?? 0) ?> codes were requested in an hour, over the limit of <?= (int)($otpPaused['cap'] ?? $otpCap) ?>.</p>
        <p style="color:#0D4D2C;font-size:13px;line-height:1.6">No sign-in, verification or password-reset codes go out (staff can still sign in). Check Logs for where the requests came from, then resume.</p>
        <?php if (\IqpBox\Security\Permission::can('settings.edit')): ?>
        <form method="POST" style="margin-top:10px"><?= csrfField() ?><input type="hidden" name="act" value="otp_resume"/>
          <button class="btn btn-green btn-sm" type="submit" data-confirm="Start sending codes again?">▶ Resume sending codes</button></form>
        <?php endif; ?>
      <?php else: ?>
        <p style="color:#12633A;font-size:14px">✅ Sending normally: <?= $otpHour ?> code<?= $otpHour === 1 ? '' : 's' ?> in the last hour (limit <?= $otpCap ?>).</p>
      <?php endif; ?>
      <p style="color:#5E655C;font-size:12px;margin-top:8px">Each phone number or email gets at most 3 codes an hour, whatever IP asks. Above <?= $otpCap ?> codes an hour for the whole site, sending pauses and you get an email and a text. Change the limit with OTP_HOURLY_CAP in .env.</p>
    </div>
    <div class="card" style="padding:22px;margin-top:18px">
      <h3 style="color:#1B1D1A;font-weight:700;margin-bottom:12px;font-size:15px">ℹ️ System Information</h3>
      <p style="color:#0D4D2C;line-height:1.7;font-size:14px">Database: <strong><?= h($dbName) ?></strong> · <?= h($dbSize) ?> MB · <?= h($serverSoftware) ?></p>
      <p style="color:#5E655C;font-size:12px;margin-top:6px">API keys and DB credentials remain in server environment variables, never stored in settings.</p>
    </div>

    <?php
