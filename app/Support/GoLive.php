<?php

namespace IqpBox\Support;

/**
 * Admin → Go-live checklist (v12). Each check looks at the server as it is now and says what to fix.
 * Secrets are never shown: only whether a setting is present and, for payment keys, whether it is a live or test key.
 * Status: ok, warn (works but should be fixed), fail (fix before taking real money).
 */
final class GoLive
{
    /** @return list<array{key:string,group:string,label:string,status:string,detail:string,fix:string}> */
    public static function checks(): array
    {
        $out = [];
        $add = function (string $key, string $group, string $label, string $status, string $detail, string $fix = '') use (&$out) {
            $out[] = compact('key', 'group', 'label', 'status', 'detail', 'fix');
        };
        $env = fn(string $k) => (string)(getenv($k) ?: '');
        $root = dirname(__DIR__, 2);

        // ── Security ──
        $add('app_env', 'Security', 'Production mode', $env('APP_ENV') === 'production' ? 'ok' : 'fail',
            'APP_ENV is "' . ($env('APP_ENV') ?: 'not set') . '".', 'Set APP_ENV=production in the .env file outside public_html.');
        $add('app_key', 'Security', 'Two-step sign-in key', strlen($env('APP_KEY')) >= 32 ? 'ok' : 'fail',
            strlen($env('APP_KEY')) >= 32 ? 'APP_KEY is set.' : 'APP_KEY is missing or too short, so two-step sign-in is off.',
            'Add APP_KEY (64 random characters) to .env; see docs/GO_LIVE_IQPBOX.md.');
        $dbFile = (string)@file_get_contents($root . '/config/database.php');
        $hard = preg_match("/getenv\\('DB_PASS'\\)\\s*\\?:\\s*'[^']+'/", $dbFile) === 1;
        $add('db_password_file', 'Security', 'No database password in code files', $hard ? 'fail' : 'ok',
            $hard ? 'config/database.php has a password written in it.' : 'The database password comes only from .env.',
            'Change the database password in cPanel, put DB_PASS in .env, and empty the fallback in config/database.php.');
        $de = strtolower((string)ini_get('display_errors'));
        $add('display_errors', 'Security', 'Error details hidden from visitors', in_array($de, ['', '0', 'off', 'false', 'stderr'], true) ? 'ok' : 'fail',
            'display_errors is "' . ($de === '' ? 'off' : $de) . '".', 'Turn display_errors off in .user.ini or cPanel → Select PHP Version → Options.');
        $site = $env('SITE_URL') ?: (defined('SITE_URL') ? SITE_URL : '');
        $add('https', 'Security', 'Site address uses HTTPS', str_starts_with($site, 'https://') ? 'ok' : 'fail',
            'SITE_URL is "' . ($site ?: 'not set') . '".', 'Set SITE_URL=https://iqpbox.com in .env.');
        try {
            $no2fa = \DB::fetchAll("SELECT u.email FROM users u LEFT JOIN user_2fa t ON t.user_id = u.id AND t.confirmed_at IS NOT NULL
                                    WHERE u.role IN ('admin','superadmin') AND u.status = 'active' AND t.user_id IS NULL");
            $add('admin_2fa', 'Security', 'Every staff account has two-step sign-in', $no2fa ? 'warn' : 'ok',
                $no2fa ? count($no2fa) . ' staff account(s) have not set it up yet.' : 'All staff accounts have it.',
                'Each staff member signs in once; the site then asks them to scan the code with an authenticator app.');
        } catch (\Throwable $e) { /* user_2fa missing: the schema check below reports it */ }

        // ── Database ──
        $need = ['024 phone codes' => ['users', 'sms_2fa'], '025 listing edits and reviews' => ['products', 'pending_changes']];
        $need += self::laterSchema();
        $missing = [];
        foreach ($need as $label => [$t, $c]) {
            if (!self::hasColumn($t, $c)) $missing[] = $label;
        }
        $add('schema', 'Database', 'Database is up to date', $missing ? 'fail' : 'ok',
            $missing ? 'Missing: ' . implode(', ', $missing) . '.' : 'All migrations are applied.',
            'In cPanel → Terminal: cd ~/public_html && php scripts/install_db.php');

        // ── Payments ──
        $ps = $env('PAYSTACK_SECRET_KEY');
        $add('paystack', 'Payments', 'Paystack key', $ps === '' ? 'warn' : (str_starts_with($ps, 'sk_live_') ? 'ok' : 'warn'),
            $ps === '' ? 'Not set: Paystack is off.' : (str_starts_with($ps, 'sk_live_') ? 'Live key set.' : 'A test key is set: no real money is taken.'),
            'Paste the live secret key (sk_live_…) from Paystack → Settings → API Keys into PAYSTACK_SECRET_KEY in .env.');
        $fl = $env('FLW_SECRET_KEY');
        $flLive = $fl !== '' && !str_contains(strtoupper($fl), 'TEST');
        $add('flutterwave', 'Payments', 'Flutterwave key', $fl === '' ? 'warn' : ($flLive ? 'ok' : 'warn'),
            $fl === '' ? 'Not set: Flutterwave is off.' : ($flLive ? 'Live key set.' : 'A test key is set: no real money is taken.'),
            'Paste the live secret key from Flutterwave → Settings → API Keys into FLW_SECRET_KEY in .env.');
        if ($fl !== '') {
            $add('flutterwave_hash', 'Payments', 'Flutterwave webhook secret', $env('FLW_SECRET_HASH') !== '' ? 'ok' : 'fail',
                $env('FLW_SECRET_HASH') !== '' ? 'Set.' : 'Missing: Flutterwave payment confirmations will be refused.',
                'Type a secret in Flutterwave → Settings → Webhooks and the same text in FLW_SECRET_HASH.');
        }
        $autoPay = $env('PAYOUTS_AUTO') === '1';
        $add('payouts', 'Payments', 'Seller payouts', $autoPay && $ps === '' ? 'fail' : ($autoPay ? 'ok' : 'warn'),
            $autoPay ? ($ps === '' ? 'PAYOUTS_AUTO=1 but no Paystack key, so nothing can be sent.' : 'Automatic: cron/payouts.php sends them through Paystack Transfers.')
                     : 'Manual: staff pay each request and mark it Paid in Admin → Payouts.',
            'For automatic payouts ask Paystack to enable Transfers, then set PAYOUTS_AUTO=1 and add the cron job: 15 * * * * php ' . $root . '/cron/payouts.php');
        $flKey = $env('FORGELAYER_API_KEY'); $flSecret = $env('FORGELAYER_WEBHOOK_SECRET');
        $flOn = $flKey !== '' && $flSecret !== '';
        $flLate = $flOn ? (int)self::one("SELECT COUNT(*) FROM crypto_payments WHERE status='late_review'") : 0;
        $add('crypto', 'Payments', 'Crypto (USDT / USDC)', $flOn ? (str_starts_with($flKey, 'flk_test_') || $flLate ? 'warn' : 'ok') : ($flKey !== '' ? 'fail' : 'warn'),
            $flOn ? (str_starts_with($flKey, 'flk_test_') ? 'On with a TEST key: no real money moves.' : 'On.') . ($flLate ? " {$flLate} payment(s) wait for staff in Admin → Crypto." : '')
                  : ($flKey !== '' ? 'API key set but FORGELAYER_WEBHOOK_SECRET is missing, so no payment can be confirmed.' : 'Off (optional).'),
            'Get legal advice first (CBN rules on crypto from Nigerian customers). Then in ForgeLayer add the webhook ' . rtrim($site ?: 'https://iqpbox.com', '/')
                . '/api/webhooks/forgelayer.php for deposit_confirmed, and set FORGELAYER_API_KEY and FORGELAYER_WEBHOOK_SECRET in .env.');
        $pOn = \IqpBox\Services\PartnerService::enabled();
        $add('partners', 'Payments', 'Partner services (pay later, cash advance, storage, inspection, NIN checks)', 'ok',
            ($pOn ? 'On: ' . implode(', ', array_map(fn($k, $n) => \IqpBox\Services\PartnerService::KINDS[$k] . ' with ' . $n, array_keys($pOn), $pOn)) . '.' : 'All off (optional).')
                . (\IqpBox\Services\IdentityService::enabled() ? ' NIN checks on (Dojah).' : ''),
            'Sign an agreement with each partner first (data sharing, who carries the risk), then set PARTNER_<KIND>_NAME and PARTNER_<KIND>_EMAIL in .env.');
        $fake = strtolower($env('PAYMENTS_FAKE_GATEWAY'));
        $add('fake_gateway', 'Payments', 'Test payment gateway is off', in_array($fake, ['1', 'true', 'on', 'yes'], true) ? 'fail' : 'ok',
            in_array($fake, ['1', 'true', 'on', 'yes'], true) ? 'PAYMENTS_FAKE_GATEWAY is on.' : 'Off.', 'Remove PAYMENTS_FAKE_GATEWAY from .env.');
        $base = rtrim($site ?: 'https://iqpbox.com', '/');
        $last = self::one("SELECT MAX(received_at) t FROM payment_events WHERE signature_ok = 1");
        $add('webhooks', 'Payments', 'Payment confirmations (webhooks)', $last ? 'ok' : 'warn',
            $last ? 'Last signed confirmation received ' . $last . '.' : 'None received yet. Set these in each provider\'s dashboard: '
                . $base . '/api/webhooks/paystack.php and ' . $base . '/api/webhooks/flutterwave.php',
            'Make one small real payment after setting the addresses, then refresh this page.');

        // ── Messages ──
        $sms = \IqpBox\Services\PhoneCodeService::smsReady();
        $lastSms = self::one("SELECT CONCAT(status, ' ', created_at, IF(error IS NULL, '', CONCAT(' (', error, ')'))) x FROM sms_log ORDER BY id DESC LIMIT 1");
        $add('sms', 'Messages', 'Text messages', $sms ? (str_starts_with((string)$lastSms, 'failed') ? 'warn' : 'ok') : 'warn',
            ($sms ? 'Set up.' : 'Not set up: phone codes and order texts are off.') . ($lastSms ? ' Last text: ' . $lastSms . '.' : ''),
            'Add SMS_PROVIDER and its keys to .env (and SMS_PROVIDER_234=termii etc. per country), then Admin → Settings → SMS → Send test SMS.');
        $smtp = self::one("SELECT setting_value FROM app_settings WHERE setting_key='smtp_host'") ?: $env('SMTP_HOST');
        $lastMail = self::one("SELECT CONCAT(status, ' ', created_at) x FROM email_log ORDER BY id DESC LIMIT 1");
        $wa = \IqpBox\Services\WhatsAppService::enabled();
        $add('whatsapp', 'Messages', 'WhatsApp order updates', $wa ? 'ok' : 'warn', $wa ? 'On for users who switch it on in Dashboard → Account.' : 'Off (optional).',
            'Create a WhatsApp Business app at developers.facebook.com, get a template named order_update approved (two variables: order ref, update text), then set WHATSAPP_TOKEN and WHATSAPP_PHONE_ID in .env.');
        $ussd = \IqpBox\Services\UssdService::enabled();
        $add('ussd', 'Messages', 'USSD menu (feature phones)', 'ok', $ussd ? 'On: prices and order status by USSD.' : 'Off (optional).',
            'Get a USSD code from Africa\'s Talking, set USSD_ENABLED=1 and a long random USSD_CALLBACK_TOKEN in .env, and register ' . rtrim($site ?: 'https://iqpbox.com', '/') . '/api/ussd.php?t=<that token> as the callback.');
        $apk = trim($env('ANDROID_PACKAGE')) !== '' && trim($env('ANDROID_CERT_SHA256')) !== '';
        $add('android', 'Messages', 'Android app link', 'ok', $apk ? 'assetlinks.json names ' . $env('ANDROID_PACKAGE') . '.' : 'No Android app yet (the site is installable from the browser).',
            'See docs/PHONE_APP.md to build the Play Store app, then set ANDROID_PACKAGE and ANDROID_CERT_SHA256.');
        $add('email', 'Messages', 'Email delivery', $smtp ? (str_starts_with((string)$lastMail, 'failed') ? 'warn' : 'ok') : 'warn',
            ($smtp ? 'Sent through your mail server.' : 'Sent with PHP mail(), which often lands in spam.') . ($lastMail ? ' Last email: ' . $lastMail . '.' : ''),
            'Fill in Admin → Settings → Email Delivery (SMTP), then Send test email.');
        $add('ai', 'Messages', 'AI assistant', function_exists('isClaudeConfigured') && isClaudeConfigured() ? 'ok' : 'warn',
            function_exists('isClaudeConfigured') && isClaudeConfigured() ? 'Connected.' : 'Not connected.', 'Add ANTHROPIC_API_KEY to .env.');

        // ── Running ──
        foreach (['daily' => [26, '0 3 * * *'], 'reconcile_payments' => [1, '*/10 * * * *'], 'world_cleanup' => [1, '*/5 * * * *'], 'health' => [1, '*/5 * * * *']] as $job => [$hours, $when]) {
            $t = self::one("SELECT setting_value FROM app_settings WHERE setting_key=?", ['cron_last_' . $job]);
            $fresh = $t && strtotime((string)$t) > time() - $hours * 3600;
            $add('cron_' . $job, 'Running', 'Scheduled job: ' . $job, $fresh ? 'ok' : ($t ? 'warn' : 'fail'),
                $t ? 'Last ran ' . $t . '.' : 'Has never run.',
                'cPanel → Cron Jobs: ' . $when . ' php ' . $root . '/cron/' . $job . '.php');
        }
        $bdir = dirname($root) . '/iqp-backups';
        $latest = 0;
        foreach (glob($bdir . '/*', GLOB_ONLYDIR) ?: [] as $d) $latest = max($latest, (int)@filemtime($d));
        $add('backups', 'Running', 'Nightly backup', $latest > time() - 26 * 3600 ? 'ok' : ($latest ? 'warn' : 'fail'),
            $latest ? 'Latest backup ' . date('Y-m-d H:i', $latest) . '.' : 'No backup found in ' . $bdir . '.',
            'cPanel → Cron Jobs: 30 2 * * * bash ' . $root . '/scripts/backup.sh  (and test a restore: scripts/restore_test.sh)');
        $up = rtrim(defined('UPLOAD_DIR') ? UPLOAD_DIR : $root . '/uploads', '/');
        $add('uploads', 'Running', 'Photo uploads folder is writable', is_writable($up) ? 'ok' : 'fail',
            is_writable($up) ? 'Writable.' : $up . ' is not writable.', 'In File Manager set the uploads folder permission to 755.');

        // ── Catalogue ──
        $live = (int)self::one("SELECT COUNT(*) FROM products WHERE status='active'");
        $zero = (int)self::one("SELECT COUNT(*) FROM products WHERE status='pending' AND price <= 0");
        $add('catalogue', 'Catalogue', 'Products in the shop', $live >= 20 && $zero === 0 ? 'ok' : 'warn',
            $live . ' live; ' . $zero . ' waiting with no price.', 'Admin → Products → Pending: enter a price and press Approve.');
        return $out;
    }

    /** Sentinels for migrations added in later phases (filled in as they ship). */
    private static function laterSchema(): array
    {
        return [];
    }

    public static function summary(array $checks): array
    {
        $n = ['ok' => 0, 'warn' => 0, 'fail' => 0];
        foreach ($checks as $c) $n[$c['status']] = ($n[$c['status']] ?? 0) + 1;
        return $n;
    }

    private static function hasColumn(string $table, string $col): bool
    {
        try {
            return (bool)\DB::fetch('SELECT 1 x FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME=? AND COLUMN_NAME=?', [$table, $col]);
        } catch (\Throwable $e) { return false; }
    }

    private static function one(string $sql, array $args = []): ?string
    {
        try {
            $r = \DB::fetch($sql, $args);
            if (!$r) return null;
            $v = array_values($r)[0];
            return $v === null ? null : (string)$v;
        } catch (\Throwable $e) { return null; }
    }
}
