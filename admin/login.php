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
            if (!$user || !password_verify($pass, $user['password'])) {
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
  <link rel="icon" href="/assets/images/favicon.svg" type="image/svg+xml"/><link rel="icon" href="/assets/images/favicon-32.png" sizes="32x32"/>
  <style>
    *,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
    body{min-height:100vh;display:flex;align-items:center;justify-content:center;
         background:#07110b;color:#e2f7e1;font-family:'Segoe UI',system-ui,sans-serif;padding:20px}
    .shell{width:100%;max-width:420px;background:#0f1f0f;border:1px solid #164f25;
           border-radius:22px;box-shadow:0 24px 64px rgba(0,0,0,.6);overflow:hidden}
    .top{background:linear-gradient(135deg,#052e16,#0a1a0a);padding:30px 32px 24px;
         text-align:center;border-bottom:1px solid #166534}
    .top img{height:60px;object-fit:contain;margin:0 auto 14px;display:block;border-radius:10px}
    .top h1{font-size:22px;font-weight:900;color:#22c55e;margin-bottom:3px}
    .top p{font-size:11px;color:#6b7280;text-transform:uppercase;letter-spacing:1.5px}
    .dot-badge{display:inline-flex;align-items:center;gap:7px;background:rgba(34,197,94,.08);
               border:1px solid #166534;border-radius:999px;padding:5px 14px;
               font-size:11px;color:#22c55e;font-weight:700;margin-top:12px}
    .dot{width:7px;height:7px;border-radius:50%;background:#22c55e;
         animation:pulse 2s ease-in-out infinite}
    @keyframes pulse{0%,100%{opacity:1}50%{opacity:.3}}
    .body{padding:28px 32px 32px}
    .flash{padding:12px 14px;border-radius:10px;font-size:13px;font-weight:600;margin-bottom:14px}
    .flash-success{background:#052e16;border:1px solid #22c55e;color:#86efac}
    .flash-error{background:#2f0707;border:1px solid #ef4444;color:#fecaca}
    .err{background:#2f0707;border:1px solid #ef4444;color:#fecaca;
         padding:12px 14px;border-radius:10px;font-size:13px;font-weight:600;margin-bottom:14px}
    label{display:block;font-size:11px;font-weight:700;color:#86efac;
          margin-bottom:5px;text-transform:uppercase;letter-spacing:.6px}
    .field{margin-bottom:16px}
    input[type=email],input[type=password],input[type=text]{
      width:100%;padding:12px 14px;background:#052e16;border:1.5px solid #166534;
      border-radius:12px;color:#f8fafc;font-size:14px;outline:none;
      transition:border-color .2s;font-family:inherit}
    input:focus{border-color:#22c55e}
    input::placeholder{color:#4b5563}
    .pw-wrap{position:relative}
    .pw-wrap input{padding-right:44px}
    .pw-eye{position:absolute;right:12px;top:50%;transform:translateY(-50%);
            background:none;border:none;color:#6b7280;cursor:pointer;font-size:14px}
    .btn{width:100%;padding:13px;border:none;border-radius:12px;
         background:linear-gradient(135deg,#16a34a,#15803d);color:#fff;
         font-weight:700;font-size:15px;cursor:pointer;transition:all .2s;font-family:inherit}
    .btn:hover{background:linear-gradient(135deg,#22c55e,#16a34a);transform:translateY(-1px);
              box-shadow:0 8px 20px rgba(34,197,94,.3)}
    .btn:disabled{opacity:.6;cursor:not-allowed;transform:none}
    .foot{margin-top:18px;font-size:12px;color:#4b5563;text-align:center;line-height:1.9}
    .foot a{color:#22c55e;text-decoration:none}
    .sec{display:flex;align-items:center;justify-content:center;gap:6px;
         margin-top:14px;font-size:11px;color:#374151}
  </style>
</head>
<body>
<div class="shell">
  <div class="top">
    <img src="/assets/images/logo.svg" alt="IQP Farms"
         onerror="this.style.display='none'"/>
    <h1>IQP Farms Admin</h1>
    <p>Innovative Quality Production · Back Office</p>
    <div class="dot-badge">
      <span class="dot"></span> IQPBox OS v3.0 · AI Online
    </div>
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
