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
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $act = sanitize($_POST['act'] ?? '');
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

    if ($act === 'save_settings') {
        if (!\IqpBox\Security\Permission::can('settings.edit')) {
            flash('error', 'Only the CEO account can change settings.');
            redirect('/admin/?section=settings');
        }
        \DB::run('CREATE TABLE IF NOT EXISTS app_settings (setting_key VARCHAR(100) PRIMARY KEY, setting_value TEXT, updated_by INT NULL, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
        $allowed = ['site_name','contact_email','whatsapp_number','ai_model','ai_max_tokens','ai_temperature','telegram_chat_id','email_notifications','gateway_paystack','gateway_flutterwave','gateway_wallet','stats_min_display','features_enabled','order_expiry_hours','escrow_auto_release_days','smtp_host','smtp_port','smtp_secure','smtp_user','smtp_pass','smtp_from'];
        $uid = (int)(auth()['id'] ?? 0); $saved = 0;
        foreach ($allowed as $k) {
            if (!array_key_exists($k, $_POST)) { continue; }
            $v = is_string($_POST[$k]) ? trim($_POST[$k]) : (string)$_POST[$k];
            if ($k === 'smtp_pass' && $v === '') { continue; } // write-only: blank keeps existing
            if (strlen($v) > 2000) { $v = substr($v, 0, 2000); }
            \DB::run('INSERT INTO app_settings (setting_key,setting_value,updated_by) VALUES (?,?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value), updated_by=VALUES(updated_by)', [$k, $v, $uid]);
            $saved++;
        }
        audit('settings.update', 'app_settings', null, null, ['keys' => $saved]);
        flash('success', "Settings saved ({$saved} updated).");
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
                '<div style="font-family:Arial,sans-serif;max-width:520px;margin:0 auto;background:#0f1f0f;color:#d1fae5;padding:24px;border-radius:12px">'
                . '<h2 style="color:#22c55e;margin:0 0 10px">✅ Email delivery works</h2>'
                . '<p>This is a test from your IQPBox admin. If you can read this, transactional emails (orders, payments, RFQ quotes) will reach your buyers.</p>'
                . '<p style="color:#6b7280;font-size:12px">Sent ' . date('d M Y H:i') . ' · iQP Farms Limited</p></div>', true);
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

    if ($act === 'product_status') {
        $pid    = (int)$_POST['pid'];
        $status = in_array($_POST['status'],['active','rejected','inactive','pending']) ? $_POST['status'] : 'inactive';
        $before = \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]);
        \DB::run('UPDATE products SET status=? WHERE id=?', [$status, $pid]);
        $after = \DB::fetch('SELECT id,name,status,price,stock,badge,seller_id FROM products WHERE id=?', [$pid]);
        $auditAction = $status === 'active' ? 'approval.grant' : ($status === 'rejected' ? 'approval.reject' : 'product.edit');
        audit($auditAction, 'product', $pid, $before, $after);
        flash('success', 'Product updated.');
        redirect('/admin/?section=products');
    }

    if ($act === 'order_status') {
        $oid    = (int)$_POST['oid'];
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

    if ($act === 'user_status') {
        $uid    = (int)$_POST['uid'];
        $status = $_POST['status']==='suspended' ? 'suspended' : 'active';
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
        $uid  = (int)$_POST['uid'];
        $role = in_array($_POST['role'] ?? '', ['buyer','farmer','wholesaler','admin','superadmin'], true) ? $_POST['role'] : 'buyer';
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
        $pid = (int)$_POST['pid'];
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
        $eid = (int)$_POST['eid'];
        $before = \DB::fetch('SELECT * FROM enquiries WHERE id=?', [$eid]);
        \DB::run('DELETE FROM enquiries WHERE id=?', [$eid]);
        audit('deletion', 'enquiry', $eid, $before, null);
        flash('success', 'Enquiry deleted.');
        redirect('/admin/?section=enquiries');
    }

    if ($act === 'mark_enquiry_read') {
        \DB::run('UPDATE enquiries SET status="read" WHERE id=?', [(int)$_POST['eid']]);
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
        $trend   = in_array($_POST['trend'],['up','down','stable']) ? $_POST['trend'] : 'stable';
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

    if ($act === 'add_category') {
        $name  = sanitize($_POST['cat_name']  ?? '');
        $icon  = sanitize($_POST['cat_icon']  ?? '🌿');
        $slug  = slugify($name);
        $color = sanitize($_POST['cat_color'] ?? '#22c55e');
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
        $cid = (int)$_POST['cid'];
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
        $aid = (int)$_POST['aid'];
        $before = \DB::fetch('SELECT * FROM price_alerts WHERE id=?', [$aid]);
        \DB::run('DELETE FROM price_alerts WHERE id=?', [$aid]);
        audit('deletion', 'price_alert', $aid, $before, null);
        flash('success','Alert deleted.');
        redirect('/admin/?section=alerts');
    }

    if ($act === 'feature_product') {
        $pid   = (int)$_POST['pid'];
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
            ? $_POST['status'] : 'submitted';
        \DB::run('UPDATE rfq_quotes SET status=?, updated_at=NOW() WHERE id=?', [$status, $qid]);
        flash('success', 'Quote status updated.');
        redirect('/admin/?section=rfqs');
    }

    if ($act === 'offer_status') {
        $oid = (int)($_POST['oid'] ?? 0);
        $status = in_array($_POST['status'] ?? '', ['pending','countered','accepted','declined','expired','cancelled'], true)
            ? $_POST['status'] : 'pending';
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
            audit('dispute.update', 'dispute', $did, ['status' => $d['status']], ['status' => $status, 'note' => $note]);
        });
        flash('success', 'Dispute updated.');
        redirect('/admin/?section=disputes');
    }

    if ($act === 'verification_level') {
        $sid = (int)($_POST['seller_id'] ?? 0);
        $level = in_array($_POST['verification_level'] ?? '', ['none','basic','premium'], true)
            ? $_POST['verification_level'] : 'none';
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
            \DB::run(
                'UPDATE seller_payouts SET status=?, reference=?, processed_by=?, processed_at=NOW() WHERE id=?',
                [$status, $ref ?: ($p['reference'] ?? null), auth()['id'], $pid]
            );
            audit('payout.update', 'payout', $pid, ['status' => $p['status'], 'reference' => $p['reference'] ?? null], ['status' => $status, 'reference' => $ref ?: ($p['reference'] ?? null)]);
        });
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
    'newsletter' => ['📧', 'Newsletter'.($stats['subscribers']>0?' ('.$stats['subscribers'].')':'')],
    'alerts'     => ['🔔', 'Price Alerts'.($stats['alerts']>0?' ('.$stats['alerts'].')':'')],
    'rfqs'       => ['🧾', 'RFQs'.($stats['rfqs_open']>0?' ('.$stats['rfqs_open'].')':'')],
    'offers'     => ['🤝', 'Offers'],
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
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width, initial-scale=1.0"/>
  <meta name="robots" content="noindex, nofollow"/>
  <title>Admin — IQP Farms Admin</title>
  <meta name="site-url" content="<?= SITE_URL ?>" />
  <link rel="icon" href="../assets/images/favicon.svg" type="image/svg+xml"/><link rel="icon" href="../assets/images/favicon-32.png" sizes="32x32"/>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    body{font-family:'Segoe UI',system-ui,sans-serif;background:#0a0f0a;color:#f0fdf0;min-height:100vh;display:flex;flex-direction:column}
    a{color:inherit;text-decoration:none}
    ::-webkit-scrollbar{width:5px}::-webkit-scrollbar-track{background:#050d05}::-webkit-scrollbar-thumb{background:#166534;border-radius:3px}
    .admin-wrap{display:flex;flex:1;min-height:0}
    /* Sidebar */
    .sidebar{width:220px;background:#050d05;border-right:1px solid #166534;padding:20px 0;flex-shrink:0;position:sticky;top:44px;height:calc(100vh - 44px);overflow-y:auto}
    .sidebar-logo{padding:0 18px 20px;border-bottom:1px solid #166534;margin-bottom:14px}
    .sidebar-logo .name{font-weight:900;font-size:17px;color:#22c55e}
    .sidebar-logo .sub{font-size:11px;color:#6b7280;margin-top:2px}
    .nav-item{display:flex;align-items:center;gap:9px;padding:9px 18px;font-size:13px;color:#86efac;transition:background .15s;border-left:3px solid transparent;white-space:nowrap}
    .nav-item:hover,.nav-item.active{background:#052e16;color:#22c55e;border-left-color:#22c55e}
    .nav-section{padding:12px 18px 6px;font-size:10px;color:#374151;text-transform:uppercase;letter-spacing:1px;font-weight:700}
    /* Topbar */
    .topbar{background:rgba(5,13,5,.98);border-bottom:1px solid #166534;padding:8px 20px;display:flex;justify-content:space-between;align-items:center;position:sticky;top:0;z-index:200;backdrop-filter:blur(10px)}
    /* Main */
    .main{flex:1;padding:26px;overflow-x:auto;overflow-y:auto}
    .page-title{font-size:22px;font-weight:800;color:#d1fae5;margin-bottom:24px}
    /* Cards */
    .card{background:#0f1f0f;border:1px solid #166534;border-radius:16px}
    /* Stat grid */
    .stat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:12px;margin-bottom:24px}
    .stat-card{background:#0f1f0f;border:1px solid #166534;border-radius:14px;padding:18px;text-align:center;transition:border-color .2s}
    .stat-card:hover{border-color:#22c55e}
    .stat-val{font-size:24px;font-weight:900;margin-bottom:4px}
    .stat-lbl{color:#6b7280;font-size:11px}
    .stat-sub{color:#374151;font-size:10px;margin-top:3px}
    /* Buttons */
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:5px;padding:7px 14px;border-radius:10px;border:none;font-family:inherit;font-weight:700;font-size:13px;cursor:pointer;transition:opacity .2s}
    .btn:hover{opacity:.85}
    .btn-green{background:linear-gradient(135deg,#16a34a,#15803d);color:#fff}
    .btn-yellow{background:#854d0e;color:#fde68a}
    .btn-red{background:#7f1d1d;color:#fca5a5}
    .btn-blue{background:#1e3a5f;color:#93c5fd}
    .btn-gray{background:#1f2937;color:#9ca3af}
    .btn-purple{background:#3b0764;color:#d8b4fe}
    .btn-sm{padding:5px 10px;font-size:11px;border-radius:8px}
    /* Table */
    table{width:100%;border-collapse:collapse}
    th{text-align:left;color:#6b7280;font-size:11px;text-transform:uppercase;letter-spacing:1px;padding:11px 12px;border-bottom:1px solid #166534;white-space:nowrap}
    td{padding:11px 12px;border-bottom:1px solid #0a0f0a;vertical-align:middle;font-size:13px}
    tr:hover td{background:rgba(5,46,22,.3)}
    /* Badge */
    .badge{display:inline-block;padding:3px 9px;border-radius:20px;font-size:10px;font-weight:700;white-space:nowrap}
    .badge-green{background:#052e16;border:1px solid #22c55e;color:#22c55e}
    .badge-yellow{background:#1c1a00;border:1px solid #f59e0b;color:#f59e0b}
    .badge-red{background:#450a0a;border:1px solid #ef4444;color:#ef4444}
    .badge-blue{background:#0c2444;border:1px solid #3b82f6;color:#93c5fd}
    .badge-gray{background:#1f2937;border:1px solid #6b7280;color:#9ca3af}
    .badge-purple{background:#1e0a2e;border:1px solid #a855f7;color:#d8b4fe}
    /* Forms */
    .form-label{display:block;color:#86efac;font-size:12px;font-weight:600;margin-bottom:4px}
    .form-input{display:block;width:100%;padding:8px 12px;background:#052e16;border:1px solid #166534;border-radius:10px;color:#f0fdf0;outline:none;font-family:inherit;font-size:13px;margin-bottom:12px}
    .form-input:focus{border-color:#22c55e}
    .form-input::placeholder{color:#4b5563}
    select.form-input option{background:#0f1f0f}
    textarea.form-input{resize:vertical;min-height:80px}
    .form-grid{display:grid;grid-template-columns:1fr 1fr;gap:14px}
    .span-full{grid-column:1/-1}
    /* Flash */
    .flash{padding:12px 16px;border-radius:10px;margin-bottom:16px;font-weight:600;font-size:13px}
    .flash-success{background:#052e16;border:1px solid #22c55e;color:#86efac}
    .flash-error{background:#450a0a;border:1px solid #ef4444;color:#fca5a5}
    .flash-info{background:#0c2444;border:1px solid #3b82f6;color:#93c5fd}
    /* Chart bar (CSS-only for analytics) */
    .bar-wrap{display:flex;flex-direction:column;gap:8px}
    .bar-row{display:flex;align-items:center;gap:10px;font-size:12px}
    .bar-label{width:110px;color:#86efac;text-align:right;flex-shrink:0;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
    .bar-track{flex:1;background:#052e16;border-radius:4px;height:20px;overflow:hidden;position:relative}
    .bar-fill{height:100%;border-radius:4px;background:linear-gradient(90deg,#16a34a,#22c55e);transition:width .6s ease;min-width:2px;display:flex;align-items:center;padding-left:6px}
    .bar-val{font-size:11px;color:#052e16;font-weight:700;white-space:nowrap}
    /* Responsive */
    .admin-mobile-nav{display:none;overflow-x:auto;gap:8px;padding:10px 16px;background:#0a0f0a;border-bottom:1px solid #166534;-webkit-overflow-scrolling:touch}
    .admin-mobile-nav a{flex-shrink:0;padding:8px 12px;border-radius:8px;font-size:12px;font-weight:600;color:#86efac;text-decoration:none;white-space:nowrap}
    .admin-mobile-nav a.active{background:rgba(34,197,94,.12);border:1px solid #166534;color:#22c55e}
    
  
    .admin-input{background:#052e16;border:1px solid #166534;border-radius:9px;color:#f0fdf0;padding:10px 12px;font-family:inherit;font-size:14px;outline:none}
    .admin-input:focus{border-color:#22c55e}
    @media(max-width:900px){.admin-charts{grid-template-columns:1fr!important}}

    /* ── Enhanced responsive (mobile / tablet / laptop) ── */
    *{box-sizing:border-box}
    .main{min-width:0;overflow-x:hidden}
    .card{max-width:100%}
    table{width:100%;border-collapse:collapse}
    .stat-grid{grid-template-columns:repeat(auto-fill,minmax(150px,1fr))}
    @media(max-width:1200px){
      .admin-charts{grid-template-columns:1fr!important}
    }
    @media(max-width:900px){
      .sidebar{display:none}
      .main{padding:16px}
      .admin-mobile-nav{display:flex;overflow-x:auto;gap:6px;padding:10px;-webkit-overflow-scrolling:touch}
      .admin-mobile-nav a{white-space:nowrap;flex-shrink:0}
      .stat-grid{grid-template-columns:repeat(2,1fr)!important;gap:10px}
      .page-title{font-size:18px}
      .card{padding:16px!important}
      [style*="grid-template-columns:1fr 1fr"],[style*="grid-template-columns: 1fr 1fr"],
      [style*="grid-template-columns:2fr 1fr"],[style*="grid-template-columns:1fr 1fr 1fr"]{grid-template-columns:1fr!important}
    }
    @media(max-width:560px){
      .stat-grid{grid-template-columns:1fr!important}
      .main{padding:12px}
      input,select,textarea{max-width:100%}
    }
  
    /* ═══ ROBUST ADMIN RESPONSIVE (drawer nav) ═══ */
    .admin-wrap{display:flex;min-height:100vh}
    .sidebar{width:230px;flex-shrink:0;overflow-y:auto}
    .main{flex:1;min-width:0;overflow-x:hidden;padding:24px}
    .admin-mobile-nav{display:none}
    * { box-sizing:border-box }
    .main img{max-width:100%;height:auto}
    @media(max-width:1200px){ .admin-charts{grid-template-columns:1fr!important} }
    @media(max-width:960px){
      #admBurger{display:block!important}
      .main table{display:block;overflow-x:auto;white-space:nowrap;-webkit-overflow-scrolling:touch;max-width:100%}
      .sidebar{position:fixed;top:0;left:0;bottom:0;z-index:9500;transform:translateX(-100%);transition:transform .28s ease;box-shadow:4px 0 24px rgba(0,0,0,.5);background:#0a1a0a}
      body.adm-drawer-open .sidebar{transform:translateX(0)}
      body.adm-drawer-open #admOverlay{display:block!important}
      .main{padding:64px 14px 24px}
      .stat-grid{grid-template-columns:repeat(2,1fr)!important;gap:10px}
      [style*="grid-template-columns:2fr 1fr"],[style*="grid-template-columns: 2fr 1fr"],
      [style*="grid-template-columns:1fr 1fr"],[style*="grid-template-columns: 1fr 1fr"],
      [style*="grid-template-columns:1fr 1fr 1fr"],[style*="repeat(3"],[style*="repeat(4"]{grid-template-columns:1fr!important}
      .card{padding:16px!important}
      .page-title{font-size:19px!important}
    }
    @media(max-width:560px){
      .stat-grid{grid-template-columns:1fr!important}
      .main{padding:60px 10px 20px}
      input,select,textarea{max-width:100%}
      .page-title{font-size:17px!important}
    }
  </style>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.1/chart.umd.min.js" defer></script>
  <meta name="csrf" content="<?= csrfToken() ?>"/>
</head>
<body>
<?php if (!\IqpBox\Security\TwoFactor::available()): ?><div role="alert" style="background:#7f1d1d;color:#fee2e2;padding:10px 16px;font-size:14px">Two-step sign-in is off because <code>APP_KEY</code> is missing from your .env. Add it (see docs/GO_LIVE_IQPBOX.md) so admin accounts are protected.</div><?php endif; ?>
<button id="admBurger" aria-label="Menu" onclick="document.body.classList.toggle('adm-drawer-open')" style="display:none;position:fixed;top:12px;left:12px;z-index:9600;width:44px;height:44px;border-radius:10px;background:#0f1f0f;border:1px solid #22c55e;color:#22c55e;font-size:20px;cursor:pointer">☰</button>
<div id="admOverlay" onclick="document.body.classList.remove('adm-drawer-open')" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.6);z-index:9400"></div>


<!-- Topbar -->
<div class="topbar">
  <div style="display:flex;align-items:center;gap:12px">
    <img src="../assets/images/logo.svg" alt="IQP Admin" style="height:28px;object-fit:contain;margin-right:8px"/>
    <span style="color:#22c55e;font-weight:900;font-size:16px">IQP Admin</span>
    <span style="color:#166534;font-size:13px">|</span>
    <span style="color:#6b7280;font-size:13px"><?= date('D, d M Y H:i') ?></span>
    <?php if($stats['pending']>0): ?>
      <a href="?section=products" style="background:#854d0e;color:#fde68a;padding:3px 10px;border-radius:20px;font-size:11px;font-weight:700">⚠️ <?=$stats['pending']?> pending</a>
    <?php endif; ?>
  </div>
  <div style="display:flex;gap:8px;align-items:center">
    <span style="color:#6b7280;font-size:13px"><?= h(auth()['name']) ?></span><?php $__r = auth()['role'] ?? ''; if ($__r === 'superadmin'): ?><span style="background:linear-gradient(135deg,#b8860b,#f0c14b);color:#1a1000;padding:2px 9px;border-radius:20px;font-size:10px;font-weight:900;letter-spacing:.5px">★ CEO</span><?php else: ?><span style="background:rgba(34,197,94,.15);color:#22c55e;border:1px solid #166534;padding:2px 9px;border-radius:20px;font-size:10px;font-weight:800">ADMIN</span><?php endif; ?>
    <form method="POST" action="/admin/logout.php" style="display:inline;margin:0"><?=csrfField()?><button class="btn btn-red btn-sm" onclick="return confirm('Sign out?')">🚪 Sign Out</button></form>
  </div>
</div>

<nav class="admin-mobile-nav" aria-label="Admin navigation">
  <a href="?section=dashboard" class="<?=$section==='dashboard'?'active':''?>">📊 Dashboard</a>
  <a href="?section=products" class="<?=$section==='products'?'active':''?>">🌿 Products</a>
  <a href="?section=orders" class="<?=$section==='orders'?'active':''?>">📦 Orders</a>
  <a href="?section=users" class="<?=$section==='users'?'active':''?>">👥 Users</a>
  <a href="crm.php">🤝 CRM</a>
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
    <?php foreach(['dashboard','products','orders','users'] as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Content</div>
    <?php foreach(['categories','market'] as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Marketing</div>
    <?php foreach(['newsletter','alerts','rfqs','offers','disputes','escrow','verifications','payouts','enquiries'] as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">System</div>
    <?php foreach(['logs'] as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Business OS</div>
    <?php foreach(['inventory','crm','finance','kpi','ai','reports','settings'] as $id): ?>
      <a href="?section=<?=$id?>" class="nav-item <?=$section===$id?'active':''?>"><?=$adminNav[$id][0]?> <?=$adminNav[$id][1]?></a>
    <?php endforeach; ?>
    <div class="nav-section">Business Links</div>
      <?php if ((auth()['role'] ?? '') === 'superadmin'): ?><a href="business.php" class="nav-item">🧠 Business OS</a><?php endif; ?>
      <a href="documents.php" class="nav-item">📁 Documents</a>
      <a href="world.php" class="nav-item">🌍 Farm World</a>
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
    ?>
    <div class="page-title">📊 Dashboard</div>

    <!-- KPI Stats -->
    <div class="stat-grid">
      <?php foreach([
        ['Active Users',      $stats['users'],        '👥', '#3b82f6', ''],
        ['Active Farmers',    $stats['farmers'],       '👨‍🌾','#22c55e',''],
        ['Live Products',     $stats['products'],      '🌿', '#22c55e', $stats['pending'].' pending'],
        ['Total Orders',      $stats['orders'],        '📦', '#a855f7', $stats['orders_today'].' today'],
        ['Revenue (paid)',    '₦'.number_format($stats['revenue'],0),'💰','#22c55e',''],
        ['Revenue (all)',     '₦'.number_format($stats['revenue_all'],0),'💵','#f59e0b',''],
        ['Subscribers',       $stats['subscribers'],   '📧', '#ec4899', ''],
        ['Page Views Today',  $stats['views_today'],   '👁',  '#06b6d4', ''],
      ] as [$lbl,$val,$icon,$color,$sub]): ?>
      <div class="stat-card">
        <div style="font-size:28px;margin-bottom:6px"><?=$icon?></div>
        <div class="stat-val" style="color:<?=$color?>"><?=$val?></div>
        <div class="stat-lbl"><?=$lbl?></div>
        <?php if($sub): ?><div class="stat-sub"><?=h($sub)?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>
    </div>

    <?php
      // Charts — each query independently guarded so schema drift can't 500 the dashboard.
      $chRevLabels=[]; $chRevData=[]; $chStatusLabels=[]; $chStatusData=[]; $chTopLabels=[]; $chTopData=[];
      try {
        $chRevRows = \DB::fetchAll("SELECT DATE_FORMAT(created_at,'%b') AS m, SUM(total) AS rev FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 6 MONTH) AND status NOT IN ('cancelled','refunded') GROUP BY YEAR(created_at),MONTH(created_at) ORDER BY YEAR(created_at),MONTH(created_at)");
        $chRevLabels = array_column($chRevRows,'m'); $chRevData = array_map('floatval', array_column($chRevRows,'rev'));
      } catch (\Throwable $e) { error_log('chart revenue: '.$e->getMessage()); }
      try {
        $chStatusRows = \DB::fetchAll("SELECT status, COUNT(*) AS n FROM orders GROUP BY status");
        $chStatusLabels = array_column($chStatusRows,'status'); $chStatusData = array_map('intval', array_column($chStatusRows,'n'));
      } catch (\Throwable $e) { error_log('chart status: '.$e->getMessage()); }
      try {
        $chTopRows = \DB::fetchAll("SELECT p.name, SUM(oi.qty) AS sold FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN orders o ON o.id=oi.order_id WHERE o.status NOT IN ('cancelled','refunded') GROUP BY p.id ORDER BY sold DESC LIMIT 5");
        $chTopLabels = array_map(fn($r)=>mb_strimwidth((string)$r['name'],0,18,'…'), $chTopRows); $chTopData = array_map('intval', array_column($chTopRows,'sold'));
      } catch (\Throwable $e) { error_log('chart top: '.$e->getMessage()); }
    ?>
    <div style="display:grid;grid-template-columns:2fr 1fr;gap:20px;margin-bottom:24px" class="admin-charts">
      <div class="card" style="padding:20px"><h3 style="color:#d1fae5;font-weight:700;margin-bottom:14px;font-size:15px">💰 Revenue — Last 6 Months</h3><canvas id="chRevenue" height="120"></canvas></div>
      <div class="card" style="padding:20px"><h3 style="color:#d1fae5;font-weight:700;margin-bottom:14px;font-size:15px">📦 Orders by Status</h3><canvas id="chStatus" height="150"></canvas></div>
    </div>
    <div class="card" style="padding:20px;margin-bottom:24px"><h3 style="color:#d1fae5;font-weight:700;margin-bottom:14px;font-size:15px">🏆 Top 5 Products by Units Sold</h3><canvas id="chTop" height="70"></canvas></div>
    <script>
    window.addEventListener('load', function(){
      if (typeof Chart === 'undefined') return;
      Chart.defaults.color='#86efac'; Chart.defaults.borderColor='rgba(22,101,52,.25)'; Chart.defaults.font.family='inherit';
      var mk=function(id,cfg){var el=document.getElementById(id); if(el) new Chart(el,cfg);};
      mk('chRevenue',{type:'line',data:{labels:<?= json_encode($chRevLabels ?: ['No data']) ?>,datasets:[{label:'Revenue',data:<?= json_encode($chRevData ?: [0]) ?>,borderColor:'#22c55e',backgroundColor:'rgba(34,197,94,.12)',fill:true,tension:.35,borderWidth:2,pointRadius:3}]},options:{plugins:{legend:{display:false}},scales:{y:{beginAtZero:true,ticks:{callback:v=>'₦'+Number(v).toLocaleString()}}}}});
      mk('chStatus',{type:'doughnut',data:{labels:<?= json_encode($chStatusLabels ?: ['No orders']) ?>,datasets:[{data:<?= json_encode($chStatusData ?: [1]) ?>,backgroundColor:['#22c55e','#3b82f6','#f59e0b','#a855f7','#ef4444','#06b6d4','#ec4899'],borderWidth:0}]},options:{plugins:{legend:{position:'bottom',labels:{padding:12,font:{size:11}}}},cutout:'62%'}});
      mk('chTop',{type:'bar',data:{labels:<?= json_encode($chTopLabels ?: ['No sales']) ?>,datasets:[{label:'Units sold',data:<?= json_encode($chTopData ?: [0]) ?>,backgroundColor:'#16a34a',borderRadius:6,barThickness:34}]},options:{indexAxis:'y',plugins:{legend:{display:false}},scales:{x:{beginAtZero:true}}}});
    });
    </script>


    <div class="card" style="padding:18px;margin-bottom:20px;background:#041207;border:1px solid #11331a">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <div style="display:flex;flex-direction:column;gap:6px">
          <span style="font-weight:700;color:#d1fae5">Phase 18 Business OS Summary</span>
          <span style="color:#c7f9d1;font-size:13px;max-width:680px">The same owner business dashboard metrics are now surfaced in admin so the executive team can see orders, revenue, CRM and operations status directly from the admin home screen.</span>
        </div>
        <?php if ((auth()['role'] ?? '') === 'superadmin'): ?><a href="business.php" class="btn btn-blue btn-sm">Open Business OS</a><?php endif; ?>
      </div>
      <div class="stat-grid">
        <?php foreach([
          ['Orders', $phase18['orders_total'], '📦', '#22c55e'],
          ['Active products', $phase18['active_products'], '🌿', '#22c55e'],
          ['Buyers', $phase18['buyers'], '👥', '#3b82f6'],
          ['Suppliers', $phase18['suppliers'], '🧑‍🌾', '#22c55e'],
          ['CRM contacts', $phase18['crm_contacts'], '🧾', '#f59e0b'],
          ['Paid revenue', '₦'.number_format($phase18['paid_revenue'],0), '💰', '#22c55e'],
          ['Expenses', '₦'.number_format($phase18['expenses'],0), '📉', '#ef4444'],
          ['Profit estimate', '₦'.number_format($phase18['profit_estimate'],0), '📈', '#f59e0b'],
          ['Cashflow', '₦'.number_format($phase18['cashflow'],0), '💵', '#06b6d4'],
          ['Orders today', $phase18['orders_today'], '⏱', '#22c55e'],
          ['Pending orders', $phase18['orders_pending'], '⚠️', '#f59e0b'],
          ['Delivered orders', $phase18['orders_delivered'], '✅', '#22c55e'],
          ['Active leads', $phase18['active_leads'], '📌', '#a855f7'],
        ] as [$lbl,$val,$icon,$color]): ?>
          <div class="stat-card">
            <div style="font-size:28px;margin-bottom:6px"><?=$icon?></div>
            <div class="stat-val" style="color:<?=$color?>"><?=h((string)$val)?></div>
            <div class="stat-lbl"><?=h($lbl)?></div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>

    <div class="card" style="padding:18px;margin-bottom:20px;background:#06130c;border:1px solid #334155">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap;margin-bottom:14px">
        <div>
          <span style="font-weight:700;color:#d1fae5">Phase 19 — SEO, Security & Performance</span>
          <div style="color:#c7d2cb;font-size:13px;line-height:1.6;max-width:700px;margin-top:8px">Prepare the next phase by auditing metadata, Open Graph tags, robots/sitemap coverage, session security, CSRF protection, XSS/SQL hardening, file validation, and front-end caching.</div>
        </div>
        <span class="badge badge-blue">Next up</span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px">
        <span class="badge badge-green">Meta titles & descriptions</span>
        <span class="badge badge-green">Open Graph & Twitter cards</span>
        <span class="badge badge-yellow">CSRF / XSS hardening</span>
        <span class="badge badge-yellow">Secure sessions & auth</span>
        <span class="badge badge-blue">Image/CSS/JS optimization</span>
        <span class="badge badge-blue">Query / cache review</span>
      </div>
    </div>

    <div class="card" style="padding:18px;margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <span style="font-weight:700;color:#d1fae5">🩺 System Health (Advanced Marketplace)</span>
        <span class="badge <?=$advancedReady?'badge-green':'badge-red'?>"><?=$advancedReady?'READY':'SCHEMA MISSING'?></span>
      </div>
      <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:8px">
        <?php foreach($advancedHealth as $tbl=>$ok): ?>
          <div style="background:#052e16;border:1px solid <?=$ok?'#166534':'#7f1d1d'?>;border-radius:10px;padding:8px 10px;font-size:12px;display:flex;justify-content:space-between;align-items:center">
            <span style="color:#86efac"><?=h($tbl)?></span>
            <span style="color:<?=$ok?'#22c55e':'#ef4444'?>;font-weight:700"><?=$ok?'OK':'MISSING'?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <?php if(!$advancedReady): ?>
        <div style="margin-top:10px;color:#fca5a5;font-size:12px">
          Import latest <code>iqp-schema.sql</code> to enable RFQ, offers, escrow, disputes, and payouts.
        </div>
      <?php endif; ?>
    </div>

    <div class="card" style="padding:18px;margin-bottom:20px;background:#041207;border:1px solid #11331a">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;margin-bottom:12px">
        <span style="font-weight:700;color:#d1fae5">🤖 AI Integration</span>
        <span class="badge <?=$aiReady?'badge-green':'badge-red'?>"><?=$aiReady?'CONNECTED':'NOT CONNECTED'?></span>
      </div>
      <div style="color:#c7f9d1;font-size:13px;line-height:1.5">
        <?= $aiReady
            ? 'Claude is configured and ready to generate marketplace copy and seller strategy.'
            : 'Claude AI is not currently available. Check CLAUDE_API_KEY and ensure the PHP cURL extension is enabled.' ?>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">
      <!-- Recent Orders -->
      <div class="card" style="overflow:hidden">
        <div style="padding:16px 18px;border-bottom:1px solid #166534;display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:700;color:#d1fae5">Recent Orders</span>
          <a href="?section=orders" style="color:#22c55e;font-size:12px">View All →</a>
        </div>
        <table>
          <thead><tr><th>Ref</th><th>Buyer</th><th>Total</th><th>Status</th></tr></thead>
          <tbody>
          <?php
          $recentOrders = \DB::fetchAll('SELECT o.order_ref,u.name AS buyer,o.total,o.status,o.created_at FROM orders o JOIN users u ON u.id=o.buyer_id ORDER BY o.created_at DESC LIMIT 6');
          foreach($recentOrders as $o):
            $bc=match($o['status']){'delivered'=>'badge-green','cancelled','refunded'=>'badge-red','shipped'=>'badge-blue',default=>'badge-yellow'};
          ?>
          <tr>
            <td style="color:#22c55e;font-weight:700;font-size:12px"><?=h($o['order_ref'])?></td>
            <td><?=h(mb_substr($o['buyer'],0,16))?></td>
            <td style="font-weight:700">₦<?=number_format($o['total'],0)?></td>
            <td><span class="badge <?=$bc?>"><?=ucfirst($o['status'])?></span></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <!-- Top Products by views -->
      <div class="card" style="overflow:hidden">
        <div style="padding:16px 18px;border-bottom:1px solid #166534;display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:700;color:#d1fae5">Top Products (7 days)</span>
          <a href="?section=reports" style="color:#22c55e;font-size:12px">Reports →</a>
        </div>
        <?php
        $topProds = [];
        try {
            $topProds = \DB::fetchAll('SELECT p.name,p.price,p.unit,COUNT(pv.id) AS views FROM product_views pv JOIN products p ON p.id=pv.product_id WHERE pv.viewed_at >= DATE_SUB(NOW(),INTERVAL 7 DAY) AND p.status="active" GROUP BY p.id ORDER BY views DESC LIMIT 6');
        } catch (\Throwable $e) {
            error_log('top products widget: '.$e->getMessage());
            try { $topProds = \DB::fetchAll('SELECT name,price,unit,0 AS views FROM products WHERE status="active" ORDER BY created_at DESC LIMIT 6'); }
            catch (\Throwable $e2) { $topProds = []; }
        }
        ?>
        <table>
          <thead><tr><th>Product</th><th>Price</th><th>Views</th></tr></thead>
          <tbody>
          <?php foreach($topProds as $p): ?>
          <tr>
            <td style="color:#d1fae5;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($p['name'])?></td>
            <td>₦<?=number_format($p['price'],0)?></td>
            <td style="color:#22c55e;font-weight:700"><?=$p['views']?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>

    <!-- Pending Products -->
    <?php
    $pendingProds = \DB::fetchAll('SELECT p.id,p.name,p.price,p.unit,p.origin,p.badge,c.name AS cat,u.name AS seller,p.created_at FROM products p JOIN categories c ON c.id=p.category_id JOIN users u ON u.id=p.seller_id WHERE p.status="pending" ORDER BY p.created_at ASC LIMIT 10');
    if(!empty($pendingProds)):
    ?>
    <div class="card" style="overflow:hidden;margin-bottom:20px">
      <div style="padding:16px 18px;border-bottom:1px solid #166534">
        <span style="font-weight:700;color:#d1fae5">⏳ Pending Product Approvals (<?=count($pendingProds)?>)</span>
      </div>
      <table>
        <thead><tr><th>Product</th><th>Category</th><th>Seller</th><th>Price</th><th>Submitted</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($pendingProds as $p): ?>
        <tr>
          <td style="font-weight:600;color:#d1fae5;max-width:160px"><?=h($p['name'])?></td>
          <td style="color:#6b7280"><?=h($p['cat'])?></td>
          <td style="color:#86efac"><?=h($p['seller'])?></td>
          <td>₦<?=number_format($p['price'],0)?>/<?=h($p['unit'])?></td>
          <td style="color:#6b7280;font-size:11px"><?=date('d M Y H:i',strtotime($p['created_at']))?></td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="active"/><button class="btn btn-green btn-sm">✓ Approve</button></form>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="rejected"/><button class="btn btn-red btn-sm">✕ Reject</button></form>
              <a href="<?= SITE_URL ?>/products.php?p=<?=$p['id']?>" target="_blank" class="btn btn-gray btn-sm">👁 View</a>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <!-- New Enquiries -->
    <?php if($stats['enquiries']>0):
      $newEnq = \DB::fetchAll("SELECT * FROM enquiries WHERE status='new' ORDER BY created_at DESC LIMIT 4");
    ?>
    <div class="card" style="overflow:hidden">
      <div style="padding:16px 18px;border-bottom:1px solid #166534;display:flex;justify-content:space-between">
        <span style="font-weight:700;color:#d1fae5">📬 New Enquiries</span>
        <a href="?section=enquiries" style="color:#22c55e;font-size:12px">View All →</a>
      </div>
      <table>
        <thead><tr><th>Name</th><th>Email</th><th>Subject</th><th>Date</th><th></th></tr></thead>
        <tbody>
        <?php foreach($newEnq as $e): ?>
        <tr>
          <td style="font-weight:600"><?=h($e['name'])?></td>
          <td><a href="mailto:<?=h($e['email'])?>" style="color:#22c55e"><?=h($e['email'])?></a></td>
          <td style="color:#6b7280;max-width:180px"><?=h(mb_substr($e['subject']?:$e['message'],0,50))?>…</td>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M H:i',strtotime($e['created_at']))?></td>
          <td>
            <form method="POST" style="display:inline"><?=csrfField()?><input type="hidden" name="act" value="mark_enquiry_read"/><input type="hidden" name="eid" value="<?=$e['id']?>"/><button class="btn btn-blue btn-sm">Mark Read</button></form>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════
    // PRODUCTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'products'):
      $sf      = preg_replace('/[^a-z]/','', $_GET['s'] ?? '');
      $pq      = trim((string)($_GET['q'] ?? ''));
      $pPage   = max(1, (int)($_GET['pg'] ?? 1));
      $pPer    = 25;
      $conds   = []; $binds = [];
      if ($sf !== '') { $conds[] = "p.status = ?"; $binds[] = $sf; }
      if ($pq !== '') { $conds[] = "p.name LIKE ?"; $binds[] = '%' . $pq . '%'; }
      $sfWhere = $conds ? ('WHERE ' . implode(' AND ', $conds)) : '';
      $pTotal  = (int)(\DB::fetch("SELECT COUNT(*) AS n FROM products p $sfWhere", $binds)['n'] ?? 0);
      $pPages  = max(1, (int)ceil($pTotal / $pPer));
      if ($pPage > $pPages) { $pPage = $pPages; }
      $pOff    = ($pPage - 1) * $pPer;
      $allProds = \DB::fetchAll(
          "SELECT p.id,p.name,p.price,p.unit,p.stock,p.status,p.badge,p.rating,p.reviews_count,
                  p.image,p.image_path,COALESCE(p.listing_type,'company') AS listing_type,c.name AS cat,u.name AS seller,u.id AS seller_id,p.created_at
           FROM products p
           JOIN categories c ON c.id=p.category_id
           JOIN users u ON u.id=p.seller_id
           $sfWhere
           ORDER BY (p.status='pending') DESC, p.created_at DESC
           LIMIT $pPer OFFSET $pOff", $binds
      );
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div class="page-title" style="margin:0">🌿 Products</div>
      <div style="display:flex;gap:5px;flex-wrap:wrap">
        <?php foreach([''=> 'All','pending'=>'Pending','active'=>'Active','rejected'=>'Rejected','inactive'=>'Inactive'] as $v=>$l): ?>
          <a href="?section=products&s=<?=$v?>&pg=1" class="btn <?=($sf===$v)?'btn-green':'btn-gray'?> btn-sm"><?=$l?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>#</th><th>Product</th><th>Category</th><th>Seller</th><th>Price</th><th>Stock</th><th>Rating</th><th>Status</th><th>Badge</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($allProds as $p):
          $bc=match($p['status']){'active'=>'badge-green','pending'=>'badge-yellow','rejected'=>'badge-red',default=>'badge-gray'};
        ?>
        <tr>
          <td style="color:#374151"><?=$p['id']?></td>
          <td>
            <div style="display:flex;align-items:center;gap:8px">
              <?php $imgV = !empty($p['image_path']) ? @filemtime(dirname(__DIR__).'/'.$p['image_path']) ?: time() : 0; ?>
              <img id="pimg<?=$p['id']?>"
                   src="<?= !empty($p['image_path']) ? '/'.h(ltrim($p['image_path'],'/')).'?v='.$imgV : '' ?>"
                   alt="" style="width:46px;height:46px;object-fit:cover;border-radius:8px;border:1px solid #166534;<?= empty($p['image_path']) ? 'display:none' : '' ?>"/>
              <span id="pemoji<?=$p['id']?>" style="width:46px;height:46px;display:<?= empty($p['image_path']) ? 'flex' : 'none' ?>;align-items:center;justify-content:center;background:#052e16;border-radius:8px;font-size:20px"><?=h($p['image'])?></span>
              <div style="min-width:0">
                <div style="font-weight:600;color:#d1fae5;max-width:150px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($p['name'])?></div>
                <label class="btn btn-gray btn-sm" style="padding:2px 8px;font-size:10px;cursor:pointer;margin-top:3px;display:inline-block" id="plbl<?=$p['id']?>">📷 Photo
                  <input type="file" accept="image/jpeg,image/png,image/webp" style="display:none"
                    onchange="iqpUploadPhoto(this, <?=$p['id']?>)"/>
                </label>
              </div>
            </div>
          </td>
          <td style="color:#6b7280"><?=h($p['cat'])?></td>
          <td><a href="?section=users&search=<?=urlencode($p['seller'])?>" style="color:#86efac"><?=h(mb_substr($p['seller'],0,18))?></a></td>
          <td style="white-space:nowrap">₦<?=number_format($p['price'],0)?>/<?=h($p['unit'])?></td>
          <td style="color:<?=$p['stock']<10?'#ef4444':'#22c55e'?>;font-weight:700"><?=number_format($p['stock'])?></td>
          <td style="color:#f59e0b">★ <?=number_format($p['rating'],1)?> (<?=$p['reviews_count']?>)</td>
          <td>
            <span class="badge <?=$bc?>"><?=ucfirst($p['status'])?></span>
            <div style="margin-top:5px">
              <?php $isB2b = ($p['listing_type'] ?? 'company') === 'b2b'; ?>
              <span class="badge <?= $isB2b ? 'badge-yellow' : 'badge-green' ?>" style="font-size:9px"><?= $isB2b ? '🤝 B2B' : '🏢 Market' ?></span>
              <form method="POST" style="display:inline;margin-left:3px">
                <?= csrfField() ?>
                <input type="hidden" name="act" value="product_listing"/>
                <input type="hidden" name="product_id" value="<?=$p['id']?>"/>
                <input type="hidden" name="listing_type" value="<?= $isB2b ? 'company' : 'b2b' ?>"/>
                <button type="submit" class="btn btn-gray btn-sm" style="padding:1px 5px;font-size:9px" title="Switch platform">⇄</button>
              </form>
            </div>
          </td>
          <td style="color:#6b7280;font-size:11px"><?=h($p['badge']??'—')?></td>
          <td>
            <div style="display:flex;gap:3px;flex-wrap:wrap">
              <a href="<?= SITE_URL ?>/products.php?p=<?=$p['id']?>" target="_blank" class="btn btn-gray btn-sm">👁</a>
              <?php if($p['status']==='pending'): ?>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="active"/><button class="btn btn-green btn-sm">✓</button></form>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="rejected"/><button class="btn btn-red btn-sm">✕</button></form>
              <?php elseif($p['status']==='active'): ?>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="inactive"/><button class="btn btn-yellow btn-sm">Pause</button></form>
              <?php elseif($p['status']==='inactive'||$p['status']==='rejected'): ?>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="product_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><input type="hidden" name="status" value="active"/><button class="btn btn-green btn-sm">Restore</button></form>
              <?php endif; ?>
              <!-- Set badge -->
              <form method="POST" style="margin:0;display:flex;gap:3px">
                <?=csrfField()?><input type="hidden" name="act" value="feature_product"/><input type="hidden" name="pid" value="<?=$p['id']?>"/>
                <input type="text" name="badge" placeholder="Badge…" value="<?=h($p['badge']??'')?>" style="background:#052e16;border:1px solid #166534;border-radius:7px;color:#f0fdf0;padding:4px 7px;font-size:11px;width:80px"/>
                <button class="btn btn-purple btn-sm">★</button>
              </form>
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="delete_product"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><button class="btn btn-red btn-sm" onclick="return confirm('Delete this product?')">🗑</button></form>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-top:14px;flex-wrap:wrap;gap:10px">
      <form method="GET" action="/admin/" style="display:flex;gap:6px;align-items:center">
        <input type="hidden" name="section" value="products"/>
        <?php if ($sf): ?><input type="hidden" name="s" value="<?=h($sf)?>"/><?php endif; ?>
        <input type="text" name="q" value="<?=h($pq)?>" placeholder="Search product name…" style="padding:7px 10px;border-radius:8px;border:1px solid #166534;background:#0a1a0a;color:#d1fae5;font-size:12px"/>
        <button class="btn btn-green btn-sm" type="submit">🔍 Search</button>
        <?php if ($pq !== ''): ?><a class="btn btn-gray btn-sm" href="/admin/?section=products<?= $sf ? '&s='.h($sf) : '' ?>">✕ Clear</a><?php endif; ?>
      </form>
      <div style="display:flex;gap:8px;align-items:center;font-size:12px;color:#86efac">
        <?php $qs = ($pq !== '' ? '&q=' . rawurlencode($pq) : '') . ($sf ? '&s=' . h($sf) : ''); ?>
        <?php if ($pPage > 1): ?><a class="btn btn-gray btn-sm" href="/admin/?section=products&pg=<?=$pPage-1?><?=$qs?>">← Prev</a><?php endif; ?>
        <span>Page <?=$pPage?> of <?=$pPages?> · <?=$pTotal?> products</span>
        <?php if ($pPage < $pPages): ?><a class="btn btn-gray btn-sm" href="/admin/?section=products&pg=<?=$pPage+1?><?=$qs?>">Next →</a><?php endif; ?>
      </div>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // ORDERS
    // ═══════════════════════════════════════════════
    elseif ($section === 'orders'):
      $sf = preg_replace('/[^a-z]/','', $_GET['s'] ?? '');
      $oWhere = $sf ? "WHERE o.status='$sf'" : '';
      $allOrders = \DB::fetchAll(
          "SELECT o.id,o.order_ref,u.name AS buyer_name,u.email AS buyer_email,
                  o.total,o.status,o.payment_status,o.shipping_name,o.shipping_phone,
                  COUNT(oi.id) AS item_count, o.created_at
           FROM orders o
           JOIN users u ON u.id=o.buyer_id
           LEFT JOIN order_items oi ON oi.order_id=o.id
           $oWhere
           GROUP BY o.id
           ORDER BY o.created_at DESC
           LIMIT 200"
      );
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div class="page-title" style="margin:0">📦 Orders</div>
      <div style="display:flex;gap:5px;flex-wrap:wrap">
        <?php foreach([''=> 'All','pending'=>'Pending','processing'=>'Processing','shipped'=>'Shipped','delivered'=>'Delivered','cancelled'=>'Cancelled'] as $v=>$l): ?>
          <a href="?section=orders&s=<?=$v?>" class="btn <?=($sf===$v)?'btn-green':'btn-gray'?> btn-sm"><?=$l?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Ref</th><th>Buyer</th><th>Ship To</th><th>Items</th><th>Total</th><th>Status</th><th>Payment</th><th>Date</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($allOrders as $o):
          $bc=match($o['status']){'delivered'=>'badge-green','cancelled','refunded'=>'badge-red','shipped'=>'badge-blue',default=>'badge-yellow'};
          $pc=$o['payment_status']==='paid'?'badge-green':'badge-yellow';
        ?>
        <tr>
          <td style="color:#22c55e;font-weight:700;font-size:12px;white-space:nowrap"><?=h($o['order_ref'])?></td>
          <td><div style="font-weight:600"><?=h(mb_substr($o['buyer_name'],0,16))?></div><div style="color:#6b7280;font-size:11px"><?=h($o['buyer_email'])?></div></td>
          <td style="color:#6b7280;font-size:12px"><?=h(mb_substr($o['shipping_name']??'',0,16))?><br><?=h($o['shipping_phone']??'')?></td>
          <td style="text-align:center"><?=$o['item_count']?></td>
          <td style="font-weight:700;white-space:nowrap">₦<?=number_format($o['total'],0)?></td>
          <td><span class="badge <?=$bc?>"><?=ucfirst($o['status'])?></span></td>
          <td><span class="badge <?=$pc?>"><?=ucfirst($o['payment_status'])?></span></td>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y',strtotime($o['created_at']))?></td>
          <td>
            <div style="display:flex;gap:4px;flex-wrap:wrap">
              <form method="POST" style="display:flex;gap:3px;align-items:center">
                <?=csrfField()?><input type="hidden" name="act" value="order_status"/><input type="hidden" name="oid" value="<?=$o['id']?>"/>
                <select name="status" class="form-input" style="margin:0;padding:4px 6px;width:110px;font-size:11px">
                  <?php foreach(array_merge([$o['status']], \IqpBox\Support\StateMachine::allowed('order', (string)$o['status'])) as $s): ?>
                    <option value="<?=$s?>" <?=$o['status']===$s?'selected':''?>><?=ucfirst($s)?></option>
                  <?php endforeach; ?>
                </select>
                <button class="btn btn-blue btn-sm">✓</button>
              </form>
              <?php if($o['payment_status']!=='paid' && \IqpBox\Security\Permission::can('payment.mark_paid')): ?>
              <details style="margin-top:4px"><summary class="btn btn-gray btn-sm" style="cursor:pointer">Mark paid by hand</summary>
              <form method="POST" style="margin:6px 0 0;display:grid;gap:4px;min-width:220px"><?=csrfField()?><input type="hidden" name="act" value="payment_status"/><input type="hidden" name="oid" value="<?=$o['id']?>"/>
                <span style="color:#fde68a;font-size:11px">The gateway did not confirm this payment. Only do this if you can see the money.</span>
                <input name="reason" class="form-input" minlength="10" required placeholder="Reason, e.g. bank transfer on statement" aria-label="Reason" style="margin:0;font-size:12px"/>
                <input name="reference" class="form-input" required placeholder="Bank or gateway reference" aria-label="Reference" style="margin:0;font-size:12px"/>
                <button class="btn btn-green btn-sm">Mark paid</button></form></details>
              <?php endif; ?>
            </div>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // USERS
    // ═══════════════════════════════════════════════
    elseif ($section === 'users'):
      $roleFilter = preg_replace('/[^a-z]/','', $_GET['role'] ?? '');
      $rWhere = $roleFilter ? "WHERE u.role='$roleFilter'" : '';
      $allUsers = \DB::fetchAll(
          "SELECT u.*,COUNT(DISTINCT p.id) AS products,COUNT(DISTINCT o.id) AS orders,
                  COALESCE(SUM(o.total),0) AS spend
           FROM users u
           LEFT JOIN products p ON p.seller_id=u.id
           LEFT JOIN orders o   ON o.buyer_id=u.id
           $rWhere
           GROUP BY u.id ORDER BY u.created_at DESC LIMIT 200"
      );
    ?>
    <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:20px;flex-wrap:wrap;gap:10px">
      <div class="page-title" style="margin:0">👥 Users</div>
      <div style="display:flex;gap:5px;flex-wrap:wrap">
        <?php foreach([''=> 'All','buyer'=>'Buyers','farmer'=>'Farmers','wholesaler'=>'Wholesalers','admin'=>'Admins'] as $v=>$l): ?>
          <a href="?section=users&role=<?=$v?>" class="btn <?=($roleFilter===$v)?'btn-green':'btn-gray'?> btn-sm"><?=$l?></a>
        <?php endforeach; ?>
      </div>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>#</th><th>Name</th><th>Email</th><th>Role</th><th>Products</th><th>Orders</th><th>Total Spend</th><th>Status</th><th>Joined</th><th>Actions</th></tr></thead>
        <tbody>
        <?php foreach($allUsers as $u):
          $isMe=$u['id']===(int)auth()['id'];
          $rc=match($u['role']){'admin'=>'badge-purple','farmer','wholesaler'=>'badge-green',default=>'badge-blue'};
        ?>
        <tr>
          <td style="color:#374151"><?=$u['id']?></td>
          <td><span style="font-weight:600"><?=h(mb_substr($u['name'],0,18))?></span><?php if($isMe): ?> <span style="color:#22c55e;font-size:10px">(You)</span><?php endif; ?></td>
          <td style="color:#6b7280;font-size:12px"><?=h($u['email'])?></td>
          <td><span class="badge <?=$rc?>" style="text-transform:capitalize"><?=h($u['role'])?></span></td>
          <td style="text-align:center"><?=$u['products']?></td>
          <td style="text-align:center"><?=$u['orders']?></td>
          <td>₦<?=number_format($u['spend'],0)?></td>
          <td><span class="badge <?=$u['status']==='active'?'badge-green':'badge-red'?>"><?=ucfirst($u['status'])?></span></td>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y',strtotime($u['created_at']))?></td>
          <td>
            <?php if(!$isMe): ?>
            <div style="display:flex;gap:3px;flex-wrap:wrap">
              <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="user_status"/><input type="hidden" name="uid" value="<?=$u['id']?>"/><input type="hidden" name="status" value="<?=$u['status']==='active'?'suspended':'active'?>"/><button class="btn <?=$u['status']==='active'?'btn-red':'btn-green'?> btn-sm"><?=$u['status']==='active'?'Suspend':'Restore'?></button></form>
              <form method="POST" style="display:flex;gap:3px;align-items:center">
                <?=csrfField()?><input type="hidden" name="act" value="user_role"/><input type="hidden" name="uid" value="<?=$u['id']?>"/>
                <select name="role" class="form-input" style="margin:0;padding:4px 6px;width:100px;font-size:11px">
                  <?php foreach((auth()['role'] ?? '') === 'superadmin' ? ['buyer','farmer','wholesaler','admin','superadmin'] : ['buyer','farmer','wholesaler'] as $r): ?><option value="<?=$r?>" <?=$u['role']===$r?'selected':''?>><?=ucfirst($r)?></option><?php endforeach; ?>
                </select>
                <button class="btn btn-blue btn-sm">Set</button>
              </form>
            </div>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // CATEGORIES
    // ═══════════════════════════════════════════════
    elseif ($section === 'categories'):
      $cats = \DB::fetchAll('SELECT c.*,(SELECT COUNT(*) FROM products WHERE category_id=c.id AND status="active") AS prod_count FROM categories c ORDER BY sort_order');
    ?>
    <div style="display:grid;grid-template-columns:1fr 320px;gap:20px;align-items:start">
      <div>
        <div class="page-title">🏷️ Categories</div>
        <div class="card" style="overflow:hidden">
          <table>
            <thead><tr><th>Icon</th><th>Name</th><th>Slug</th><th>Products</th><th>Status</th><th>Action</th></tr></thead>
            <tbody>
            <?php foreach($cats as $c): ?>
            <tr>
              <td style="font-size:22px"><?=h($c['icon'])?></td>
              <td style="font-weight:600;color:#d1fae5"><?=h($c['name'])?></td>
              <td style="color:#6b7280;font-size:12px"><?=h($c['slug'])?></td>
              <td style="text-align:center;color:#22c55e;font-weight:700"><?=$c['prod_count']?></td>
              <td><span class="badge <?=$c['active']?'badge-green':'badge-gray'?>"><?=$c['active']?'Active':'Hidden'?></span></td>
              <td>
                <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="toggle_category"/><input type="hidden" name="cid" value="<?=$c['id']?>"/><button class="btn <?=$c['active']?'btn-yellow':'btn-green'?> btn-sm"><?=$c['active']?'Hide':'Show'?></button></form>
              </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card" style="padding:22px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px">+ Add Category</h3>
        <form method="POST">
          <?=csrfField()?><input type="hidden" name="act" value="add_category"/>
          <label class="form-label">Name *</label><input class="form-input" name="cat_name" placeholder="e.g. Groundnuts" required/>
          <label class="form-label">Icon (emoji)</label><input class="form-input" name="cat_icon" placeholder="🥜" maxlength="4"/>
          <label class="form-label">Color</label><input class="form-input" type="color" name="cat_color" value="#22c55e" style="height:40px;padding:4px"/>
          <button class="btn btn-green" style="width:100%;padding:12px">Add Category</button>
        </form>
      </div>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // MARKET PRICES
    // ═══════════════════════════════════════════════
    elseif ($section === 'market'):
      $allPrices = \DB::fetchAll('SELECT m1.* FROM market_prices m1 INNER JOIN (SELECT crop,MAX(id) AS mid FROM market_prices GROUP BY crop) m2 ON m1.crop=m2.crop AND m1.id=m2.mid ORDER BY m1.crop');
    ?>
    <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start">
      <div>
        <div class="page-title">📈 Market Prices</div>
        <div class="card" style="overflow-x:auto">
          <table>
            <thead><tr><th>Crop</th><th>Price (₦/kg)</th><th>Change</th><th>Trend</th><th>Volume</th><th>Updated</th></tr></thead>
            <tbody>
            <?php foreach($allPrices as $m): $up=$m['trend']==='up'; ?>
            <tr>
              <td style="font-weight:700;color:#d1fae5"><?=h($m['crop'])?></td>
              <td style="font-weight:700;color:#22c55e">₦<?=number_format($m['price'],2)?></td>
              <td><span class="<?=$up?'up':'down'?>" style="font-weight:700"><?=$up?'▲':'▼'?> ₦<?=number_format(abs($m['change_amt']),2)?></span></td>
              <td><span class="badge <?=$up?'badge-green':($m['trend']==='down'?'badge-red':'badge-gray')?>"><?=ucfirst($m['trend'])?></span></td>
              <td style="color:#6b7280"><?=h($m['volume']??'')?></td>
              <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y H:i',strtotime($m['recorded_at']))?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="card" style="padding:22px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px">Update Price</h3>
        <form method="POST">
          <?=csrfField()?><input type="hidden" name="act" value="update_market"/>
          <label class="form-label">Crop *</label>
          <input class="form-input" name="crop" list="crop-list" placeholder="e.g. Cassava" required/>
          <datalist id="crop-list"><?php foreach($allPrices as $m): ?><option value="<?=h($m['crop'])?>"><?php endforeach; ?></datalist>
          <label class="form-label">Price (₦/kg) *</label><input class="form-input" type="number" name="price" step="0.01" min="0" required/>
          <label class="form-label">Change Amount (₦)</label><input class="form-input" type="number" name="change_amt" step="0.01" value="0"/>
          <label class="form-label">Trend</label>
          <select class="form-input" name="trend"><option value="up">▲ Up</option><option value="down">▼ Down</option><option value="stable">— Stable</option></select>
          <label class="form-label">Volume (optional)</label><input class="form-input" name="volume" placeholder="e.g. 40 MT"/>
          <label class="form-label">Source *</label><input class="form-input" name="source" required placeholder="e.g. Bodija market, 1 Dec visit"/>
          <button class="btn btn-green" style="width:100%;padding:12px">Update →</button>
        </form>
      </div>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // NEWSLETTER
    // ═══════════════════════════════════════════════
    elseif ($section === 'newsletter'):
      $subs = \DB::fetchAll("SELECT * FROM newsletter_subscribers WHERE status='active' ORDER BY subscribed_at DESC LIMIT 100");
    ?>
    <div class="page-title">📧 Newsletter</div>
    <div style="display:grid;grid-template-columns:1fr 340px;gap:20px;align-items:start;margin-bottom:20px">
      <div class="card" style="overflow:hidden">
        <div style="padding:14px 18px;border-bottom:1px solid #166534;display:flex;justify-content:space-between;align-items:center">
          <span style="font-weight:700;color:#d1fae5">Subscribers (<?=count($subs)?> of <?=$stats['subscribers']?>)</span>
          <form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="newsletter_export"/><button class="btn btn-blue btn-sm">⬇ Export CSV</button></form>
        </div>
        <table>
          <thead><tr><th>Email</th><th>Subscribed</th></tr></thead>
          <tbody>
          <?php foreach($subs as $s): ?>
          <tr>
            <td style="color:#d1fae5"><?=h($s['email'])?></td>
            <td style="color:#6b7280;font-size:11px"><?=date('d M Y H:i',strtotime($s['subscribed_at']))?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <div class="card" style="padding:22px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px">📤 Send Newsletter</h3>
        <div class="flash flash-info" style="font-size:12px">Sends plain text email to all <?=$stats['subscribers']?> active subscribers.</div>
        <form method="POST" style="margin-top:12px">
          <?=csrfField()?><input type="hidden" name="act" value="send_newsletter"/>
          <label class="form-label">Subject *</label><input class="form-input" name="subject" placeholder="Weekly Market Prices — IQP Farms" required/>
          <label class="form-label">Body *</label><textarea class="form-input" name="body" rows="8" placeholder="Write your newsletter content here…" required></textarea>
          <button class="btn btn-green" style="width:100%;padding:12px" onclick="return confirm('Send to <?=$stats['subscribers']?> subscribers?')">Send Newsletter →</button>
        </form>
      </div>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // PRICE ALERTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'alerts'):
      $alerts = \DB::fetchAll('SELECT pa.*,p.name AS prod_name,p.price AS current_price,u.name AS user_name,u.email AS user_email FROM price_alerts pa JOIN products p ON p.id=pa.product_id JOIN users u ON u.id=pa.user_id ORDER BY pa.created_at DESC LIMIT 100');
    ?>
    <div class="page-title">🔔 Price Alerts</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>User</th><th>Product</th><th>Alert</th><th>Current Price</th><th>Status</th><th>Created</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($alerts as $a):
          $fire=($a['direction']==='below'&&$a['current_price']<=$a['threshold'])||($a['direction']==='above'&&$a['current_price']>=$a['threshold']);
        ?>
        <tr>
          <td><div style="font-weight:600"><?=h($a['user_name'])?></div><div style="color:#6b7280;font-size:11px"><?=h($a['user_email'])?></div></td>
          <td style="color:#d1fae5"><?=h($a['prod_name'])?></td>
          <td><span class="badge badge-blue"><?=h($a['direction'])?> ₦<?=number_format($a['threshold'],0)?></span></td>
          <td style="color:<?=$fire?'#22c55e':'#fff'?>;font-weight:700">₦<?=number_format($a['current_price'],0)?><?php if($fire): ?> ✅<?php endif; ?></td>
          <td><span class="badge <?=$a['active']?'badge-green':'badge-gray'?>"><?=$a['active']?'Active':'Triggered'?></span></td>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y',strtotime($a['created_at']))?></td>
          <td><form method="POST" style="margin:0"><?=csrfField()?><input type="hidden" name="act" value="delete_alert"/><input type="hidden" name="aid" value="<?=$a['id']?>"/><button class="btn btn-red btn-sm" onclick="return confirm('Delete?')">🗑</button></form></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // RFQS
    // ═══════════════════════════════════════════════
    elseif ($section === 'rfqs'):
      $rfqs = \DB::fetchAll('SELECT r.*,u.name AS buyer,c.name AS cat FROM rfqs r JOIN users u ON u.id=r.buyer_id LEFT JOIN categories c ON c.id=r.category_id ORDER BY r.created_at DESC LIMIT 120');
      $quotes = \DB::fetchAll('SELECT q.id,q.rfq_id,q.unit_price,q.qty_offer,q.status,q.created_at,u.name AS seller,r.title AS rfq_title FROM rfq_quotes q JOIN users u ON u.id=q.seller_id JOIN rfqs r ON r.id=q.rfq_id ORDER BY q.created_at DESC LIMIT 120');
    ?>
    <div class="page-title">🧾 RFQ Management</div>
    <div class="card" style="overflow-x:auto;margin-bottom:20px">
      <table>
        <thead><tr><th>ID</th><th>Title</th><th>Buyer</th><th>Category</th><th>Qty</th><th>Target</th><th>Status</th><th>Expires</th></tr></thead>
        <tbody>
        <?php foreach($rfqs as $r): ?>
          <tr>
            <td>#<?=$r['id']?></td><td style="color:#d1fae5;font-weight:600"><?=h($r['title'])?></td><td><?=h($r['buyer'])?></td>
            <td><?=h($r['cat']??'General')?></td><td><?=$r['quantity']?> <?=h($r['unit'])?></td>
            <td><?=$r['target_price']?'₦'.number_format($r['target_price'],2):'Negotiable'?></td>
            <td><span class="badge badge-blue"><?=h($r['status'])?></span></td>
            <td style="font-size:11px;color:#6b7280"><?=h($r['expires_at']??'N/A')?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>RFQ</th><th>Seller</th><th>Price</th><th>Qty</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($quotes as $q): ?>
          <tr>
            <td style="color:#d1fae5"><?=h(mb_substr($q['rfq_title'],0,40))?></td>
            <td><?=h($q['seller'])?></td>
            <td>₦<?=number_format($q['unit_price'],2)?></td>
            <td><?=number_format($q['qty_offer'])?></td>
            <td><span class="badge badge-yellow"><?=h($q['status'])?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="quote_status"/><input type="hidden" name="qid" value="<?=$q['id']?>"/>
                <select name="status" class="form-input" style="margin:0;padding:4px 6px;width:120px;font-size:11px"><?php foreach(['submitted','shortlisted','accepted','rejected','withdrawn'] as $s): ?><option value="<?=$s?>" <?=$q['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select>
                <button class="btn btn-blue btn-sm">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // OFFERS
    // ═══════════════════════════════════════════════
    elseif ($section === 'offers'):
      $offers = \DB::fetchAll('SELECT o.*,p.name AS product_name,b.name AS buyer_name,s.name AS seller_name FROM offers o JOIN products p ON p.id=o.product_id JOIN users b ON b.id=o.buyer_id JOIN users s ON s.id=o.seller_id ORDER BY o.created_at DESC LIMIT 150');
    ?>
    <div class="page-title">🤝 Offer Negotiations</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Product</th><th>Buyer</th><th>Seller</th><th>Offer</th><th>Counter</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($offers as $o): ?>
          <tr>
            <td style="color:#d1fae5"><?=h($o['product_name'])?></td><td><?=h($o['buyer_name'])?></td><td><?=h($o['seller_name'])?></td>
            <td>₦<?=number_format($o['offer_price'],2)?> × <?=$o['qty']?></td><td><?=$o['counter_price']?'₦'.number_format($o['counter_price'],2):'—'?></td>
            <td><span class="badge badge-blue"><?=h($o['status'])?></span></td>
            <td><form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="offer_status"/><input type="hidden" name="oid" value="<?=$o['id']?>"/><select name="status" class="form-input" style="margin:0;padding:4px 6px;width:120px;font-size:11px"><?php foreach(['pending','countered','accepted','declined','expired','cancelled'] as $s): ?><option value="<?=$s?>" <?=$o['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // DISPUTES
    // ═══════════════════════════════════════════════
    elseif ($section === 'disputes'):
      $disputes = \DB::fetchAll('SELECT d.*,o.order_ref,u.name AS opened_name,a.name AS against_name FROM disputes d JOIN orders o ON o.id=d.order_id JOIN users u ON u.id=d.opened_by LEFT JOIN users a ON a.id=d.against_user_id ORDER BY d.created_at DESC LIMIT 120');
    ?>
    <div class="page-title">⚖️ Dispute Center</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Order</th><th>Opened By</th><th>Against</th><th>Category</th><th>Subject</th><th>Status</th><th>Resolution</th></tr></thead>
        <tbody>
        <?php foreach($disputes as $d): ?>
          <tr>
            <td style="color:#22c55e"><?=h($d['order_ref'])?></td><td><?=h($d['opened_name'])?></td><td><?=h($d['against_name']??'N/A')?></td>
            <td><?=h($d['category'])?></td><td style="max-width:220px"><?=h($d['subject'])?></td><td><span class="badge badge-yellow"><?=h($d['status'])?></span></td>
            <td><form method="POST" style="display:grid;grid-template-columns:1fr auto;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="dispute_status"/><input type="hidden" name="did" value="<?=$d['id']?>"/><select name="status" class="form-input" style="margin:0;padding:4px 6px;font-size:11px"><?php foreach(array_merge([$d['status']], \IqpBox\Support\StateMachine::allowed('dispute', (string)$d['status'])) as $s): ?><option value="<?=$s?>" <?=$d['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button><input name="resolution_note" class="form-input" placeholder="Resolution note" style="grid-column:1/-1;margin:0" value="<?=h($d['resolution_note']??'')?>"/></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // ESCROW
    // ═══════════════════════════════════════════════
    elseif ($section === 'escrow'):
      $wallets = \DB::fetchAll('SELECT ew.*,o.order_ref,b.name AS buyer_name,s.name AS seller_name FROM escrow_wallets ew JOIN orders o ON o.id=ew.order_id JOIN users b ON b.id=ew.buyer_id JOIN users s ON s.id=ew.seller_id ORDER BY ew.created_at DESC LIMIT 150');
      $milestones = \DB::fetchAll('SELECT em.*,ew.order_id,o.order_ref FROM escrow_milestones em JOIN escrow_wallets ew ON ew.id=em.escrow_wallet_id JOIN orders o ON o.id=ew.order_id ORDER BY em.created_at DESC LIMIT 200');
    ?>
    <div class="page-title">🔐 Escrow Control Center</div>
    <?php
      $reviewIds = array_filter(array_map('intval', explode(',', (string)(\DB::fetch("SELECT setting_value FROM app_settings WHERE setting_key='escrow_review_orders'")['setting_value'] ?? ''))));
      $reviewRefs = $reviewIds ? \DB::fetchAll('SELECT order_ref FROM orders WHERE id IN (' . implode(',', $reviewIds) . ')') : [];
    ?>
    <?php if ($reviewRefs): ?>
    <div class="card" role="alert" style="border-color:#b45309;margin-bottom:16px"><strong>Needs manual review:</strong> these paid orders hold items from more than one seller, and their escrow was created before the upgrade (all of it to the first seller). Check each seller's share by hand: <?= h(implode(', ', array_column($reviewRefs, 'order_ref'))) ?>.</div>
    <?php endif; ?>
    <div class="card" style="overflow-x:auto;margin-bottom:20px">
      <table>
        <thead><tr><th>Order</th><th>Buyer</th><th>Seller</th><th>Total</th><th>Released</th><th>Held</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($wallets as $w): ?>
          <tr>
            <td style="color:#22c55e"><?=h($w['order_ref'])?></td><td><?=h($w['buyer_name'])?></td><td><?=h($w['seller_name'])?></td>
            <td>₦<?=number_format($w['amount_total'],2)?></td><td style="color:#22c55e">₦<?=number_format($w['amount_released'],2)?></td><td style="color:#f59e0b">₦<?=number_format($w['amount_held'],2)?></td>
            <td><span class="badge badge-blue"><?=h($w['status'])?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="escrow_wallet_status"/><input type="hidden" name="wid" value="<?=$w['id']?>"/>
                <select name="status" class="form-input" style="margin:0;padding:4px 6px;font-size:11px;width:130px"><?php foreach(array_merge([$w['status']], \IqpBox\Support\StateMachine::allowed('escrow', (string)$w['status'])) as $s): ?><option value="<?=$s?>" <?=$w['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select>
                <button class="btn btn-blue btn-sm">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Order</th><th>Milestone</th><th>Amount</th><th>Status</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($milestones as $m): ?>
          <tr>
            <td style="color:#22c55e"><?=h($m['order_ref'])?></td><td><?=h($m['title'])?></td><td>₦<?=number_format($m['amount'],2)?></td>
            <td><span class="badge badge-yellow"><?=h($m['status'])?></span></td>
            <td>
              <form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="escrow_milestone_status"/><input type="hidden" name="mid" value="<?=$m['id']?>"/>
                <select name="status" class="form-input" style="margin:0;padding:4px 6px;font-size:11px;width:120px"><?php foreach(array_merge([$m['status']], \IqpBox\Support\StateMachine::allowed('milestone', (string)$m['status'])) as $s): ?><option value="<?=$s?>" <?=$m['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select>
                <button class="btn btn-blue btn-sm">Save</button>
              </form>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // VERIFICATIONS
    // ═══════════════════════════════════════════════
    elseif ($section === 'verifications'):
      $verifications = \DB::fetchAll('SELECT sv.*,u.name,u.email,u.role FROM seller_verification sv JOIN users u ON u.id=sv.seller_id ORDER BY sv.updated_at DESC LIMIT 120');
    ?>
    <div class="page-title">✅ Seller Verifications</div>
    <?php $nafdacRows = \DB::fetchAll("SELECT p.id,p.name,p.nafdac_no,p.nafdac_status,u.name AS seller FROM products p JOIN users u ON u.id=p.seller_id WHERE p.status='active' ORDER BY FIELD(p.nafdac_status,'pending','none','rejected','approved'), p.name LIMIT 300"); ?>
    <div class="card" style="overflow-x:auto;margin-bottom:20px">
      <h3 style="margin:0 0 6px">NAFDAC numbers</h3>
      <p style="color:#9ca3af;font-size:13px;margin:0 0 12px">A product shows "NAFDAC approved" only after you check its number on the NAFDAC register and approve it here.</p>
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
            <td><div style="font-weight:600"><?=h($v['name'])?></div><div style="font-size:11px;color:#6b7280"><?=h($v['email'])?></div></td>
            <td><?=h($v['role'])?></td><td><?=h($v['company_name']??'—')?></td><td><?=h($v['cac_number']??'—')?></td><td><?=h($v['tax_id']??'—')?></td>
            <td><span class="badge badge-green"><?=h($v['verification_level'])?></span></td>
            <td><form method="POST" style="display:flex;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="verification_level"/><input type="hidden" name="seller_id" value="<?=$v['seller_id']?>"/><select name="verification_level" class="form-input" style="margin:0;padding:4px 6px;font-size:11px"><?php foreach(['none','basic','premium'] as $s): ?><option value="<?=$s?>" <?=$v['verification_level']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // PAYOUTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'payouts'):
      $payouts = \DB::fetchAll('SELECT sp.*,u.name AS seller_name FROM seller_payouts sp JOIN users u ON u.id=sp.seller_id ORDER BY sp.created_at DESC LIMIT 120');
    ?>
    <div class="page-title">💸 Seller Payout Queue</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Seller</th><th>Amount</th><th>Bank</th><th>Account</th><th>Status</th><th>Reference</th><th>Action</th></tr></thead>
        <tbody>
        <?php foreach($payouts as $p): ?>
          <tr>
            <td><?=h($p['seller_name'])?></td><td style="color:#22c55e;font-weight:700">₦<?=number_format($p['amount'],2)?></td>
            <td><?=h($p['bank_name']??'—')?></td><td><?=h($p['account_name']??'')?> (<?=h($p['account_number']??'')?>)</td>
            <td><span class="badge badge-blue"><?=h($p['status'])?></span></td><td><?=h($p['reference']??'—')?></td>
            <td><form method="POST" style="display:grid;grid-template-columns:1fr auto;gap:4px;align-items:center"><?=csrfField()?><input type="hidden" name="act" value="payout_status"/><input type="hidden" name="pid" value="<?=$p['id']?>"/><select name="status" class="form-input" style="margin:0;padding:4px 6px;font-size:11px"><?php foreach(array_merge([$p['status']], \IqpBox\Support\StateMachine::allowed('payout', (string)$p['status'])) as $s): ?><option value="<?=$s?>" <?=$p['status']===$s?'selected':''?>><?=$s?></option><?php endforeach; ?></select><button class="btn btn-blue btn-sm">Save</button><input name="reference" class="form-input" style="grid-column:1/-1;margin:0" placeholder="Transaction reference" value="<?=h($p['reference']??'')?>"/></form></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // ENQUIRIES
    // ═══════════════════════════════════════════════
    elseif ($section === 'enquiries'):
      $enquiries = \DB::fetchAll('SELECT * FROM enquiries ORDER BY status="new" DESC, created_at DESC LIMIT 100');
    ?>
    <div class="page-title">📬 Enquiries</div>
    <?php if(empty($enquiries)): ?>
      <p style="color:#6b7280">No enquiries yet.</p>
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
          <td><a href="mailto:<?=h($e['email'])?>" style="color:#22c55e"><?=h($e['email'])?></a></td>
          <td style="color:#86efac;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($e['subject']??'—')?></td>
          <td style="max-width:220px;color:#6b7280;font-size:12px"><?=h(mb_substr($e['message'],0,80))?>…</td>
          <td><span class="badge <?=$bc?>"><?=ucfirst($e['status'])?></span></td>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y',strtotime($e['created_at']))?></td>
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
    // ═══════════════════════════════════════════════
    // INVENTORY
    // ═══════════════════════════════════════════════
    elseif ($section === 'inventory'):
      $lowStock = \DB::fetchAll('SELECT id,name,stock,moq,status FROM products WHERE status="active" ORDER BY stock ASC LIMIT 12');
      $inventoryEnabled = dbTableExists('inventory_adjustments') || dbTableExists('inventory_locations');
      $locationCount = dbTableExists('inventory_locations') ? \DB::fetch('SELECT COUNT(*) AS n FROM inventory_locations')['n'] ?? 0 : 0;
      $recentAdjustments = $inventoryEnabled ? \DB::fetchAll(
        'SELECT a.*, p.name AS product_name, u.name AS user_name, l.name AS location_name
         FROM inventory_adjustments a
         LEFT JOIN products p ON p.id=a.product_id
         LEFT JOIN users u ON u.id=a.user_id
         LEFT JOIN inventory_locations l ON l.id=a.location_id
         ORDER BY a.created_at DESC LIMIT 12'
      ) : [];
    ?>
    <div class="page-title">🏭 Inventory</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= count($lowStock) ?></div><div class="stat-lbl">Low stock items</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$locationCount) ?></div><div class="stat-lbl">Locations</div></div>
      <div class="stat-card"><div class="stat-val"><?= $inventoryEnabled ? 'Enabled' : 'Unavailable' ?></div><div class="stat-lbl">Inventory module</div></div>
    </div>
    <?php if ($inventoryEnabled): ?>
    <div class="card" style="margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#d1fae5">Low Stock Products</span><a href="../admin/inventory.php" class="btn btn-blue btn-sm">Open Inventory</a></div>
      <table>
        <thead><tr><th>Product</th><th>Stock</th><th>MOQ</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (empty($lowStock)): ?>
            <tr><td colspan="4" style="color:#6b7280">No low stock products found.</td></tr>
          <?php else: foreach ($lowStock as $item): ?>
            <tr>
              <td><?= h($item['name']) ?></td>
              <td><?= h((string)$item['stock']) ?></td>
              <td><?= h((string)$item['moq']) ?></td>
              <td><span class="badge <?= $item['stock'] <= $item['moq'] ? 'badge-red' : 'badge-green' ?>"><?= $item['stock'] <= $item['moq'] ? 'Reorder needed' : 'Healthy' ?></span></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <div class="card" style="overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#d1fae5">Recent Inventory Adjustments</span><span class="badge badge-gray">Latest 12</span></div>
      <table>
        <thead><tr><th>Product</th><th>Change</th><th>Location</th><th>User</th><th>When</th></tr></thead>
        <tbody>
          <?php if (empty($recentAdjustments)): ?>
            <tr><td colspan="5" style="color:#6b7280">No inventory adjustments recorded.</td></tr>
          <?php else: foreach ($recentAdjustments as $adj): ?>
            <tr>
              <td><?= h($adj['product_name'] ?? 'Unknown') ?></td>
              <td><?= h((string)$adj['change_qty']) ?></td>
              <td><?= h($adj['location_name'] ?? 'N/A') ?></td>
              <td><?= h($adj['user_name'] ?? 'System') ?></td>
              <td><?= h(date('d M Y H:i', strtotime($adj['created_at']))) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="flash flash-error">Inventory modules are unavailable. Import the latest schema to enable inventory adjustments and locations.</div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════
    // CRM
    // ═══════════════════════════════════════════════
    elseif ($section === 'crm'):
      $crmEnabled = dbTableExists('crm_contacts');
      $crmSummary = $crmEnabled ? \DB::fetch(
        'SELECT COUNT(*) AS total,
                SUM(type = "lead") AS leads,
                SUM(type = "buyer") AS buyers,
                SUM(type = "client") AS clients,
                SUM(type = "supplier") AS suppliers
         FROM crm_contacts'
      ) : ['total'=>0,'leads'=>0,'buyers'=>0,'clients'=>0,'suppliers'=>0];
      $dueFollowups = dbTableExists('crm_followups') ? \DB::fetch('SELECT COUNT(*) AS n FROM crm_followups WHERE completed=0 AND due_at <= NOW()')['n'] ?? 0 : 0;
      $recentContacts = $crmEnabled ? \DB::fetchAll('SELECT id,name,type,pipeline_stage FROM crm_contacts ORDER BY created_at DESC LIMIT 10') : [];
    ?>
    <div class="page-title">🧾 CRM</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= h((string)$crmSummary['total']) ?></div><div class="stat-lbl">CRM contacts</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$crmSummary['leads']) ?></div><div class="stat-lbl">Leads</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$crmSummary['buyers']) ?></div><div class="stat-lbl">Buyers</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$dueFollowups) ?></div><div class="stat-lbl">Due follow-ups</div></div>
    </div>
    <?php if ($crmEnabled): ?>
    <div class="card" style="margin-bottom:20px;overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#d1fae5">Recent CRM Contacts</span><a href="../admin/crm.php" class="btn btn-blue btn-sm">Open CRM</a></div>
      <table>
        <thead><tr><th>Name</th><th>Type</th><th>Pipeline</th><th>Action</th></tr></thead>
        <tbody>
          <?php if (empty($recentContacts)): ?>
            <tr><td colspan="4" style="color:#6b7280">No CRM contacts found.</td></tr>
          <?php else: foreach ($recentContacts as $contact): ?>
            <tr>
              <td><?= h($contact['name']) ?></td>
              <td><?= h(ucfirst($contact['type'])) ?></td>
              <td><?= h(ucfirst($contact['pipeline_stage'])) ?></td>
              <td><a href="crm.php?id=<?= h((string)$contact['id']) ?>" class="btn btn-sm btn-outline">View</a></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="flash flash-error">CRM is unavailable. Import the latest schema to enable CRM contacts, notes, and follow-ups.</div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════
    // FINANCE
    // ═══════════════════════════════════════════════
    elseif ($section === 'finance'):
      $hasFinance = dbTableExists('finance_transactions');
      $hasInvoices = dbTableExists('finance_invoices');
      $hasExpenses = dbTableExists('finance_expenses');
      $hasPayouts = dbTableExists('seller_payouts');
      $revenue = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status="paid"')['n'] ?? 0;
      $unpaid = \DB::fetch('SELECT COALESCE(SUM(total),0) AS n FROM orders WHERE payment_status="unpaid"')['n'] ?? 0;
      $pendingPayouts = $hasPayouts ? \DB::fetch('SELECT COALESCE(SUM(amount),0) AS n FROM seller_payouts WHERE status IN ("requested","processing")')['n'] ?? 0 : 0;
      $recentTx = $hasFinance ? \DB::fetchAll('SELECT type,reference,amount,category,status,created_at FROM finance_transactions ORDER BY created_at DESC LIMIT 12') : [];
      $recentInv = $hasInvoices ? \DB::fetchAll('SELECT invoice_no,amount_due,status,due_date FROM finance_invoices ORDER BY issued_at DESC LIMIT 10') : [];
    ?>
    <div class="page-title">💰 Finance</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$revenue) ?></div><div class="stat-lbl">Paid revenue</div></div>
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$unpaid) ?></div><div class="stat-lbl">Unpaid orders</div></div>
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$pendingPayouts) ?></div><div class="stat-lbl">Pending payouts</div></div>
      <div class="stat-card"><div class="stat-val"><?= $hasFinance ? 'Enabled' : 'Unavailable' ?></div><div class="stat-lbl">Finance module</div></div>
    </div>
    <?php if ($hasFinance || $hasInvoices || $hasExpenses): ?>
    <div class="card" style="margin-bottom:20px;overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#d1fae5">Recent Finance Transactions</span><a href="../admin/finance.php" class="btn btn-blue btn-sm">Open Finance</a></div>
      <table>
        <thead><tr><th>Reference</th><th>Type</th><th>Amount</th><th>Category</th><th>Status</th></tr></thead>
        <tbody>
          <?php if (empty($recentTx)): ?>
            <tr><td colspan="5" style="color:#6b7280">No finance transactions recorded.</td></tr>
          <?php else: foreach ($recentTx as $txn): ?>
            <tr>
              <td><?= h($txn['reference'] ?? '—') ?></td>
              <td><?= h(ucfirst($txn['type'])) ?></td>
              <td><?= fmt((float)$txn['amount']) ?></td>
              <td><?= h($txn['category'] ?? 'General') ?></td>
              <td><?= h(ucfirst($txn['status'])) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php if ($hasInvoices): ?>
    <div class="card" style="overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#d1fae5">Recent Invoices</span></div>
      <table>
        <thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Due</th></tr></thead>
        <tbody>
          <?php if (empty($recentInv)): ?>
            <tr><td colspan="4" style="color:#6b7280">No invoices available.</td></tr>
          <?php else: foreach ($recentInv as $inv): ?>
            <tr>
              <td><?= h($inv['invoice_no']) ?></td>
              <td><?= fmt((float)$inv['amount_due']) ?></td>
              <td><?= h(ucfirst($inv['status'])) ?></td>
              <td><?= h($inv['due_date'] ?: '-') ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
    <?php else: ?>
    <div class="flash flash-error">Finance modules are unavailable. Import the latest database schema to enable finance tracking.</div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════
    // KPI
    // ═══════════════════════════════════════════════
    elseif ($section === 'kpi'):
      $hasKpi = dbTableExists('kpi_metrics');
      $avgOrderValue = \DB::fetch('SELECT CASE WHEN COUNT(*) = 0 THEN 0 ELSE SUM(total) / COUNT(*) END AS value FROM orders')['value'] ?? 0;
      $lowStockRatio = \DB::fetch('SELECT COUNT(*) AS low, (SELECT COUNT(*) FROM products WHERE status="active") AS total FROM products WHERE status="active" AND stock <= GREATEST(moq, 10)')['low'] ?? 0;
      $totalProducts = \DB::fetch('SELECT COUNT(*) AS n FROM products WHERE status="active"')['n'] ?? 0;
      $lowStockPct = $totalProducts > 0 ? round(($lowStockRatio / $totalProducts) * 100, 1) : 0;
      $onTimeShipments = dbTableExists('ops_shipments') ? \DB::fetch('SELECT SUM(status IN ("delivered","partial_release","released")) AS done, COUNT(*) AS total FROM ops_shipments')['done'] ?? 0 : 0;
      $shipmentTotal = dbTableExists('ops_shipments') ? \DB::fetch('SELECT COUNT(*) AS n FROM ops_shipments')['n'] ?? 0 : 0;
      $shipmentPct = $shipmentTotal > 0 ? round(($onTimeShipments / $shipmentTotal) * 100, 1) : 0;
      $metrics = $hasKpi ? \DB::fetchAll('SELECT metric_key,metric_name,value_decimal,value_text,target_decimal,period,created_at FROM kpi_metrics ORDER BY created_at DESC LIMIT 20') : [];
    ?>
    <div class="page-title">📈 KPI</div>
    <div class="stat-grid">
      <div class="stat-card"><div class="stat-val"><?= fmt((float)$avgOrderValue) ?></div><div class="stat-lbl">Avg order value</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$lowStockPct) ?>%</div><div class="stat-lbl">Low stock rate</div></div>
      <div class="stat-card"><div class="stat-val"><?= h((string)$shipmentPct) ?>%</div><div class="stat-lbl">On-time shipments</div></div>
      <div class="stat-card"><div class="stat-val"><?= $hasKpi ? 'Enabled' : 'Unavailable' ?></div><div class="stat-lbl">KPI module</div></div>
    </div>
    <?php if ($hasKpi): ?>
    <div class="card" style="overflow-x:auto">
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:12px"><span style="font-weight:700;color:#d1fae5">KPI Metrics</span><a href="../admin/kpi.php" class="btn btn-blue btn-sm">Open KPI Pulse</a></div>
      <table>
        <thead><tr><th>Metric</th><th>Value</th><th>Target</th><th>Period</th><th>Recorded</th></tr></thead>
        <tbody>
          <?php if (empty($metrics)): ?>
            <tr><td colspan="5" style="color:#6b7280">No KPI metrics recorded yet.</td></tr>
          <?php else: foreach ($metrics as $metric): ?>
            <tr>
              <td><?= h($metric['metric_name']) ?></td>
              <td><?= h($metric['value_text'] ?: fmt((float)$metric['value_decimal'])) ?></td>
              <td><?= $metric['target_decimal'] !== null ? h(fmt((float)$metric['target_decimal'])) : '-' ?></td>
              <td><?= h($metric['period'] ?: 'current') ?></td>
              <td><?= h(date('d M Y', strtotime($metric['created_at']))) ?></td>
            </tr>
          <?php endforeach; endif; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="flash flash-error">KPI tracking is unavailable. Import the latest schema to enable KPI metrics.</div>
    <?php endif; ?>

    <?php
    // ═══════════════════════════════════════════════
    // AI
    // ═══════════════════════════════════════════════
    elseif ($section === 'ai'):
      $aiEnabled = function_exists('isClaudeConfigured') && isClaudeConfigured();
      $aiHint = $aiEnabled ? 'Claude is configured and ready.' : 'Claude is not configured. Set CLAUDE_API_KEY and ensure cURL is enabled.';
    ?>
    <div class="page-title">🤖 AI Tools</div>
    <div class="card" style="margin-bottom:20px">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap;">
        <div>
          <h2 style="color:#d1fae5">AI Integration Status</h2>
          <p style="color:#86efac;max-width:760px;">Use AI-powered marketplace copy, strategy, and advisory tools from the admin console.</p>
        </div>
        <span class="badge <?= $aiEnabled ? 'badge-green' : 'badge-red' ?>"><?= $aiEnabled ? 'Connected' : 'Not connected' ?></span>
      </div>
      <p style="margin-top:16px;color:#c7f9d1"><?= h($aiHint) ?></p>
      <p style="margin-top:8px;color:#6b7280;font-size:13px">AI endpoint: <?= h(CLAUDE_API_URL) ?></p>
      <a href="../admin/ai.php" class="btn btn-blue btn-sm" style="margin-top:14px;">Open AI Workspace</a>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // SETTINGS
    // ═══════════════════════════════════════════════
    elseif ($section === 'settings'):
      $isCeo = (auth()['role'] ?? '') === 'superadmin';
      $phpVersion = phpversion();
      $dbName = \DB::fetch('SELECT DATABASE() AS db')['db'] ?? 'Unavailable';
      $serverSoftware = $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown';
      $dbSize = 0;
      try { $dbSize = (float)(\DB::fetch("SELECT ROUND(SUM(data_length+index_length)/1048576,1) AS mb FROM information_schema.TABLES WHERE table_schema=DATABASE()")['mb'] ?? 0); } catch (\Throwable) {}
      $excCount = 0; $excFile = dirname(__DIR__).'/storage/logs/exceptions.log';
      if (is_file($excFile)) { $excCount = count(file($excFile)); }
      $S = [];
      if (dbTableExists('app_settings')) { foreach (\DB::fetchAll('SELECT setting_key,setting_value FROM app_settings') as $row) { $S[$row['setting_key']] = $row['setting_value']; } }
      $sv = fn($k,$d='') => h($S[$k] ?? $d);
    ?>
    <div class="page-title">⚙️ Settings</div>
    <div class="stat-grid">
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">🐘</div><div class="stat-val" style="color:#22c55e"><?= h($phpVersion) ?></div><div class="stat-lbl">PHP Version</div></div>
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">🗄️</div><div class="stat-val" style="color:#3b82f6"><?= h($dbSize) ?> MB</div><div class="stat-lbl">Database Size</div></div>
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">🖥️</div><div class="stat-val" style="color:#a855f7;font-size:13px"><?= h(explode(' ',$serverSoftware)[0]) ?></div><div class="stat-lbl">Web Server</div></div>
      <div class="stat-card"><div style="font-size:24px;margin-bottom:6px">⚠️</div><div class="stat-val" style="color:<?= $excCount>0?'#f59e0b':'#22c55e' ?>"><?= h($excCount) ?></div><div class="stat-lbl">Logged Exceptions</div></div>
    </div>
    <?php if (!$isCeo): ?>
      <div class="card" style="padding:22px"><p style="color:#fde68a;font-size:14px">⚠️ Settings are editable by the CEO (superadmin) account only. System health above is read-only.</p></div>
    <?php else: ?>
    <form method="POST" action="/admin/?section=settings">
      <?= csrfField() ?>
      <input type="hidden" name="act" value="save_settings"/>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">🏢 General</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px">
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Site Name</span><input name="site_name" value="<?= $sv('site_name','IQP Farms Limited') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Contact Email</span><input name="contact_email" type="email" value="<?= $sv('contact_email','admin@iqpbox.com') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">WhatsApp Number</span><input name="whatsapp_number" value="<?= $sv('whatsapp_number','2348148559017') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Homepage numbers: show a count only from</span><input name="stats_min_display" type="number" min="1" value="<?= $sv('stats_min_display','10') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Unpaid orders expire after (hours)</span><input name="order_expiry_hours" type="number" min="1" value="<?= $sv('order_expiry_hours','24') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Escrow releases this many days after shipping, if no problem is reported</span><input name="escrow_auto_release_days" type="number" min="1" value="<?= $sv('escrow_auto_release_days','7') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Features in development to show (comma list, normally empty: farmpass, iqpscore, cropchain, weather, insurance, lend, farmstore, farmwork, community)</span><input name="features_enabled" value="<?= $sv('features_enabled','') ?>" class="admin-input" style="width:100%"/></label>
        </div>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">🤖 AI Configuration</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:16px">
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Model</span><input name="ai_model" value="<?= $sv('ai_model','claude-sonnet-4-6') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Max Tokens</span><input name="ai_max_tokens" type="number" value="<?= $sv('ai_max_tokens','900') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Temperature</span><input name="ai_temperature" value="<?= $sv('ai_temperature','0.7') ?>" class="admin-input" style="width:100%"/></label>
        </div>
        <p style="color:#6b7280;font-size:11px;margin-top:10px">API key stays in server environment (<code>ANTHROPIC_API_KEY</code>), never in the database.</p>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">💳 Payment Gateways</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
          <?php foreach ([['gateway_paystack','Paystack','1'],['gateway_flutterwave','Flutterwave','1'],['gateway_wallet','IQPBox Wallet','1']] as [$gk,$gl,$gd]): ?>
          <label style="display:flex;align-items:center;gap:10px;background:#052e16;border:1px solid #166534;border-radius:10px;padding:12px 14px;cursor:pointer">
            <input type="hidden" name="<?= $gk ?>" value="0"/>
            <input type="checkbox" name="<?= $gk ?>" value="1" <?= ($S[$gk] ?? $gd)==='1'?'checked':'' ?> style="width:18px;height:18px;accent-color:#22c55e"/>
            <span style="color:#d1fae5;font-size:14px;font-weight:600"><?= h($gl) ?></span>
          </label>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">📧 Email Delivery (SMTP)</h3>
        <p style="color:#6b7280;font-size:11px;margin-bottom:14px">Recommended: create <code>noreply@iqpbox.com</code> in cPanel → Email Accounts, then enter host <code>mail.iqpbox.com</code>, port 465 (SSL). Blank host = PHP mail() fallback (poor deliverability).</p>
        <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:12px;margin-bottom:12px">
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">SMTP Host</span><input name="smtp_host" value="<?= $sv('smtp_host') ?>" placeholder="mail.iqpbox.com" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Port</span><input name="smtp_port" value="<?= $sv('smtp_port','465') ?>" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Security</span>
            <select name="smtp_secure" class="admin-input" style="width:100%">
              <option value="ssl" <?= $sv('smtp_secure','ssl')==='ssl'?'selected':'' ?>>SSL (465)</option>
              <option value="tls" <?= $sv('smtp_secure')==='tls'?'selected':'' ?>>STARTTLS (587)</option>
            </select></label>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px">
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">SMTP Username</span><input name="smtp_user" value="<?= $sv('smtp_user') ?>" placeholder="noreply@iqpbox.com" class="admin-input" style="width:100%"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">SMTP Password</span><input name="smtp_pass" type="password" value="" placeholder="<?= $sv('smtp_pass')!=='' ? '•••••• (unchanged)' : 'enter password' ?>" class="admin-input" style="width:100%" autocomplete="new-password"/></label>
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">From</span><input name="smtp_from" value="<?= $sv('smtp_from') ?>" placeholder="IQP Farms Limited &lt;noreply@iqpbox.com&gt;" class="admin-input" style="width:100%"/></label>
        </div>
      </div>
      <div class="card" style="padding:22px;margin-bottom:18px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">🔔 Notifications</h3>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;align-items:center">
          <label><span style="color:#86efac;font-size:12px;display:block;margin-bottom:5px">Telegram Chat ID</span><input name="telegram_chat_id" value="<?= $sv('telegram_chat_id') ?>" class="admin-input" style="width:100%"/></label>
          <label style="display:flex;align-items:center;gap:10px;background:#052e16;border:1px solid #166534;border-radius:10px;padding:12px 14px;cursor:pointer;margin-top:18px">
            <input type="hidden" name="email_notifications" value="0"/>
            <input type="checkbox" name="email_notifications" value="1" <?= ($S['email_notifications'] ?? '1')==='1'?'checked':'' ?> style="width:18px;height:18px;accent-color:#22c55e"/>
            <span style="color:#d1fae5;font-size:14px;font-weight:600">Email on order events</span>
          </label>
        </div>
      </div>
      <button type="submit" class="btn btn-green" style="padding:12px 28px;font-size:15px">💾 Save Settings</button>
    </form>
    <div class="card" style="padding:22px;margin-bottom:18px">
      <h3 style="color:#d1fae5;font-weight:700;margin-bottom:12px;font-size:15px">📨 Test & Recent Sends</h3>
      <form method="POST" style="display:flex;gap:8px;align-items:center;margin-bottom:14px;flex-wrap:wrap">
        <?= csrfField() ?>
        <input type="hidden" name="act" value="email_test"/>
        <input type="email" name="test_to" placeholder="you@iqpbox.com" class="admin-input" style="min-width:240px"/>
        <button class="btn btn-green btn-sm" type="submit">📧 Send test email</button>
        <span style="color:#6b7280;font-size:11px">Uses the SMTP settings above (save first).</span>
      </form>
      <?php $elog = dbTableExists('email_log') ? \DB::fetchAll('SELECT to_email, subject, status, error, created_at FROM email_log ORDER BY id DESC LIMIT 12') : []; ?>
      <?php if (!$elog): ?>
        <div style="color:#6b7280;font-size:12px">No emails sent yet — sends will be logged here with their delivery result.</div>
      <?php else: ?>
        <table style="width:100%;font-size:12px">
          <thead><tr><th style="text-align:left;color:#86efac;padding:6px 8px">When</th><th style="text-align:left;color:#86efac;padding:6px 8px">To</th><th style="text-align:left;color:#86efac;padding:6px 8px">Subject</th><th style="text-align:left;color:#86efac;padding:6px 8px">Status</th></tr></thead>
          <tbody>
          <?php foreach ($elog as $el): ?>
            <tr style="border-top:1px solid rgba(22,67,52,.4)">
              <td style="padding:6px 8px;color:#6b7280;white-space:nowrap"><?= date('d M H:i', strtotime($el['created_at'])) ?></td>
              <td style="padding:6px 8px;color:#d1fae5"><?= h($el['to_email']) ?></td>
              <td style="padding:6px 8px;color:#d1fae5;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= h($el['subject']) ?></td>
              <td style="padding:6px 8px"><?php if ($el['status']==='sent'): ?><span class="badge badge-green">sent</span><?php else: ?><span class="badge badge-red" title="<?= h((string)$el['error']) ?>">failed</span><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <div class="card" style="padding:22px;margin-top:18px">
      <h3 style="color:#d1fae5;font-weight:700;margin-bottom:12px;font-size:15px">ℹ️ System Information</h3>
      <p style="color:#c7f9d1;line-height:1.7;font-size:14px">Database: <strong><?= h($dbName) ?></strong> · <?= h($dbSize) ?> MB · <?= h($serverSoftware) ?></p>
      <p style="color:#6b7280;font-size:12px;margin-top:6px">API keys and DB credentials remain in server environment variables, never stored in settings.</p>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // REPORTS
    // ═══════════════════════════════════════════════
    elseif ($section === 'reports' || $section === 'analytics'):
      // Top products by views (30 days)
      $topByViews = \DB::fetchAll('SELECT p.name,p.price,p.unit,COUNT(pv.id) AS views FROM product_views pv JOIN products p ON p.id=pv.product_id WHERE pv.viewed_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) AND p.status="active" GROUP BY p.id ORDER BY views DESC LIMIT 10');
      // Top products by revenue
      $topByRev = \DB::fetchAll('SELECT p.name,SUM(oi.subtotal) AS revenue,SUM(oi.qty) AS sold FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN orders o ON o.id=oi.order_id WHERE o.status NOT IN ("cancelled","refunded") GROUP BY p.id ORDER BY revenue DESC LIMIT 10');
      // Orders by day (last 14 days)
      $ordersByDay = \DB::fetchAll("SELECT DATE(created_at) AS day, COUNT(*) AS cnt, SUM(total) AS rev FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 14 DAY) GROUP BY DATE(created_at) ORDER BY day DESC");
      // Top categories by revenue
      $topCats = \DB::fetchAll('SELECT c.name,c.icon,SUM(oi.subtotal) AS revenue FROM order_items oi JOIN products p ON p.id=oi.product_id JOIN categories c ON c.id=p.category_id JOIN orders o ON o.id=oi.order_id WHERE o.status NOT IN ("cancelled","refunded") GROUP BY c.id ORDER BY revenue DESC LIMIT 8');
      $maxRev = max(array_column($topCats,'revenue')?:[1]);
      $maxViews = max(array_column($topByViews,'views')?:[1]);
    ?>
    <div class="page-title">📑 Reports</div>
    <div class="stat-grid" style="margin-bottom:24px">
      <?php
      $conv = \DB::fetch('SELECT ROUND(COUNT(DISTINCT o.buyer_id)/NULLIF(COUNT(DISTINCT pv.ip)*1.0,0)*100,1) AS rate FROM orders o, product_views pv WHERE o.created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)')['rate']??0;
      $avgOrder = \DB::fetch('SELECT ROUND(AVG(total),0) AS avg FROM orders WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY) AND status NOT IN ("cancelled","refunded")')['avg']??0;
      $newUsers = \DB::fetch('SELECT COUNT(*) AS n FROM users WHERE created_at>=DATE_SUB(NOW(),INTERVAL 30 DAY)')['n']??0;
      foreach([['Views (30d)',number_format(array_sum(array_column($topByViews,'views'))),'👁','#06b6d4'],['Avg Order Value','₦'.number_format($avgOrder,0),'💰','#22c55e'],['New Users (30d)',$newUsers,'👥','#a855f7'],['Conv. Rate',$conv.'%','📈','#f59e0b']] as [$l,$v,$i,$c]):
      ?>
      <div class="stat-card"><div style="font-size:26px;margin-bottom:6px"><?=$i?></div><div class="stat-val" style="color:<?=$c?>"><?=$v?></div><div class="stat-lbl"><?=$l?></div></div>
      <?php endforeach; ?>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:20px;margin-bottom:20px">
      <!-- Top products by views -->
      <div class="card" style="padding:20px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">🔥 Top Products by Views (30d)</h3>
        <div class="bar-wrap">
          <?php foreach($topByViews as $p): $pct=round($p['views']/$maxViews*100); ?>
          <div class="bar-row">
            <div class="bar-label" title="<?=h($p['name'])?>"><?=h(mb_substr($p['name'],0,14))?></div>
            <div class="bar-track"><div class="bar-fill" style="width:<?=$pct?>%"><span class="bar-val"><?=$p['views']?></span></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>

      <!-- Top categories by revenue -->
      <div class="card" style="padding:20px">
        <h3 style="color:#d1fae5;font-weight:700;margin-bottom:16px;font-size:15px">💰 Revenue by Category</h3>
        <div class="bar-wrap">
          <?php foreach($topCats as $c): $pct=round($c['revenue']/$maxRev*100); ?>
          <div class="bar-row">
            <div class="bar-label"><?=h($c['icon'])?> <?=h(mb_substr($c['name'],0,10))?></div>
            <div class="bar-track"><div class="bar-fill" style="width:<?=$pct?>%;background:linear-gradient(90deg,#f59e0b,#fbbf24)"><span class="bar-val">₦<?=number_format($c['revenue'],0)?></span></div></div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Orders by day table -->
    <div class="card" style="overflow:hidden">
      <div style="padding:14px 18px;border-bottom:1px solid #166534"><span style="font-weight:700;color:#d1fae5">📅 Orders Last 14 Days</span></div>
      <table>
        <thead><tr><th>Date</th><th>Orders</th><th>Revenue</th></tr></thead>
        <tbody>
        <?php foreach($ordersByDay as $d): ?>
        <tr>
          <td style="color:#86efac"><?=date('D, d M Y',strtotime($d['day']))?></td>
          <td style="font-weight:700;color:#22c55e"><?=$d['cnt']?></td>
          <td style="font-weight:700">₦<?=number_format($d['rev'],0)?></td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($ordersByDay)): ?><tr><td colspan="3" style="color:#6b7280;text-align:center;padding:20px">No orders in the last 14 days</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Top by revenue -->
    <div class="card" style="overflow:hidden;margin-top:20px">
      <div style="padding:14px 18px;border-bottom:1px solid #166534"><span style="font-weight:700;color:#d1fae5">🏆 Top Products by Revenue (All Time)</span></div>
      <table>
        <thead><tr><th>Product</th><th>Units Sold</th><th>Revenue</th></tr></thead>
        <tbody>
        <?php foreach($topByRev as $p): ?>
        <tr>
          <td style="font-weight:600;color:#d1fae5"><?=h($p['name'])?></td>
          <td style="color:#86efac"><?=number_format($p['sold'])?></td>
          <td style="font-weight:700;color:#22c55e">₦<?=number_format($p['revenue'],0)?></td>
        </tr>
        <?php endforeach; ?>
        <?php if(empty($topByRev)): ?><tr><td colspan="3" style="color:#6b7280;text-align:center;padding:20px">No sales data yet</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>

    <?php
    // ═══════════════════════════════════════════════
    // ACTIVITY LOG
    // ═══════════════════════════════════════════════
    elseif ($section === 'logs'):
      $auditFilter = sanitize($_GET['audit_action'] ?? '');
      $audits = function_exists('dbTableExists') && dbTableExists('audit_trail')
        ? (class_exists(\IqpBox\Services\AuditTrailService::class)
            ? \IqpBox\Services\AuditTrailService::get()->listRecent(300, null, $auditFilter !== '' ? $auditFilter : null)
            : \DB::fetchAll('SELECT at.*, u.name AS actor_name FROM audit_trail at LEFT JOIN users u ON u.id=at.user_id ORDER BY at.created_at DESC LIMIT 300'))
        : [];
      $logs = \DB::fetchAll('SELECT al.*,u.name AS uname FROM activity_log al LEFT JOIN users u ON u.id=al.user_id ORDER BY al.created_at DESC LIMIT 100');
    ?>
    <div class="page-title">📋 Audit Trail</div>
    <p style="color:#6b7280;font-size:13px;margin-bottom:16px">Immutable record of changes — user, timestamp, IP, action, before &amp; after state.</p>
    <?php if (!empty($audits)): ?>
    <div class="card" style="overflow-x:auto;margin-bottom:24px">
      <div style="padding:14px 18px;border-bottom:1px solid #166534;font-weight:700;color:#d1fae5">Audit Records (<?= count($audits) ?>)</div>
      <table>
        <thead><tr><th>Time</th><th>User</th><th>IP</th><th>Action</th><th>Entity</th><th>Before</th><th>After</th></tr></thead>
        <tbody>
        <?php foreach($audits as $a):
          $before = $a['before_json'] ? json_decode((string)$a['before_json'], true) : null;
          $after = $a['after_json'] ? json_decode((string)$a['after_json'], true) : null;
          $beforeStr = $before ? json_encode($before, JSON_UNESCAPED_UNICODE) : '—';
          $afterStr = $after ? json_encode($after, JSON_UNESCAPED_UNICODE) : '—';
        ?>
        <tr>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y H:i',strtotime($a['created_at']))?></td>
          <td><?=h($a['user_name'] ?? $a['actor_name'] ?? 'System')?></td>
          <td style="color:#374151;font-size:11px"><?=h($a['ip']??'')?></td>
          <td><span class="badge badge-green"><?=h($a['action'])?></span></td>
          <td style="font-size:11px;color:#86efac"><?=h($a['entity_type'])?><?= $a['entity_id'] ? ' #'.h($a['entity_id']) : '' ?></td>
          <td style="color:#6b7280;font-size:10px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=h($beforeStr)?>"><?=h(mb_substr($beforeStr,0,80))?></td>
          <td style="color:#86efac;font-size:10px;max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap" title="<?=h($afterStr)?>"><?=h(mb_substr($afterStr,0,80))?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
    <div class="card" style="padding:24px;margin-bottom:24px;color:#6b7280;text-align:center">
      No audit records yet. Run <code>php scripts/migrate.php</code> to create the <code>audit_trail</code> table, then perform admin actions.
    </div>
    <?php endif; ?>
    <div class="page-title" style="font-size:18px;margin-top:8px">🗒️ Legacy Activity Log</div>
    <div class="card" style="overflow-x:auto">
      <table>
        <thead><tr><th>Time</th><th>User</th><th>Action</th><th>Detail</th><th>IP</th></tr></thead>
        <tbody>
        <?php foreach($logs as $l): ?>
        <tr>
          <td style="color:#6b7280;font-size:11px;white-space:nowrap"><?=date('d M Y H:i',strtotime($l['created_at']))?></td>
          <td><?=h($l['uname']??'Guest')?></td>
          <td><span class="badge badge-green"><?=h($l['action'])?></span></td>
          <td style="color:#6b7280;max-width:260px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?=h($l['detail']??'—')?></td>
          <td style="color:#374151;font-size:11px"><?=h($l['ip']??'')?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>

  </div><!-- /main -->
</div><!-- /admin-wrap -->

<?php include __DIR__ . '/partials/floating_icons.php'; ?>

<script src="../assets/js/slider.js"></script>

<script>
function iqpUploadPhoto(inp, id) {
  var f = inp.files && inp.files[0];
  if (!f) return;
  if (f.size > 5 * 1024 * 1024) { alert('Max 5MB — choose a smaller image.'); inp.value = ''; return; }
  var img = document.getElementById('pimg' + id), em = document.getElementById('pemoji' + id), lbl = document.getElementById('plbl' + id);
  var r = new FileReader();
  r.onload = function (e) { img.src = e.target.result; img.style.display = 'block'; if (em) em.style.display = 'none'; };
  r.readAsDataURL(f);
  lbl.firstChild.textContent = '⏳ Uploading… ';
  var fd = new FormData();
  fd.append('csrf_token', (document.querySelector('meta[name=csrf]')||{}).content || (document.querySelector('input[name=csrf_token]')||{}).value || '');
  fd.append('product_id', id);
  fd.append('image_file', f);
  fetch('/admin/product_image.php', { method: 'POST', body: fd, credentials: 'same-origin' })
    .then(function (res) { return res.json(); })
    .then(function (j) {
      if (j && j.success) {
        img.src = j.url + '?v=' + Date.now();
        lbl.firstChild.textContent = '✅ Photo ';
        setTimeout(function () { lbl.firstChild.textContent = '📷 Photo '; }, 2500);
      } else {
        alert((j && j.message) || 'Upload failed.');
        lbl.firstChild.textContent = '📷 Photo ';
      }
    })
    .catch(function () { alert('Network error during upload — try again.'); lbl.firstChild.textContent = '📷 Photo '; });
  inp.value = '';
}
</script>
</body>
</html>
}