<?php
// ============================================================
// IQP FARMS — Admin Login (Self-contained, posts to itself)
// Fixes the 403 issue: no redirect to /actions/process.php
// ============================================================
require_once dirname(__DIR__) . '/config/helpers.php';

if (isLoggedIn() && isAdmin()) {
    redirect('/admin/');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals(csrfToken(), $token)) {
        $error = 'Security token mismatch. Please refresh and try again.';
    } else {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass  = $_POST['password'] ?? '';
        if (empty($email) || empty($pass)) {
            $error = 'Please enter your email and password.';
        } elseif (\IqpBox\Security\LoginThrottle::isLocked($email)) {
            $error = 'Too many attempts. Try again in ' . \IqpBox\Security\LoginThrottle::minutesLeft() . ' minutes.';
        } else {
            $user = \DB::fetch('SELECT * FROM users WHERE email=? AND LOWER(status)="active"', [$email]);
            // same bcrypt work for unknown emails, so timing does not reveal which accounts exist
            $passOk = password_verify($pass, $user ? (string)$user['password'] : '$2y$12$0lO.2qyn/XUu9W8EhDJ8LeZQvAEu.11wbaJvgyMQ.ohgHAyeHCfmC');
            if (!$user || !$passOk) {
                \IqpBox\Security\LoginThrottle::recordFailure($email);
                $error = 'Email or password is wrong, or this account is not an admin.';
                \IqpBox\Services\LoggerService::get()->failedLogin($email, 'admin_login_bad_password');
            } elseif (!\IqpBox\Security\Permission::canFor($user, 'admin.access')) {
                \IqpBox\Security\LoginThrottle::recordFailure($email);
                $error = 'Email or password is wrong, or this account is not an admin.';
                \IqpBox\Services\LoggerService::get()->failedLogin($email, 'admin_login_not_admin');
            } else {
                \IqpBox\Security\LoginThrottle::clearFailures($email);
                session_regenerate_id(true);
                unset($_SESSION['2fa_ok']);
                $_SESSION['user'] = [
                    'id'     => $user['id'],
                    'name'   => $user['name'],
                    'email'  => $user['email'],
                    'role'   => $user['role'],
                    'avatar' => $user['avatar'] ?? '👤',
                ];
                if (password_needs_rehash($user['password'], PASSWORD_BCRYPT, ['cost'=>12])) {
                    \DB::run('UPDATE users SET password=? WHERE id=?',
                        [password_hash($pass, PASSWORD_BCRYPT, ['cost'=>12]), $user['id']]);
                }
                logActivity('admin_login', "Admin: {$user['name']} ({$user['email']})");
                flash('success', 'Welcome back, ' . $user['name'] . '! 👋');
                redirect('/admin/');
            }
        }
    }
}
$flashes = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8"/>
  <meta name="viewport" content="width=device-width,initial-scale=1.0"/>
  <meta name="robots" content="noindex,nofollow"/>
  <title>Admin Login — IQP Farms Limited</title>
  <link rel="icon" href="/assets/images/favicon-32.png" sizes="32x32"/>
  <link rel="stylesheet" href="/assets/css/admin.css?v=<?= @filemtime(dirname(__DIR__) . '/assets/css/admin.css') ?>">
<style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    body{min-height:100vh;display:flex;align-items:center;justify-content:center;
         background:#F3F5F1;color:#0D4D2C;font-family:'Segoe UI',system-ui,sans-serif;padding:20px}
    .shell{width:100%;max-width:420px;background:#FFFFFF;border:1px solid #12633A;
           border-radius:22px;box-shadow:0 24px 64px rgba(0,0,0,.6);overflow:hidden}
    .top{background:linear-gradient(135deg,#F3F5F1,#F3F5F1);padding:30px 32px 24px;
         text-align:center;border-bottom:1px solid #E2E6DF}
    .top img{height:60px;object-fit:contain;margin:0 auto 14px;display:block;border-radius:10px}
    .top h1{font-size:22px;font-weight:900;color:#12633A;margin-bottom:3px}
    .top p{font-size:11px;color:#5E655C;text-transform:uppercase;letter-spacing:1.5px}
    .dot-badge{display:inline-flex;align-items:center;gap:7px;background:rgba(18,99,58,.08);
               border:1px solid #E2E6DF;border-radius:999px;padding:5px 14px;
               font-size:11px;color:#12633A;font-weight:700;margin-top:12px}
    .dot{width:7px;height:7px;border-radius:50%;background:#12633A;
         animation:pulse 2s ease-in-out infinite}
    @keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
    .body{padding:28px 32px 32px}
    .flash{padding:12px 14px;border-radius:10px;font-size:13px;font-weight:600;margin-bottom:14px}
    .flash-success{background:#F3F5F1;border:1px solid #12633A;color:#0D4D2C}
    .flash-error{background:#E2E6DF;border:1px solid #C8341C;color:#0D4D2C}
    .err{background:#E2E6DF;border:1px solid #C8341C;color:#0D4D2C;
         padding:12px 14px;border-radius:10px;font-size:13px;font-weight:600;margin-bottom:14px}
    label{display:block;font-size:11px;font-weight:700;color:#0D4D2C;
          margin-bottom:5px;text-transform:uppercase;letter-spacing:.6px}
    .field{margin-bottom:16px}
    input[type=email],input[type=password],input[type=text]{
      width:100%;padding:12px 14px;background:#F3F5F1;border:1.5px solid #E2E6DF;
      border-radius:12px;color:#1B1D1A;font-size:14px;outline:none;
      transition:border-color .2s;font-family:inherit}
    input:focus{border-color:#12633A}
    input::placeholder{color:#5E655C}
    .pw-wrap{position:relative}
    .pw-wrap input{padding-right:44px}
    .pw-eye{position:absolute;right:12px;top:50%;transform:translateY(-50%);
            background:none;border:none;color:#5E655C;cursor:pointer;font-size:14px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;
         background:linear-gradient(135deg,#12633A,#0D4D2C);color:#fff;
         font-weight:700;font-size:15px;cursor:pointer;transition:all .2s;font-family:inherit}
    .btn:hover{background:linear-gradient(135deg,#12633A,#12633A);transform:translateY(-1px);
              box-shadow:0 8px 20px rgba(18,99,58,.3)}
    .btn:disabled{opacity:.6;cursor:not-allowed;transform:none}
    .foot{margin-top:18px;font-size:12px;color:#5E655C;text-align:center;line-height:1.9}
    .foot a{color:#12633A;text-decoration:none}
    .sec{display:flex;align-items:center;justify-content:center;gap:6px;
         margin-top:14px;font-size:11px;color:#5E655C}
  </style>
</head>
<body>
<?php $adminTopMinimal = true; include __DIR__ . '/partials/top.php'; ?>
<div class="shell">
  <div class="top">
    <img src="/assets/images/logo-160.webp" srcset="/assets/images/logo-160.webp 2x" alt="IQP Farms"
         onerror="this.style.display='none'"/>
    <h1>IQP Farms Admin</h1>
    <p>Innovative Quality Production · Back Office</p>
  </div>
  <div class="body">
    <?php foreach($flashes as $f): ?>
      <div class="flash flash-<?=h($f['type'])?>"><?=h($f['msg'])?></div>
    <?php endforeach; ?>
    <?php if($error): ?><div class="err">⚠️ <?=h($error)?></div><?php endif; ?>

    <form method="POST" action="/admin/login.php" id="lf">
      <?=csrfField()?>
      <div class="field">
        <label for="email">Email Address</label>
        <input id="email" type="email" name="email"
               placeholder="admin@iqpbox.com"
               value="<?=h($_POST['email']??'')?>"
               required autocomplete="email" autofocus/>
      </div>
      <div class="field">
        <label for="pw">Password</label>
        <div class="pw-wrap">
          <input id="pw" type="password" name="password"
                 placeholder="••••••••"
                 required autocomplete="current-password"/>
          <button type="button" class="pw-eye"
            onclick="var i=document.getElementById('pw');i.type=i.type==='password'?'text':'password';this.textContent=i.type==='password'?'👁':'🙈'">👁</button>
        </div>
      </div>
      <button type="submit" class="btn" id="sb">🔐 Sign In to Admin Panel</button>
    </form>
    <div class="sec">🔒 Session-protected · CSRF verified · Rate-limited</div>
  </div>
</div>
<script>
document.getElementById('lf').addEventListener('submit',function(){
  var b=document.getElementById('sb');
  b.disabled=true;b.textContent='Signing in…';
});
</script>
</body>
</html>
