<?php
// Create an admin user, or reset an existing user's password / role.
//   php scripts/create_admin.php --email=you@example.com --name="Your Name" [--password=...] [--role=admin]
// If --password is omitted it is read from the IQP_ADMIN_PASSWORD env var, or prompted for.
// Existing email => password (and role, if --role given) are updated. Replaces the missing web installer.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/helpers.php';

$o = getopt('', ['email:', 'name::', 'password::', 'role::']);
$email = strtolower(trim($o['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) { fwrite(STDERR, "Usage: --email=... [--name=...] [--password=...] [--role=superadmin|admin|farmer|wholesaler|seller|buyer]\n"); exit(1); }
$role = $o['role'] ?? null;
if ($role !== null && !in_array($role, ['superadmin','admin','farmer','wholesaler','seller','buyer'], true)) { fwrite(STDERR, "Invalid role\n"); exit(1); }

$pass = $o['password'] ?? (getenv('IQP_ADMIN_PASSWORD') ?: '');
if ($pass === '') {
    fwrite(STDOUT, 'Password (min 12 chars): ');
    if (DIRECTORY_SEPARATOR === '/') system('stty -echo');
    $pass = trim((string)fgets(STDIN));
    if (DIRECTORY_SEPARATOR === '/') system('stty echo');
    fwrite(STDOUT, "\n");
}
if (strlen($pass) < 12) { fwrite(STDERR, "Password must be at least 12 characters.\n"); exit(1); }
$hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 12]);

$existing = DB::fetch('SELECT id, role FROM users WHERE email=?', [$email]);
if ($existing) {
    DB::run('UPDATE users SET password=?, role=?, status="active" WHERE id=?', [$hash, $role ?? $existing['role'], $existing['id']]);
    echo "Updated user #{$existing['id']} <$email> (role: " . ($role ?? $existing['role']) . ")\n";
} else {
    $name = trim($o['name'] ?? 'Administrator');
    $role = $role ?? 'admin';
    $id = DB::insert('INSERT INTO users(name,email,password,role,avatar,verified,status) VALUES(?,?,?,?,?,1,"active")',
        [$name, $email, $hash, $role, $role === 'admin' ? '⚙️' : '🛒']);
    echo "Created user #$id <$email> (role: $role)\n";
}
