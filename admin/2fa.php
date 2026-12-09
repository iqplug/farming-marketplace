<?php
// IQP FARMS — Admin two-step sign-in: set up an authenticator app, then enter a code at every admin sign-in.
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Security\TwoFactor;
use IqpBox\Security\Totp;
use IqpBox\Security\LoginThrottle;
use IqpBox\Security\RateLimiter;

$u = auth();
$real = $u['role_actual'] ?? ($u['role'] ?? '');
if (!$u || !in_array($real, ['admin', 'superadmin'], true)) { redirect('/admin/login.php'); }
if (empty($u['2fa_pending'])) { redirect('/admin/'); }
$uid = (int)$u['id']; $email = (string)$u['email'];
$error = ''; $notice = ''; $backup = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals(csrfToken(), (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'Session expired. Reload the page and try again.';
    } elseif (LoginThrottle::isLocked($email)) {
        $error = 'Too many attempts. Try again in ' . LoginThrottle::minutesLeft() . ' minutes.';
    } elseif (($_POST['action'] ?? '') === 'email') {
        if (!TwoFactor::isEnrolled($uid)) {
            $error = 'Set up the authenticator app first.';
        } elseif (!RateLimiter::hit('2fa_email', (string)$uid, 3, 900)) {
            $error = 'Three codes were sent in the last 15 minutes. Use the newest one or wait.';
        } else {
            $code = TwoFactor::issueEmailCode($uid);
            $ok = sendEmail($email, 'Your IQP admin sign-in code', "Your sign-in code is $code. It works once, for 10 minutes. If you did not try to sign in, change your password.");
            $notice = $ok ? 'We emailed a code to ' . $email . '. It works for 10 minutes.' : 'The email could not be sent. Use your app or a backup code.';
        }
    } else {
        $code = (string)($_POST['code'] ?? '');
        try {
            if (!TwoFactor::isEnrolled($uid)) {
                $backup = TwoFactor::confirmEnrol($uid, $code);
            } elseif (!TwoFactor::verify($uid, $code)) {
                throw new \InvalidArgumentException('That code did not work. Try the newest code from your app.');
            }
            LoginThrottle::clearFailures($email);
            session_regenerate_id(true);
            TwoFactor::markPassed($uid);
            authRefresh();
            audit('admin.2fa_' . ($backup ? 'enrolled' : 'passed'), 'user', $uid);
            if (!$backup) { redirect('/admin/'); }
        } catch (\InvalidArgumentException $e) {
            LoginThrottle::recordFailure($email);
            $error = $e->getMessage();
        }
    }
}
$enrolled = TwoFactor::isEnrolled($uid);
$secret = (!$enrolled && !$backup) ? (TwoFactor::pendingSecret($uid) ?? TwoFactor::beginEnrol($uid)) : null;
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Two-step sign-in — IQP Admin</title>
<link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:#FFFFFF;color:#1B1D1A;font-family:system-ui,sans-serif;padding:16px}
.box{max-width:440px;width:100%;background:#E2E6DF;border:1px solid #12633A;border-radius:14px;padding:24px}
h1{font-size:20px;margin:0 0 8px}p{color:#5E655C;font-size:15px;line-height:1.5}
label{display:block;font-size:14px;margin:14px 0 6px}input{width:100%;box-sizing:border-box;font-size:20px;letter-spacing:4px;padding:12px;border-radius:10px;border:1px solid #12633A;background:#F3F5F1;color:#1B1D1A}
button{margin-top:14px;width:100%;padding:13px;font-size:16px;font-weight:600;border:0;border-radius:10px;background:#12633A;color:#fff;cursor:pointer}
button.link{background:none;color:#0D4D2C;font-weight:500;margin-top:8px}
.err{background:#E2E6DF;color:#0D4D2C;padding:10px;border-radius:8px}.ok{background:#E2E6DF;color:#0D4D2C;padding:10px;border-radius:8px}
code{font-size:15px;word-break:break-all;color:#7A5A00}#qr{background:#fff;display:inline-block;padding:8px;border-radius:8px;margin:8px 0}
ol{padding-left:18px;color:#5E655C}.codes{columns:2;font-family:monospace;font-size:16px;background:#F3F5F1;padding:12px;border-radius:8px}
a{color:#0D4D2C}
</style></head><body>
<?php $adminTopMinimal = true; include __DIR__ . '/partials/top.php'; ?><main class="box" data-email="<?= h($email) ?>">
<?php if ($backup): ?>
  <h1>Two-step sign-in is on</h1>
  <p>Save these backup codes somewhere safe (not on the same phone). Each works once if you lose your phone. They will not be shown again.</p>
  <div class="codes"><?php foreach ($backup as $c): ?><div><?= h($c) ?></div><?php endforeach; ?></div>
  <p><a href="/admin/">Continue to the dashboard</a></p>
<?php elseif (!$enrolled): ?>
  <h1>Set up two-step sign-in</h1>
  <p>Admin accounts need a code from an authenticator app (Google Authenticator, Microsoft Authenticator, Authy or similar).</p>
  <ol><li>Open the app and add an account.</li><li>Scan this code, or type the key below.</li><li>Enter the 6-digit code the app shows.</li></ol>
  <div id="qr" aria-label="QR code for your authenticator app"></div>
  <p>Key: <code id="secret"><?= h($secret) ?></code></p>
  <script src="/world/vendor/qrcode.min.js"></script>
  <script>(function(){try{var q=qrcode(0,'M');q.addData(<?= json_encode(Totp::uri($secret, $email), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) ?>);q.make();document.getElementById('qr').innerHTML=q.createSvgTag(4,0);}catch(e){}})();</script>
<?php else: ?>
  <h1>Enter your sign-in code</h1>
  <p>Open your authenticator app and enter the 6-digit code for IQP Farms. You can also use a backup code.</p>
<?php endif; ?>
<?php if ($error): ?><p class="err" role="alert"><?= h($error) ?></p><?php endif; ?>
<?php if ($notice): ?><p class="ok" role="status"><?= h($notice) ?></p><?php endif; ?>
<?php if (!$backup): ?>
  <form method="post" autocomplete="off"><?= csrfField() ?>
    <label for="code"><?= $enrolled ? 'Code' : 'Code from the app' ?></label>
    <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" required autofocus>
    <button type="submit"><?= $enrolled ? 'Sign in' : 'Turn on two-step sign-in' ?></button>
  </form>
  <?php if ($enrolled): ?><form method="post"><?= csrfField() ?><input type="hidden" name="action" value="email"><button class="link" type="submit">Email me a code instead</button></form><?php endif; ?>
  <p><a href="/admin/login.php">Use a different account</a></p>
<?php endif; ?>
</main></body></html>
