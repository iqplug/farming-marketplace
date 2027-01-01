<?php
// ============================================================
// IQP FARMS MARKETPLACE — Admin Panel v2
// Access: iqpbox.com/admin/
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';

requireAdmin('/admin/login.php');
$advancedReady = hasAdvancedMarketplace();
$moneyStep = function (string $entity, string $from, string $to, string $back): void {
        // Refuses changes the business does not allow; see app/Support/StateMachine.php
        try { \IqpBox\Support\StateMachine::assert($entity, $from, $to); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); redirect($back); }
    };
    $inTx = function (callable $fn, string $back = '/admin/') {
        $pdo = \DB::conn(); $pdo->beginTransaction();
        try { $r = $fn(); $pdo->commit(); return $r; }
        catch (\DomainException $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } flash('error', $e->getMessage()); redirect($back); }
        catch (\Throwable $e) { if ($pdo->inTransaction()) { $pdo->rollBack(); } throw $e; }
    };
    $logAdminOrderEvent = static function (int $orderId, string $eventType, ?string $oldStatus = null, ?string $newStatus = null, ?array $payload = null): void {
    \DB::run(
        'INSERT INTO order_events (order_id,actor_id,event_type,old_status,new_status,payload_json)
         VALUES (?,?,?,?,?,?)',
        [
            $orderId,
            auth()['id'] ?? null,
            $eventType,
            $oldStatus,
            $newStatus,
            $payload ? json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null
        ]
    );
};

// ── Admin POST actions ──
$gatePage = 'index';
include __DIR__ . '/partials/approval_replay.php';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($__replaying)) verifyCsrf();
    $act = sanitize($_POST['act'] ?? '');
    include __DIR__ . '/partials/approval_gate.php';
    $advancedActs = [
        'quote_status',
        'offer_status',
        'dispute_status',
        'verification_level',
        'payout_status',
        'escrow_milestone_status',
        'escrow_wallet_status',
    ];
    if (in_array($act, $advancedActs, true) && !$advancedReady) {
        flash('error', 'Advanced marketplace schema is not installed. Run latest schema.sql.');
        redirect('/admin/?section=dashboard');
    }

    if ($act === 'otp_resume') {   // v15.19: start sending one-time codes again after the site-wide cap paused it
        if (!\IqpBox\Security\Permission::can('settings.edit')) { flash('error', 'Only the CEO account can resume code sending.'); redirect('/admin/?section=settings'); }
        \IqpBox\Security\OtpGuard::resume();
        flash('success', 'Codes are being sent again.');
        redirect('/admin/?section=settings');
    }
    if ($act === 'save_settings') {
        if (!\IqpBox\Security\Permission::can('settings.edit')) {
            flash('error', 'Only the CEO account can change settings.');
            redirect('/admin/?section=settings');
        }
        \DB::run('CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT, updated_by INT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $allowed = ['site_name','contact_email','whatsapp_number','ai_model','ai_max_tokens','ai_temperature','telegram_chat_id','email_notifications','gateway_paystack','gateway_flutterwave','gateway_wallet','stats_min_display','features_enabled','order_expiry_hours','escrow_auto_release_days','smtp_host','smtp_port','smtp_secure','smtp_user','smtp_pass','smtp_from','login_verify','commission_percent'];
        $uid = (int)(auth()['id'] ?? 0); $saved = 0;
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $_POST)) { continue; }
            $v = is_string($_POST[$k]) ? trim($_POST[$k]) : (string)$_POST[$k];
            if ($k === 'smtp_pass' && $v === '') { continue; } // write-only: blank keeps existing
            if ($k === 'login_verify') { $v = $v === '0' ? '0' : '1'; }
            if ($k === 'commission_percent') { $v = (string)max(0, min(20, round((float)$v, 2))); }
            if (strlen($v) > 2000) { $v = substr($v, 0, 2000); }
            \DB::run('INSERT INTO app_settings (setting_key,setting_value,updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)', [$k, $v, $uid]);
            $saved++;
        }
        audit('settings.update', 'app_settings', null, null, ['keys' => $saved]);
        flash('success', "Settings saved ({$saved} updated).");
        redirect('/admin/?section=settings');
    }

    if ($act === 'sms_test') {
        if ((auth()['role'] ?? '') !== 'superadmin') {
            flash('error', 'Only the CEO account can send test texts.');
            redirect('/admin/?section=settings');
        }
        $num = smsNumber((string)($_POST['test_phone'] ?? ''));
        if ($num === '') {
            flash('error', 'Enter a phone number for the test, like 0803 123 4567.');
        } elseif (sendSms($num, 'iQP Farms test: SMS works. Sent ' . date('d M H:i') . '.')) {
            flash('success', '✅ Test SMS sent to ' . h($num) . '. It should arrive within a minute.');
        } else {
            $last = dbTableExists('sms_log') ? \DB::fetch('SELECT error FROM sms_log ORDER BY id DESC LIMIT 1') : null;
            flash('error', '❌ SMS failed: ' . h((string)($last['error'] ?? 'unknown')));
        }
        redirect('/admin/?section=settings');
    }

    if ($act === 'email_test') {
        if ((auth()['role'] ?? '') !== 'superadmin') {
            flash('error', 'Only the CEO account can send test emails.');
            redirect('/admin/?section=settings');
        }
        $target = trim((string)($_POST['test_to'] ?? '')) ?: (string)(auth()['email'] ?? '');
        if (!filter_var($target, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email address for the test.');
        } else {
            $ok = sendEmail($target, 'IQPBox test email — ' . date('H:i'),
                '<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;background:#FFFFFF;color:#1B1D1A;padding:24px;border-radius:12px">'
                . '<h2 style="color:#12633A;margin:0 0 10px">✅ Email delivery works</h2>'
                . '<p>This is a test from your IQPBox admin. If you can read this, transactional emails (orders, payments, RFQ quotes) will reach your buyers.</p>'
                . '<p style="color:#5E655C;font-size:12px">Sent ' . date('d M Y H:i') . ' · iQP Farms Limited</p></div>', true);
            if ($ok) {
                flash('success', '✅ Test email sent to ' . h($target) . '. Check the inbox (and spam folder on first delivery).');
            } else {
                $last = dbTableExists('email_log') ? \DB::fetch('SELECT error FROM email_log ORDER BY id DESC LIMIT 1') : null;
                flash('error', '❌ Send failed: ' . h((string)($last['error'] ?? 'unknown — check SMTP settings')));
            }
        }
        redirect('/admin/?section=settings');
    }

    if ($act === 'product_listing') {
        $pid = (int)($_POST['product_id'] ?? 0);
        $lt  = ($_POST['listing_type'] ?? '') === 'b2b' ? 'b2b' : 'company';
        if ($pid > 0) {
            \DB::run('UPDATE products SET listing_type = ? WHERE id = ?', [$lt, $pid]);
            audit('product.listing_type', 'products', $pid, null, ['listing_type' => $lt]);
            flash('success', 'Product moved to ' . ($lt === 'b2b' ? 'B2B platform' : 'Marketplace (company)') . '.');
        }
        redirect('/admin/?section=products');
    }

    if ($act === 'product_image') {
        $pid = (int)($_POST['product_id'] ?? 0);
        if ($pid > 0 && !empty($_FILES['image_file']['name'])) {
            $path = uploadImage($_FILES['image_file'], 'products');
            if ($path) {
                \DB::run('UPDATE products SET image_path=? WHERE id=?', [$path, $pid]);
                audit('product.image', 'products', $pid, null, ['path' => $path]);
                flash('success', '✅ Photo uploaded. It now shows on the storefront, shop and carousel.');
            } else {
                // Diagnose the common causes so the CEO isn't guessing
                $err = $_FILES['image_file']['error'] ?? -1;
                $why = match (true) {
                    $err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE => 'file exceeds the server upload limit',
                    $err === UPLOAD_ERR_PARTIAL => 'upload was interrupted — try again',
                    $err === UPLOAD_ERR_NO_FILE => 'no file reached the server',
                    !is_writable(rtrim(UPLOAD_DIR, '/')) => 'uploads folder is not writable (set permissions 755)',
                    default => 'file type rejected — use a real JPG, PNG or WebP under 5MB',
                };
                flash('error', 'Upload failed: ' . $why . '.');
            }
        } else {
            flash('error', 'Choose an image file first.');
        }
        redirect('/admin/?section=products');
    }

    if ($act === 'market_day_schedule' || $act === 'market_day_cancel') {
        try {
            if ($act === 'market_day_cancel') { \IqpBox\Services\MarketDayService::cancel((int)($_POST['id'] ?? 0)); flash('success', 'Market day cancelled.'); }
            else {
                \IqpBox\Services\MarketDayService::schedule((int)(auth()['id'] ?? 0), (int)($_POST['market_id'] ?? 0), (string)($_POST['title'] ?? ''),
                    (string)($_POST['starts_at'] ?? ''), (string)($_POST['ends_at'] ?? ''), (string)($_POST['description'] ?? ''));
                flash('success', 'Market day scheduled. Sellers with a stall there were told.');
            }
        } catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=marketdays');
    }

    if ($act === 'coop_verify') {
        \IqpBox\Services\CooperativeService::verify((int)(auth()['id'] ?? 0), (int)($_POST['id'] ?? 0), ($_POST['ok'] ?? '') === '1');
        flash('success', 'Saved.'); redirect('/admin/?section=coops');
    }
    if ($act === 'harvest_add') {
        try { \IqpBox\Services\HarvestService::add((int)(auth()['id'] ?? 0), (string)($_POST['crop'] ?? ''), (string)($_POST['keywords'] ?? ''), (string)($_POST['region'] ?? ''), (array)($_POST['months'] ?? []), (string)($_POST['source_title'] ?? ''), (string)($_POST['source_url'] ?? '')); flash('success', 'Added.'); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=harvest');
    }
    if ($act === 'harvest_delete') { \IqpBox\Services\HarvestService::delete((int)($_POST['id'] ?? 0)); flash('success', 'Deleted.'); redirect('/admin/?section=harvest'); }
    if ($act === 'export_review') {
        try { \IqpBox\Services\ExportService::review((int)(auth()['id'] ?? 0), (int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? '')); flash('success', 'Saved. The seller was told.'); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=exportdocs');
    }

    if ($act === 'agent_update') {
        try { \IqpBox\Services\AgentService::approve((int)($_POST['id'] ?? 0), (int)(auth()['id'] ?? 0), (float)($_POST['pct'] ?? 0), (string)($_POST['status'] ?? 'pending')); flash('success', 'Agent saved.'); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=agents');
    }
    if ($act === 'quality_guide') {
        try { \IqpBox\Services\QualityService::setGuide((int)(auth()['id'] ?? 0), (int)($_POST['category_id'] ?? 0), (string)($_POST['grade'] ?? ''), (string)($_POST['description'] ?? ''), (string)($_POST['source'] ?? '')); flash('success', 'Guide saved.'); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=quality');
    }
    if ($act === 'quality_inspect') {
        try { \IqpBox\Services\QualityService::grade((int)(auth()['id'] ?? 0), (int)($_POST['item'] ?? 0), (string)($_POST['grade'] ?? ''), [], true); flash('success', 'Inspector grade set. The buyer and seller see it.'); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=quality');
    }
    if ($act === 'lang_checked') {
        $ok = array_values(array_intersect(['pcm', 'yo', 'ha', 'ig'], (array)($_POST['langs'] ?? [])));
        \DB::run("INSERT INTO app_settings (setting_key, setting_value) VALUES ('lang_checked', ?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)", [implode(',', $ok)]);
        flash('success', 'Saved.');
        redirect('/admin/?section=languages');
    }

    if ($act === 'api_key_create') {
        try {
            [, $plainKey] = \IqpBox\Services\PartnerApiService::createKey((string)($_POST['name'] ?? ''), (array)($_POST['scopes'] ?? []), (int)(auth()['id'] ?? 0));
            $_SESSION['new_api_key'] = $plainKey;
            flash('success', 'Key created. Copy it now.');
        } catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=partners');
    }
    if ($act === 'api_key_revoke') {
        \IqpBox\Services\PartnerApiService::revoke((int)($_POST['id'] ?? 0), (int)(auth()['id'] ?? 0));
        flash('success', 'Key revoked.');
        redirect('/admin/?section=partners');
    }

    if ($act === 'partner_update') {
        try {
            \IqpBox\Services\PartnerService::staffUpdate((int)($_POST['id'] ?? 0), (string)($_POST['status'] ?? ''), (string)($_POST['note'] ?? ''), (int)(auth()['id'] ?? 0));
            flash('success', 'Saved. The user was told.');
        } catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=partners');
    }

    if ($act === 'crypto_resolve') {
        try {
            flash('success', \IqpBox\Services\ForgeLayerService::staffResolve((int)($_POST['id'] ?? 0), (string)($_POST['do'] ?? ''), (int)(auth()['id'] ?? 0)));
        } catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=crypto');
    }

    if ($act === 'fx_rate') {
        try {
            \IqpBox\Services\CurrencyService::setRate((string)($_POST['code'] ?? ''), (float)str_replace(',', '', (string)($_POST['rate'] ?? '')), (string)($_POST['source'] ?? ''), (int)(auth()['id'] ?? 0));
            flash('success', 'Rate saved.');
        } catch (\InvalidArgumentException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=currencies');
    }

    if ($act === 'price_check') {
        $pid = (int)($_POST['pid'] ?? 0); $price = (float)str_replace(',', '', (string)($_POST['price'] ?? '0'));
        try {
            \IqpBox\Services\PriceRecordService::recordCheck($pid, $price, (string)($_POST['basis'] ?? ''), (string)($_POST['region'] ?? ''), (int)(auth()['id'] ?? 0), trim((string)($_POST['url'] ?? '')));
            if (($_POST['apply'] ?? '') === '1') {
                \DB::run('UPDATE products SET price = ? WHERE id = ?', [round($price, 2), $pid]);
                audit('price_check_applied', 'product', $pid, null, ['price' => $price]);
                flash('success', 'Price check saved and the shop price is now ₦' . number_format($price) . '.');
            } else {
                flash('success', 'Price check saved. The shop price was not changed.');
            }
        } catch (\InvalidArgumentException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/admin/?section=prices' . (($_POST['only'] ?? '') !== '' ? '&only=' . urlencode((string)($_POST['only'] ?? '')) : ''));
    }

    if ($act === 'review_visibility') {
        try {
            \IqpBox\Services\ReviewService::setHidden((int)($_POST['rid'] ?? 0), ($_POST['hide'] ?? '') === '1', (string)($_POST['reason'] ?? ''), (int)(auth()['id'] ?? 0));
            flash('success', ($_POST['hide'] ?? '') === '1' ? 'Review hidden.' : 'Review shown again.');
        } catch (\DomainException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/admin/?section=reviews');
    }

    if ($act === 'product_changes') {
        try {
            \IqpBox\Services\SellerProductService::decideChanges((int)($_POST['pid'] ?? 0), ($_POST['decision'] ?? '') === 'approve', (int)(auth()['id'] ?? 0));
            flash('success', ($_POST['decision'] ?? '') === 'approve' ? 'Changes approved and live.' : 'Changes rejected. The listing stays as it was.');
        } catch (\DomainException $e) {
            flash('error', $e->getMessage());
        }
        redirect('/admin/?section=products&s=changes');
    }

    if ($act === 'ai_agent_save') {
        $keys = ['ai_model' => '/^[a-z0-9.\-]{3,60}$/', 'ai_daily_user' => '/^\d{1,4}$/', 'ai_daily_visitor' => '/^\d{1,3}$/', 'ai_daily_visitor_ip' => '/^\d{1,4}$/', 'ai_daily_visitor_total' => '/^\d{1,6}$/', 'ai_web_search' => '/^[01]$/', 'ai_price_in' => '/^(\d{1,4}(\.\d{1,4})?)?$/', 'ai_price_out' => '/^(\d{1,4}(\.\d{1,4})?)?$/', 'ai_price_search' => '/^(\d{1,4}(\.\d{1,4})?)?$/'];
        $bad = [];
        foreach ($keys as $k => $re) {
            $v = trim((string)($_POST[$k] ?? ''));
            if (!preg_match($re, $v)) { $bad[] = $k; continue; }
            \DB::run('INSERT INTO app_settings (setting_key, setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)', [$k, $v]);
        }
        if (function_exists('audit')) audit('ai.settings', 'app_settings', 0, null, array_intersect_key($_POST, $keys));
        $bad ? flash('error', 'Not saved (check the value): ' . implode(', ', $bad)) : flash('success', 'Assistant settings saved.');
        redirect('/admin/?section=ai#assistant');
    }

    if ($act === 'export_rule_save') {
        try { \IqpBox\Services\ExportRuleService::save((string)($_POST['code'] ?? ''), $_POST, (int)(auth()['id'] ?? 0)); flash('success', 'Export rule saved.'); }
        catch (\DomainException $e) { flash('error', $e->getMessage()); }
        redirect('/admin/?section=exportrules');
    }

    if ($act === 'product_bulk_price_approve') {
        // Bulk price-and-approve: only ticked rows with a price above ₦0 go live; each one is audited.
        $ok = 0; $skipped = [];
        foreach ((array)($_POST['approve'] ?? []) as $pid => $on) {
            $pid = (int)$pid; $price = (float)str_replace([',', ' ', '₦'], '', (string)($_POST['price'][$pid] ?? ''));
            $before = \DB::fetch("SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=? AND status='pending'", [$pid]);
            if (!$before) continue;
            if ($price <= 0 || $price > 100000000) { $skipped[] = $before['name']; continue; }
            \DB::run("UPDATE products SET price=?, status='active' WHERE id=?", [round($price, 2), $pid]);
            audit('approval.grant', 'product', $pid, $before, \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]));
            $ok++;
        }
        flash($skipped ? 'error' : 'success', $ok . ' product(s) approved.' . ($skipped ? ' Not approved, no price: ' . implode(', ', array_slice($skipped, 0, 8)) . (count($skipped) > 8 ? '…' : '') . '.' : ''));
        redirect('/admin/?section=products&s=pricing');
    }

    if ($act === 'product_price_approve') {
        $pid = (int)($_POST['pid'] ?? 0);
        $price = (float)str_replace([',', ' ', '₦'], '', (string)($_POST['price'] ?? ''));
        $before = \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]);
        if (!$before) { flash('error', 'Product not found.'); redirect('/admin/?section=products&s=pending'); }
        if ($price <= 0 || $price > 100000000) { flash('error', 'Enter a price above ₦0 for "' . $before['name'] . '".'); redirect('/admin/?section=products&s=pending'); }
        \DB::run("UPDATE products SET price=?, status='active' WHERE id=?", [round($price, 2), $pid]);
        audit('approval.grant', 'product', $pid, $before, \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]));
        flash('success', '"' . $before['name'] . '" is live at ₦' . number_format($price, 2) . '.');
        redirect('/admin/?section=products&s=pending');
    }

    if ($act === 'product_status') {
        $pid    = (int)($_POST['pid'] ?? '');
        $status = in_array(($_POST['status'] ?? ''),['active','rejected','inactive','pending']) ? ($_POST['status'] ?? '') : 'inactive';
        $before = \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]);
        if ($status === 'active' && $before && (float)$before['price'] <= 0) {
            flash('error', '"' . $before['name'] . '" has no price. Set a price before it goes live.');
            redirect('/admin/?section=products');
        }
        \DB::run('UPDATE products SET status=? WHERE id=?', [$status, $pid]);
        $after = \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]);
        $auditAction = $status === 'active' ? 'approval.grant' : ($status === 'rejected' ? 'approval.reject' : 'product.edit');
        audit($auditAction, 'product', $pid, $before, $after);
        flash('success', 'Product updated.');
        redirect('/admin/?section=products');
    }

    if ($act === 'order_status') {
        $oid    = (int)($_POST['oid'] ?? '');
        $status = (string)($_POST['status'] ?? '');
        $old = \DB::fetch('SELECT id,status,payment_status FROM orders WHERE id=?', [$oid]);
        if (!$old) { flash('error', 'Order not found.'); redirect('/admin/?section=orders'); }
        if (\IqpBox\Support\StateMachine::isNoop('order', $old['status'], $status)) { redirect('/admin/?section=orders'); }
        $moneyStep('order', (string)$old['status'], $status, '/admin/?section=orders');
        if (!\IqpBox\Support\StateMachine::orderStepAllowed((string)$old['status'], $status, (string)$old['payment_status'])) {
            flash('error', 'This order is not paid yet, so it can only be cancelled.');
            redirect('/admin/?section=orders');
        }
        $inTx(function () use ($oid, $old, $status, $logAdminOrderEvent) {
            if (in_array($status, ['cancelled', 'refunded'], true)) {
                \IqpBox\Services\OrderLifecycleService::changeStatus($oid, $status, auth(), 'Changed by admin');
            } elseif ($status === 'shipped') {
                \IqpBox\Services\OrderLifecycleService::markShipped($oid, auth());   // starts the escrow auto-release clock
            } else {
                \DB::run('UPDATE orders SET status=? WHERE id=?', [$status, $oid]);
            }
            $logAdminOrderEvent($oid, 'order_status_changed', $old['status'], $status, ['source' => 'admin']);
            audit('order.status', 'order', $oid, ['status' => $old['status']], ['status' => $status]);
        }, '/admin/?section=orders');
        // Delivered orders feed the sellers' IQPScore
        if ($status === 'delivered') {
            foreach (\DB::fetchAll('SELECT DISTINCT seller_id FROM order_items WHERE order_id=? AND seller_id IS NOT NULL', [$oid]) as $r) {
                try { \IqpBox\Services\IqpScoreService::computeFor((int)$r['seller_id']); } catch (\Throwable $e) { error_log('iqpscore on delivery: ' . $e->getMessage()); }
            }
        }
        logActivity('admin_order_status', "Order #$oid → $status");
        flash('success', 'Order status updated.');
        redirect('/admin/?section=orders');
    }

    if ($act === 'payment_status') {
        // Manual mark-paid: superadmin only, with a reason and the bank/gateway reference (EscrowService::markPaidManually)
        $oid = (int)($_POST['oid'] ?? 0);
        try {
            \IqpBox\Services\EscrowService::markPaidManually($oid, auth() ?? [], (string)($_POST['reason'] ?? ''), (string)($_POST['reference'] ?? ''));
        } catch (\Throwable $e) {
            flash('error', $e instanceof \PDOException ? 'Could not mark the order paid. Nothing was changed.' : $e->getMessage());
            redirect('/admin/?section=orders');
        }
        $full = \DB::fetch('SELECT order_ref, shipping_email, total, buyer_id FROM orders WHERE id=?', [$oid]);
        if ($full) {
            $logAdminOrderEvent($oid, 'payment_status_changed', 'unpaid', 'paid', ['source' => 'admin_manual']);
            foreach (\IqpBox\Services\EscrowService::split($oid) as $part) {
                if (function_exists('ledgerEntry')) {
                    ledgerEntry('HOLD', $oid, (int)$full['buyer_id'], $part['seller_id'], (float)$part['amount'], 'Payment confirmed (manual, admin)');
                }
                if (function_exists('createNotification')) {
                    createNotification($part['seller_id'], 'order', 'New paid order',
                        'Order ' . $full['order_ref'] . ' is paid. Your share (₦' . number_format((float)$part['amount'], 2) . ') is held in escrow. Start processing now.', '/?tab=dashboard');
                }
            }
            if (function_exists('createNotification')) {
                createNotification((int)$full['buyer_id'], 'payment', 'Payment confirmed',
                    'Your payment for order ' . $full['order_ref'] . ' (₦' . number_format((float)$full['total'], 2) . ') is confirmed. Funds are held in escrow.',
                    '/?tab=order-detail&ref=' . rawurlencode((string)$full['order_ref']));
            }
            if (!empty($full['shipping_email']) && function_exists('sendEmail')) {
                sendEmail((string)$full['shipping_email'], 'Payment confirmed — order ' . $full['order_ref'],
                    'Your payment for order ' . $full['order_ref'] . ' (₦' . number_format((float)$full['total'], 2) . ') is confirmed. The money is held in escrow and goes to the seller after you confirm delivery.');
            }
        }
        flash('success', 'Order marked paid. The gateway did not confirm this payment; your reason and reference are recorded.');
        redirect('/admin/?section=orders');
    }

    if ($act === 'staff_role') {
        if (!\IqpBox\Security\Permission::can('admins.manage')) { flash('error', 'Only the CEO sets staff roles.'); redirect('/admin/?section=dashboard'); }
        $uid = (int)($_POST['uid'] ?? 0);
        $r = (string)($_POST['staff_role'] ?? '');
        if ($r !== '' && !isset(\IqpBox\Security\StaffAccess::ROLES[$r])) $r = '';
        $t = \DB::fetch("SELECT id, staff_role FROM users WHERE id=? AND role='admin'", [$uid]);
        if (!$t) { flash('error', 'Only staff admin accounts have a role.'); redirect('/admin/?section=approvals'); }
        \DB::run('UPDATE users SET staff_role=? WHERE id=?', [$r !== '' ? $r : null, $uid]);
        audit('staff.role', 'user', $uid, ['staff_role' => $t['staff_role']], ['staff_role' => $r ?: null]);
        flash('success', 'Role saved. It applies on their next page.');
        redirect('/admin/?section=approvals');
    }

    if ($act === 'user_status') {
        $uid    = (int)($_POST['uid'] ?? '');
        $status = ($_POST['status'] ?? '')==='suspended' ? 'suspended' : 'active';
        $target = \DB::fetch('SELECT id,role,status FROM users WHERE id=?', [$uid]);
        if (!$target || !\IqpBox\Security\Permission::canManageUser(auth(), $target)) {
            flash('error', 'You cannot change this account.');
            redirect('/admin/?section=users');
        }
        if ($uid !== (int)auth()['id']) {
            $before = \DB::fetch('SELECT id,name,email,role,status FROM users WHERE id=?', [$uid]);
            \DB::run('UPDATE users SET status=? WHERE id=?', [$status, $uid]);
            $after = \DB::fetch('SELECT id,name,email,role,status FROM users WHERE id=?', [$uid]);
            audit('user.update', 'user', $uid, $before, $after);
            logActivity('admin_user_status', "User #$uid → $status");
        }
        flash('success', 'User updated.');
        redirect('/admin/?section=users');
    }

    if ($act === 'user_role') {
        $uid  = (int)($_POST['uid'] ?? '');
        $role = in_array($_POST['role'] ?? '', ['buyer','farmer','wholesaler','admin','superadmin'], true) ? ($_POST['role'] ?? '') : 'buyer';
        $target = \DB::fetch('SELECT id,role,status FROM users WHERE id=?', [$uid]);
        if (!$target || !\IqpBox\Security\Permission::canManageUser(auth(), $target, $role)) {
            flash('error', 'You cannot give this account that role.');
            redirect('/admin/?section=users');
        }
        if ($uid !== (int)auth()['id']) {
            $before = \DB::fetch('SELECT id,name,email,role,status FROM users WHERE id=?', [$uid]);
            \DB::run('UPDATE users SET role=? WHERE id=?', [$role, $uid]);
            $after = \DB::fetch('SELECT id,name,email,role,status FROM users WHERE id=?', [$uid]);
            audit('role.change', 'user', $uid, $before, $after);
        }
        flash('success', 'Role updated.');
        redirect('/admin/?section=users');
    }

    if ($act === 'delete_product') {
        $pid = (int)($_POST['pid'] ?? '');
        $before = \DB::fetch('SELECT id,name,status,price,stock,seller_id FROM products WHERE id=?', [$pid]);
        $refs = \DB::fetch('SELECT COUNT(*) AS n FROM order_items WHERE product_id=?', [$pid])['n'] ?? 0;
        if ($refs > 0) {
            \DB::run('UPDATE products SET status="inactive" WHERE id=?', [$pid]);
            audit('product.edit', 'product', $pid, $before, \DB::fetch('SELECT id,name,status FROM products WHERE id=?', [$pid]));
            flash('info', 'Product has orders — marked inactive instead of deleted.');
        } else {
            \DB::run('DELETE FROM products WHERE id=?', [$pid]);
            audit('deletion', 'product', $pid, $before, null);
            flash('success', 'Product deleted.');
        }
        redirect('/admin/?section=products');
    }

    if ($act === 'delete_enquiry') {
        $eid = (int)($_POST['eid'] ?? '');
        $before = \DB::fetch('SELECT * FROM enquiries WHERE id=?', [$eid]);
        \DB::run('DELETE FROM enquiries WHERE id=?', [$eid]);
        audit('deletion', 'enquiry', $eid, $before, null);
        flash('success', 'Enquiry deleted.');
        redirect('/admin/?section=enquiries');
    }

    if ($act === 'mark_enquiry_read') {
        \DB::run('UPDATE enquiries SET status="read" WHERE id=?', [(int)($_POST['eid'] ?? '')]);
        flash('success', 'Marked as read.');
        redirect('/admin/?section=enquiries');
    }

    if ($act === 'product_nafdac') {
        try {
            \IqpBox\Services\VerificationService::setNafdac((int)($_POST['pid'] ?? 0), (string)($_POST['nafdac_no'] ?? ''), (string)($_POST['nafdac_status'] ?? 'none'), auth() ?? []);
            flash('success', 'NAFDAC check saved.');
        } catch (\Throwable $e) {
            flash('error', $e instanceof \PDOException ? 'Could not save. Nothing changed.' : $e->getMessage());
        }
        redirect('/admin/?section=verifications');
    }

    if ($act === 'update_market') {
        $crop    = sanitize($_POST['crop']   ?? '');
        $price   = (float)($_POST['price']   ?? 0);
        $change  = (float)($_POST['change_amt'] ?? 0);
        $trend   = in_array(($_POST['trend'] ?? ''),['up','down','stable']) ? ($_POST['trend'] ?? '') : 'stable';
        $volume  = sanitize($_POST['volume'] ?? '');
        $source  = mb_substr(sanitize($_POST['source'] ?? ''), 0, 120);
        if (!$crop || $price <= 0) { flash('error','Invalid data.'); redirect('/admin/?section=market'); }
        if ($source === '') { flash('error','Say where this price comes from (for example: Bodija market, phone survey).'); redirect('/admin/?section=market'); }
        $before = \DB::fetch('SELECT crop,price,change_amt,trend,volume FROM market_prices WHERE crop=? ORDER BY recorded_at DESC LIMIT 1', [$crop]);
        \DB::run('INSERT INTO market_prices(crop,price,change_amt,trend,volume,source) VALUES(?,?,?,?,?,?)',
            [$crop, $price, $change, $trend, $volume, $source]);
        $after = ['crop' => $crop, 'price' => $price, 'change_amt' => $change, 'trend' => $trend, 'volume' => $volume, 'source' => $source];
        audit('price.change', 'market_price', $crop, $before, $after);
        \IqpBox\Repositories\MarketReadRepository::bustCache();
        logActivity('admin_market_update', "$crop = ₦$price");
        flash('success', "Market price for $crop updated.");
        redirect('/admin/?section=market');
    }

    // v15.26: the automatic price feed (World Bank, WFP) run now, and held prices approved or rejected
    if ($act === 'market_feed_run') {
        $r = \IqpBox\Services\MarketPriceFeed::run();
        \IqpBox\Repositories\MarketReadRepository::bustCache();
        logActivity('admin_market_feed', json_encode(['published' => $r['published'] ?? 0, 'held' => $r['held'] ?? 0]));
        if (!empty($r['errors']) && empty($r['published']) && empty($r['held']) && empty($r['unchanged'])) flash('error', 'The price sources did not answer: ' . implode('; ', $r['errors']) . '. Try again later.');
        else flash('success', sprintf('Prices checked: %d published, %d held for you, %d unchanged, %d kept as staff entered them.', $r['published'] ?? 0, $r['held'] ?? 0, $r['unchanged'] ?? 0, $r['kept_manual'] ?? 0));
        redirect('/admin/?section=market');
    }
    if ($act === 'market_feed_decide') {
        $id = (int)($_POST['id'] ?? 0); $ok = ($_POST['decision'] ?? '') === 'approve';
        $held = \DB::fetch('SELECT crop, price, prev_price, source FROM market_price_held WHERE id = ?', [$id]);
        if ($held && \IqpBox\Services\MarketPriceFeed::decide($id, $ok, (int)(auth()['id'] ?? 0))) {
            audit($ok ? 'price.feed_approve' : 'price.feed_reject', 'market_price', (string)$held['crop'], ['price' => $held['prev_price']], ['price' => $held['price'], 'source' => $held['source']]);
            \IqpBox\Repositories\MarketReadRepository::bustCache();
            flash('success', $ok ? "{$held['crop']} is now ₦" . number_format((float)$held['price'], 2) . '.' : "The new price for {$held['crop']} was not used.");
        } else flash('error', 'That price was already decided.');
        redirect('/admin/?section=market');
    }

    if ($act === 'blog_save' || $act === 'blog_delete') {
        $bid = (int)($_POST['blog_id'] ?? 0);
        if ($act === 'blog_delete') {
            if ($bid > 0) { \DB::run('DELETE FROM blog_posts WHERE id = ?', [$bid]); if (function_exists('audit')) audit('blog.delete', 'blog_posts', $bid, null, null); }
            flash('success', 'Post deleted.'); redirect('/admin/?section=blog');
        }
        $title = trim((string)($_POST['title'] ?? ''));
        $body = trim((string)($_POST['body'] ?? ''));
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', (string)($_POST['slug'] ?? '') ?: $title), '-'));
        $slug = substr($slug, 0, 160);
        $status = ($_POST['status'] ?? '') === 'published' ? 'published' : 'draft';
        if (mb_strlen($title) < 4 || mb_strlen($body) < 40 || $slug === '') {
            flash('error', 'A post needs a title (4+ characters) and a body (40+ characters).');
            redirect('/admin/?section=blog' . ($bid ? '&edit=' . $bid : '&new=1'));
        }
        $clash = \DB::fetch('SELECT id FROM blog_posts WHERE slug = ? AND id <> ?', [$slug, $bid]);
        if ($clash) { flash('error', 'Another post already uses the address /blog/' . $slug . '. Change the address.'); redirect('/admin/?section=blog' . ($bid ? '&edit=' . $bid : '&new=1')); }
        $vals = [$slug, mb_substr($title, 0, 200), mb_substr(trim((string)($_POST['excerpt'] ?? '')), 0, 400), $body,
                 mb_substr(trim((string)($_POST['category'] ?? '')) ?: 'Guides', 0, 60), $status];
        if ($bid > 0) {
            \DB::run('UPDATE blog_posts SET slug=?, title=?, excerpt=?, body=?, category=?, status=?, published_at = IF(?="published", COALESCE(published_at, NOW()), published_at) WHERE id=?', array_merge($vals, [$status, $bid]));
        } else {
            $bid = (int)\DB::insert('INSERT INTO blog_posts (slug,title,excerpt,body,category,status,author_id,published_at) VALUES (?,?,?,?,?,?,?, IF(?="published", NOW(), NULL))', array_merge($vals, [(int)(auth()['id'] ?? 0), $status]));
        }
        if (function_exists('audit')) audit('blog.save', 'blog_posts', $bid, null, ['slug' => $slug, 'status' => $status]);
        flash('success', $status === 'published' ? 'Post published at /blog/' . $slug . '.' : 'Draft saved.');
        redirect('/admin/?section=blog');
    }

    if ($act === 'add_category') {
        $name  = sanitize($_POST['cat_name']  ?? '');
        $icon  = sanitize($_POST['cat_icon']  ?? '🌿');
        $slug  = slugify($name);
        $color = sanitize($_POST['cat_color'] ?? '#12633A');
        if (strlen($name) < 2) { flash('error','Category name too short.'); redirect('/admin/?section=categories'); }
        if (\DB::fetch('SELECT id FROM categories WHERE slug=?',[$slug])) {
            flash('error','Category already exists.'); redirect('/admin/?section=categories');
        }
        $order = (int)(\DB::fetch('SELECT MAX(sort_order)+1 AS n FROM categories')['n'] ?? 1);
        \DB::run('INSERT INTO categories(slug,name,icon,color,sort_order,active) VALUES(?,?,?,?,?,1)',
            [$slug,$name,$icon,$color,$order]);
        audit('settings.change', 'category', $slug, null, ['name' => $name, 'slug' => $slug, 'icon' => $icon, 'active' => 1]);
        flash('success','Category added.');
        redirect('/admin/?section=categories');
    }

    if ($act === 'toggle_category') {
        $cid = (int)($_POST['cid'] ?? '');
        $before = \DB::fetch('SELECT id,name,slug,active FROM categories WHERE id=?', [$cid]);
        \DB::run('UPDATE categories SET active = 1-active WHERE id=?', [$cid]);
        $after = \DB::fetch('SELECT id,name,slug,active FROM categories WHERE id=?', [$cid]);
        audit('settings.change', 'category', $cid, $before, $after);
        flash('success','Category updated.');
        redirect('/admin/?section=categories');
    }

    if ($act === 'newsletter_export') {
        // Export subscribers as CSV
        $subs = \DB::fetchAll("SELECT email,subscribed_at FROM newsletter_subscribers WHERE status='active' ORDER BY subscribed_at DESC");
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="iqp_subscribers_'.date('Ymd').'.csv"');
        echo "Email,Subscribed At\n";
        foreach ($subs as $s) echo h($s['email']).','.h($s['subscribed_at'])."\n";
        exit;
    }

    if ($act === 'send_newsletter') {
        $subject = sanitize($_POST['subject'] ?? '');
        $body    = sanitize($_POST['body']    ?? '');
        if (!$subject || !$body) { flash('error','Subject and body required.'); redirect('/admin/?section=newsletter'); }
        $subs = \DB::fetchAll("SELECT email FROM newsletter_subscribers WHERE status='active'");
        $sent = 0;
        $host = parse_url(SITE_URL, PHP_URL_HOST);
        foreach ($subs as $s) {
            $headers = "From: IQP Farms <noreply@{$host}>\r\nContent-Type: text/plain; charset=UTF-8\r\n";
            if (mail($s['email'], $subject, $body."\n\n---\nIQP Farms Marketplace\n".SITE_URL, $headers)) $sent++;
        }
        logActivity('admin_newsletter', "Sent to $sent subscribers");
        flash('success', "✅ Newsletter sent to $sent subscriber(s).");
        redirect('/admin/?section=newsletter');
    }

    if ($act === 'delete_alert') {
        $aid = (int)($_POST['aid'] ?? '');
        $before = \DB::fetch('SELECT * FROM price_alerts WHERE id=?', [$aid]);
        \DB::run('DELETE FROM price_alerts WHERE id=?', [$aid]);
        audit('deletion', 'price_alert', $aid, $before, null);
        flash('success','Alert deleted.');
        redirect('/admin/?section=alerts');
    }

    if ($act === 'feature_product') {
        $pid   = (int)($_POST['pid'] ?? '');
        $badge = sanitize($_POST['badge'] ?? '');
        $before = \DB::fetch('SELECT id,name,badge,price,status FROM products WHERE id=?', [$pid]);
        \DB::run('UPDATE products SET badge=? WHERE id=?', [$badge ?: null, $pid]);
        $after = \DB::fetch('SELECT id,name,badge,price,status FROM products WHERE id=?', [$pid]);
        audit('product.edit', 'product', $pid, $before, $after);
        flash('success','Product badge updated.');
        redirect('/admin/?section=products');
    }

    if ($act === 'quote_status') {
        $qid = (int)($_POST['qid'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['submitted','shortlisted','accepted','rejected','withdrawn'], true)
            ? ($_POST['status'] ?? '') : 'submitted';
        \DB::run('UPDATE rfq_quotes SET status=?, updated_at=NOW() WHERE id=?', [$status, $qid]);
        flash('success', 'Quote status updated.');
        redirect('/admin/?section=rfqs');
    }

    if ($act === 'offer_status') {
        $oid = (int)($_POST['oid'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['pending','countered','accepted','declined','expired','cancelled'], true)
            ? ($_POST['status'] ?? '') : 'pending';
        \DB::run('UPDATE offers SET status=?, updated_at=NOW() WHERE id=?', [$status, $oid]);
        flash('success', 'Offer updated.');
        redirect('/admin/?section=offers');
    }

    if ($act === 'dispute_status') {
        $did = (int)($_POST['did'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        $note = sanitize($_POST['resolution_note'] ?? '');
        $d = \DB::fetch('SELECT * FROM disputes WHERE id=?', [$did]);
        if (!$d) { flash('error', 'Dispute not found.'); redirect('/admin/?section=disputes'); }
        if (!\IqpBox\Support\StateMachine::isNoop('dispute', $d['status'], $status)) { $moneyStep('dispute', (string)$d['status'], $status, '/admin/?section=disputes'); }
        $inTx(function () use ($did, $d, $status, $note) {
            \DB::run(
                'UPDATE disputes SET status=?, resolution_note=?, resolved_by=?, resolved_at=IF(? IN ("resolved_buyer","resolved_seller","rejected"), NOW(), resolved_at), updated_at=NOW() WHERE id=?',
                [$status, $note ?: null, auth()['id'], $status, $did]
            );
            // the escrow a buyer's problem report put on hold follows the decision (release, refund, or back on its clock)
            if (in_array($status, ['resolved_seller', 'resolved_buyer', 'rejected'], true)) \IqpBox\Services\TradeService::resolveDispute($did, $status, auth());
            audit('dispute.update', 'dispute', $did, ['status' => $d['status']], ['status' => $status, 'note' => $note]);
        });
        flash('success', 'Dispute updated.');
        redirect('/admin/?section=disputes');
    }

    if ($act === 'verification_level') {
        $sid = (int)($_POST['seller_id'] ?? 0);
        if (!\DB::fetch('SELECT id FROM users WHERE id=?', [$sid])) { flash('error', 'That seller was not found.'); redirect('/admin/?section=verifications'); }
        $level = in_array($_POST['verification_level'] ?? '', ['none','basic','premium'], true)
            ? ($_POST['verification_level'] ?? '') : 'none';
        $before = \DB::fetch('SELECT seller_id,verification_level FROM seller_verification WHERE seller_id=?', [$sid])
            ?: ['seller_id' => $sid, 'verification_level' => 'none'];
        \DB::run(
            'INSERT INTO seller_verification (seller_id,verification_level,verified_by,verified_at)
             VALUES (?,?,?,NOW())
             ON DUPLICATE KEY UPDATE verification_level=VALUES(verification_level),verified_by=VALUES(verified_by),verified_at=NOW()',
            [$sid, $level, auth()['id']]
        );
        \DB::run('UPDATE users SET verified=? WHERE id=?', [$level === 'none' ? 0 : 1, $sid]);
        audit($level === 'none' ? 'approval.reject' : 'approval.grant', 'seller', $sid, $before, ['verification_level' => $level]);
        flash('success', 'Seller verification level updated.');
        redirect('/admin/?section=verifications');
    }

    if ($act === 'payout_status') {
        $pid = (int)($_POST['pid'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        $ref = sanitize($_POST['reference'] ?? '');
        $p = \DB::fetch('SELECT * FROM seller_payouts WHERE id=?', [$pid]);
        if (!$p) { flash('error', 'Payout request not found.'); redirect('/admin/?section=payouts'); }
        $moneyStep('payout', (string)$p['status'], $status, '/admin/?section=payouts');
        $inTx(function () use ($pid, $p, $status, $ref) {
            // v15.13: only if nobody changed it since it was read (two admins, or a double click)
            $n = \DB::run(
                'UPDATE seller_payouts SET status=?, reference=?, processed_by=?, processed_at=NOW() WHERE id=? AND status=?',
                [$status, $ref ?: ($p['reference'] ?? null), auth()['id'], $pid, $p['status']]
            );
            if ($n !== 1) throw new \DomainException('This payout was changed by someone else a moment ago. Check it again.');
            audit('payout.update', 'payout', $pid, ['status' => $p['status'], 'reference' => $p['reference'] ?? null], ['status' => $status, 'reference' => $ref ?: ($p['reference'] ?? null)]);
        }, '/admin/?section=payouts');
        flash('success', 'Payout request updated.');
        redirect('/admin/?section=payouts');
    }

    if ($act === 'escrow_milestone_status') {
        $mid = (int)($_POST['mid'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        $milestone = \DB::fetch('SELECT * FROM escrow_milestones WHERE id=?', [$mid]);
        if (!$milestone) {
            flash('error', 'Escrow milestone not found.');
            redirect('/admin/?section=escrow');
        }
        $moneyStep('milestone', (string)$milestone['status'], $status, '/admin/?section=escrow');
        $inTx(function () use ($mid, $milestone, $status, $logAdminOrderEvent) {
            if ($status === 'released') {
                \IqpBox\Services\EscrowService::releaseMilestone($mid, (int)auth()['id']);
            } else {
                \DB::run('UPDATE escrow_milestones SET status=?, approved_by=?, approved_at=NOW() WHERE id=?', [$status, auth()['id'], $mid]);
            }
            audit('escrow.milestone', 'escrow_milestone', $mid, ['status' => $milestone['status']], ['status' => $status]);
        }, '/admin/?section=escrow');
        flash('success', 'Escrow milestone updated.');
        redirect('/admin/?section=escrow');
    }

    if ($act === 'escrow_wallet_status') {
        $wid = (int)($_POST['wid'] ?? 0);
        $status = (string)($_POST['status'] ?? '');
        $wallet = \DB::fetch('SELECT * FROM escrow_wallets WHERE id=?', [$wid]);
        if (!$wallet) {
            flash('error', 'Escrow wallet not found.');
            redirect('/admin/?section=escrow');
        }
        $moneyStep('escrow', (string)$wallet['status'], $status, '/admin/?section=escrow');
        $inTx(function () use ($wid, $wallet, $status, $logAdminOrderEvent) {
            if ($status === 'released') {
                \IqpBox\Services\EscrowService::releaseWallet($wid, (int)auth()['id']);   // per milestone, with ledger entries
            } elseif ($status === 'refunded') {
                \IqpBox\Services\EscrowService::refundWallet($wid, (int)auth()['id']);    // what is held goes back; released stays
            } else {
                \DB::run('UPDATE escrow_wallets SET status=?, updated_at=NOW() WHERE id=?', [$status, $wid]);
            }
            $after = \DB::fetch('SELECT amount_released FROM escrow_wallets WHERE id=?', [$wid]); $released = (float)($after['amount_released'] ?? 0);
            $logAdminOrderEvent((int)$wallet['order_id'], 'escrow_wallet_status_changed', $wallet['status'], $status, ['wallet_id' => $wid]);
            audit('escrow.update', 'escrow_wallet', $wid, ['status' => $wallet['status'], 'released' => $wallet['amount_released']], ['status' => $status, 'released' => $released]);
        }, '/admin/?section=escrow');
        flash('success', 'Escrow wallet updated.');
        redirect('/admin/?section=escrow');
    }

    redirect('/admin/');
}

// ── Current section ──
$section = preg_replace('/[^a-z]/', '', $_GET['section'] ?? 'dashboard');
$canSee = fn(string $sec): bool => \IqpBox\Security\StaffAccess::canSection(auth(), $sec);
if (!$canSee($section)) { flash('error', 'That page is not part of your role. Ask the CEO if you need it.'); redirect('/admin/?section=dashboard'); }
$approvalsPending = \IqpBox\Security\StaffAccess::isCeo(auth()) ? \IqpBox\Services\AdminApprovalService::pendingCount() : 0;
$flashes = getFlash();
$advancedSections = ['rfqs','offers','disputes','escrow','verifications','payouts'];
if (in_array($section, $advancedSections, true) && !$advancedReady) {
    flash('error', 'Advanced sections unavailable until latest schema.sql is imported.');
    redirect('/admin/?section=dashboard');
}
$advancedTables = [
    'rfqs',
    'rfq_quotes',
    'offers',
    'seller_verification',
    'seller_payouts',
    'disputes',
    'escrow_wallets',
    'escrow_milestones',
    'order_events',
];
$advancedHealth = [];
foreach ($advancedTables as $tbl) {
    $advancedHealth[$tbl] = dbTableExists($tbl);
}

$aiReady = function_exists('isClaudeConfigured') && isClaudeConfigured();

// ── Dashboard stats (consolidated + cached) ──
$dashboardData = (new \IqpBox\Repositories\DashboardStatsRepository())->getCached();
$stats = $dashboardData['stats'];
$paidRevenue = $dashboardData['paidRevenue'];
$expenseTotal = $dashboardData['expenseTotal'];
$payrollTotal = $dashboardData['payrollTotal'];
$cashflow = $dashboardData['cashflow'];
$crmCount = $dashboardData['crmCount'];
$activeLeads = $dashboardData['activeLeads'];
$phase18 = $dashboardData['phase18'];

$adminNav = [
    'dashboard'  => ['📊', 'Dashboard'],
    'products'   => ['🌿', 'Products'.($stats['pending']>0?' ⚠️'.$stats['pending']:'')],
    'orders'     => ['📦', 'Orders'],
    'users'      => ['👥', 'Users'],
    'categories' => ['🏷️', 'Categories'],
    'market'     => ['📈', 'Market Prices'],
    'blog'       => ['📰', 'Blog'],
    'newsletter' => ['📧', 'Newsletter'.($stats['subscribers']>0?' ('.$stats['subscribers'].')':'')],
    'alerts'     => ['🔔', 'Price Alerts'.($stats['alerts']>0?' ('.$stats['alerts'].')':'')],
    'rfqs'       => ['🧾', 'RFQs'.($stats['rfqs_open']>0?' ('.$stats['rfqs_open'].')':'')],
    'offers'     => ['🤝', 'Offers'],
    'reviews'    => ['⭐', 'Reviews'],
    'golive'     => ['🚦', 'Go-live checklist'],
    'prices'     => ['🏷️', 'Market prices'],
    'currencies' => ['💱', 'Currencies'],
    'crypto' => ['🪙', 'Crypto payments'],
    'partners' => ['🤝', 'Partners'],
    'agents' => ['🧑🏾‍🌾', 'Agents'],
    'quality' => ['🏷️', 'Quality grades'],
    'worldresults' => ['📈', 'Farm World results'],
    'languages' => ['🗣️', 'Languages'],
    'coops' => ['🏛️', 'Cooperatives'],
    'harvest' => ['🗓️', 'Harvest calendar'],
    'exportdocs' => ['🚢', 'Export documents'],
    'exportrules' => ['🗺️', 'Export rules'],
    'marketdays' => ['📅', 'Market days'],
    'worldperf'  => ['📱', 'Farm World speed'],
    'disputes'   => ['⚖️', 'Disputes'.($stats['disputes']>0?' ('.$stats['disputes'].')':'')],
    'escrow'     => ['🔐', 'Escrow'.($stats['escrow_open']>0?' ('.$stats['escrow_open'].')':'')],
    'verifications' => ['✅', 'Verifications'],
    'payouts'    => ['💸', 'Payouts'.($stats['payouts']>0?' ('.$stats['payouts'].')':'')],
    'enquiries'  => ['📬', 'Enquiries'.($stats['enquiries']>0?' ('.$stats['enquiries'].')':'')],
    'reports'    => ['📑', 'Reports'],
    'inventory'  => ['🏭', 'Inventory'],
    'crm'        => ['🧾', 'CRM'],
    'finance'    => ['💰', 'Finance'],
    'kpi'        => ['📈', 'KPI'],
    'ai'         => ['🤖', 'AI'],
    'settings'   => ['⚙️', 'Settings'],
    'logs'       => ['📋',  'Audit Trail'],
    'approvals'  => ['🛡️', 'Approvals' . ($approvalsPending > 0 ? ' (' . $approvalsPending . ')' : '')],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="robots" content="noindex, nofollow"/>
  <title>Admin — IQP Farms Limited</title>
  <meta name="site-url" content="<?= SITE_URL ?>" />
  <link rel="icon" href="../assets/images/favicon-32.png" sizes="32x32"/>
  <link rel="stylesheet" href="../assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
  <script src="/assets/vendor/chart-4.4.1.umd.min.js" defer></script>
  <meta name="csrf" content="<?= csrfToken() ?>"/>
</head>
<body>
<?php include __DIR__ . '/partials/top.php'; ?>
<?php if (!\IqpBox\Security\TwoFactor::available()): ?><div role="alert" style="background:#FBEAE6;color:#0D4D2C;padding:10px 16px;font-size:14px">Two-step sign-in is off because <code>APP_KEY</code> is missing from your .env. Add it (see docs/GO_LIVE_IQPBOX.md) so admin accounts are protected.</div><?php endif; ?>
<button id="admBurger" aria-label="Menu" data-drawer="toggle" style="display:none;position:fixed;top:12px;left:12px;z-index:9600;width:44px;height:44px;border-radius:10px;background:#FFFFFF;border:1px solid #12633A;color:#12633A;font-size:20px;cursor:pointer">☰</button>
<div id="admOverlay" data-drawer="close" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9400"></div>


<!-- Topbar -->
<div class="topbar">
  <div style="display:flex;align-items:center;gap:12px">
    <img src="../assets/images/logo-80.webp" srcset="../assets/images/logo-80.webp 1x, ../assets/images/logo-160.webp 2x" alt="IQP Admin" width="31" height="28" style="height:28px;object-fit:contain;margin-right:8px"/>
    <span style="color:#12633A;font-weight:900;font-size:16px">IQP Admin</span>
    <span style="color:#E2E6DF;font-size:13px">|</span>
    <span style="color:#5E655C;font-size:13px"><?= date('D, d M Y H:i') ?></span>
    <?php if($stats['pending']>0): ?>
      <a href="?section=products" style="background:#FFF4D6;color:#7A5A00;padding:3px 10px;border-radius:20px;font-size:13px;font-weight:700">⚠️ <?=$stats['pending']?> pending</a>
    <?php endif; ?>
  </div>
  <div style="display:flex;gap:8px;align-items:center">
    <span style="color:#5E655C;font-size:13px"><?= h(auth()['name']) ?></span><?php $__r = auth()['role'] ?? ''; if ($__r === 'superadmin'): ?><span style="background:linear-gradient(135deg,#7A5A00,#7A5A00);color:#F3F5F1;padding:2px 9px;border-radius:20px;font-size:13px;font-weight:900;letter-spacing:.5px">★ CEO</span><?php else: ?><span style="background:rgba(18,99,58,.15);color:#12633A;border:1px solid #E2E6DF;padding:2px 9px;border-radius:20px;font-size:13px;font-weight:800">ADMIN</span><?php endif; ?>
    <form method="POST" action="/admin/logout.php" style="display:inline;margin:0"><?=csrfField()?><button class="btn btn-red btn-sm" data-confirm="Sign out?">🚪 Sign Out</button></form>
  </div>
</div>

<nav class="admin-mobile-nav" aria-label="Admin navigation">
  <a href="?section=dashboard" class="<?=$section==='dashboard'?'active':''?>">📊 Dashboard</a>
  <?php if ($canSee('products')): ?><a href="?section=products" class="<?=$section==='products'?'active':''?>">🌿 Products</a><?php endif; ?>
  <?php if ($canSee('orders')): ?><a href="?section=orders" class="<?=$section==='orders'?'active':''?>">📦 Orders</a><?php endif; ?>
  <?php if ($canSee('users')): ?><a href="?section=users" class="<?=$section==='users'?'active':''?>">👥 Users</a><?php endif; ?>
  <?php if ($canSee('crm')): ?><a href="crm.php">🤝 CRM</a><?php endif; ?>
  <a href="?section=approvals">🛡️ Approvals<?= $approvalsPending ? ' (' . $approvalsPending . ')' : '' ?></a>
  <?php if ((auth()['role'] ?? '') === 'superadmin'): ?><a href="finance.php">💰 Finance</a><?php endif; ?>
  <?php if ((auth()['role'] ?? '') === 'superadmin'): ?><a href="business.php">🧠 Business OS</a><?php endif; ?>
</nav>

<div class="admin-wrap">
  <!-- Sidebar -->
  <div class="sidebar">
    <div class="sidebar-logo">
      <div class="name">IQP Farms Limited🌿</div>
      <div class="sub">Admin Dashboard</div>
    </div>
    <div class="nav-section">Main</div>
    <a href="?section=approvals" class="nav-item <?=$section==='approvals'?'active':''?>"><?=$adminNav['approvals'][0]?> <?=$adminNav['approvals'][1]?></a>
    <?php foreach(array_filter(['dashboard','products','orders','users'], $canSee) as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Content</div>
    <?php foreach(array_filter(['categories','market','blog'], $canSee) as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Marketing</div>
    <?php foreach(array_filter(['newsletter','alerts','rfqs','offers','reviews','prices','currencies','crypto','partners','agents','quality','worldresults','languages','coops','harvest','exportdocs','exportrules','marketdays','disputes','escrow','verifications','payouts','enquiries'], $canSee) as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">System</div>
    <?php foreach(array_filter(['golive','worldperf','logs'], $canSee) as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Business OS</div>
    <?php foreach(array_filter(['inventory','crm','finance','kpi','ai','reports','settings'], $canSee) as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Business Links</div>
      <?php if ((auth()['role'] ?? '') === 'superadmin'): ?><a href="business.php" class="nav-item">🧠 Business OS</a><?php endif; ?>
      <?php if ($canSee('riders')): ?><a href="riders.php" class="nav-item">🛵 Riders</a><?php endif; ?>
      <a href="documents.php" class="nav-item">📁 Documents</a>
      <?php if ($canSee('world')): ?><a href="world.php" class="nav-item">🌍 Farm World</a><?php endif; ?>
      <a href="sop-library.php" class="nav-item">📚 SOP Library</a>
      <a href="../import-services.php" class="nav-item">📄 Import / Export</a>
  </div>

  <!-- Main -->
  <div class="main">
    <?php foreach($flashes as $f): ?>
      <div class="flash flash-<?=h($f['type'])?>" role="alert" aria-live="polite"><?=h($f['msg'])?></div>
    <?php endforeach; ?>

    <?php
    // ═══════════════════════════════════════════════
    // DASHBOARD
    // ═══════════════════════════════════════════════
    if ($section === 'dashboard'):
      include __DIR__ . '/sections/dashboard.php';
    // ═══════════════════════════════════════════════
    // PRODUCTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'products'):
      include __DIR__ . '/sections/products.php';
    // ═══════════════════════════════════════════════
    // ORDERS
    // ═══════════════════════════════════════════════
    elseif ($section === 'orders'):
      include __DIR__ . '/sections/orders.php';
    // ═══════════════════════════════════════════════
    // USERS
    // ═══════════════════════════════════════════════
    elseif ($section === 'users'):
      include __DIR__ . '/sections/users.php';
    // ═══════════════════════════════════════════════
    // CATEGORIES
    // ═══════════════════════════════════════════════
    elseif ($section === 'categories'):
      include __DIR__ . '/sections/categories.php';
    elseif ($section === 'blog'):
      include __DIR__ . '/sections/blog.php';
    // ═══════════════════════════════════════════════
    // MARKET PRICES
    // ═══════════════════════════════════════════════
    elseif ($section === 'market'):
      include __DIR__ . '/sections/market.php';
    // ═══════════════════════════════════════════════
    // NEWSLETTER
    // ═══════════════════════════════════════════════
    elseif ($section === 'newsletter'):
      include __DIR__ . '/sections/newsletter.php';
    // ═══════════════════════════════════════════════
    // PRICE ALERTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'alerts'):
      include __DIR__ . '/sections/alerts.php';
    // ═══════════════════════════════════════════════
    // RFQS
    // ═══════════════════════════════════════════════
    elseif ($section === 'rfqs'):
      include __DIR__ . '/sections/rfqs.php';
    // ═══════════════════════════════════════════════
    // OFFERS
    // ═══════════════════════════════════════════════
    elseif ($section === 'offers'):
      include __DIR__ . '/sections/offers.php';
    // ═══════════════════════════════════════════════
    // DISPUTES
    // ═══════════════════════════════════════════════
    elseif ($section === 'disputes'):
      include __DIR__ . '/sections/disputes.php';
    // ═══════════════════════════════════════════════
    // ESCROW
    // ═══════════════════════════════════════════════
    elseif ($section === 'escrow'):
      include __DIR__ . '/sections/escrow.php';
    // ═══════════════════════════════════════════════
    // VERIFICATIONS
    // ═══════════════════════════════════════════════
    elseif ($section === 'verifications'):
      include __DIR__ . '/sections/verifications.php';
    // ═══════════════════════════════════════════════
    // PAYOUTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'payouts'):
      include __DIR__ . '/sections/payouts.php';
    // ═══════════════════════════════════════════════
    // ENQUIRIES
    // ═══════════════════════════════════════════════
    elseif ($section === 'enquiries'):
      include __DIR__ . '/sections/enquiries.php';
    elseif ($section === 'reviews'):
      include __DIR__ . '/sections/reviews.php';
    elseif ($section === 'marketdays'):
      include __DIR__ . '/sections/marketdays.php';
    elseif ($section === 'currencies'):
      include __DIR__ . '/sections/currencies.php';
    elseif ($section === 'crypto'):
      include __DIR__ . '/sections/crypto.php';
    elseif ($section === 'partners'):
      include __DIR__ . '/sections/partners.php';
    elseif (in_array($section, ['agents', 'quality', 'worldresults', 'languages', 'coops', 'harvest', 'exportdocs', 'exportrules'], true)):
      include __DIR__ . '/sections/' . $section . '.php';
    elseif ($section === 'prices'):
      include __DIR__ . '/sections/prices.php';
    elseif ($section === 'golive'):
      include __DIR__ . '/sections/golive.php';
    elseif ($section === 'worldperf'):
      include __DIR__ . '/sections/worldperf.php';
    // ═══════════════════════════════════════════════
    // INVENTORY
    // ═══════════════════════════════════════════════
    elseif ($section === 'inventory'):
      include __DIR__ . '/sections/inventory.php';
    // ═══════════════════════════════════════════════
    // CRM
    // ═══════════════════════════════════════════════
    elseif ($section === 'crm'):
      include __DIR__ . '/sections/crm.php';
    // ═══════════════════════════════════════════════
    // FINANCE
    // ═══════════════════════════════════════════════
    elseif ($section === 'finance'):
      include __DIR__ . '/sections/finance.php';
    // ═══════════════════════════════════════════════
    // KPI
    // ═══════════════════════════════════════════════
    elseif ($section === 'kpi'):
      include __DIR__ . '/sections/kpi.php';
    // ═══════════════════════════════════════════════
    // AI
    // ═══════════════════════════════════════════════
    elseif ($section === 'ai'):
      include __DIR__ . '/sections/ai.php';
    // ═══════════════════════════════════════════════
    // SETTINGS
    // ═══════════════════════════════════════════════
    elseif ($section === 'settings'):
      include __DIR__ . '/sections/settings.php';
    // ═══════════════════════════════════════════════
    // REPORTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'reports' || $section === 'analytics'):
      include __DIR__ . '/sections/reports.php';
    // ═══════════════════════════════════════════════
    // ACTIVITY LOG
    // ═══════════════════════════════════════════════
    elseif ($section === 'logs'):
      include __DIR__ . '/sections/logs.php';
    elseif ($section === 'approvals'):
      include __DIR__ . '/sections/approvals.php'; ?>
    <?php endif; ?>

  </div><!-- /main -->
</div><!-- /admin-wrap -->



<!-- v15.13: the product photo upload lives in assets/js/admin-ui.js (data-upload-photo) -->
</body>
</html>
}