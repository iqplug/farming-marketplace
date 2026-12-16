<?php
// Credit (or debit with a negative amount) a user's wallet. Use after you have CONFIRMED a bank transfer / top-up.
//   cd ~/public_html && php scripts/credit_wallet.php --email=buyer@example.com --amount=50000 [--note="Bank transfer ref 123"]
// Atomic; creates the wallet if missing; refuses to take a balance below zero or to touch a frozen wallet.
// v14.5: goes through WalletService, so the movement shows in the user's wallet history (Dashboard → Wallet)
// as well as in activity_log.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once dirname(__DIR__) . '/config/helpers.php';
use IqpBox\Services\WalletService;
$o = getopt('', ['email:', 'amount:', 'note::']);
$email = strtolower(trim($o['email'] ?? '')); $amt = round((float)($o['amount'] ?? 0), 2);
if ($email === '' || $amt == 0.0 || !is_finite($amt)) { fwrite(STDERR, "Usage: --email=... --amount=<NGN, negative to debit> [--note=...]\n"); exit(1); }
$u = DB::fetch('SELECT id,name FROM users WHERE email=?', [$email]);
if (!$u) { fwrite(STDERR, "No such user\n"); exit(1); }
$uid = (int)$u['id'];
$note = trim((string)($o['note'] ?? '')) ?: ($amt > 0 ? 'Top-up added by staff' : 'Debit by staff');
$ref = 'CLI-' . date('YmdHis') . '-' . bin2hex(random_bytes(3));
$db = DB::conn(); $db->beginTransaction();
try {
    DB::run('INSERT INTO user_wallets(user_id,balance,currency,status) VALUES(?,0,"NGN","active") ON DUPLICATE KEY UPDATE user_id=user_id', [$uid]);
    $w = DB::fetch('SELECT status FROM user_wallets WHERE user_id=? FOR UPDATE', [$uid]);
    if (($w['status'] ?? '') !== 'active') throw new RuntimeException('Wallet inactive or balance would go negative');
    $ok = $amt > 0 ? WalletService::credit($uid, $amt, 'staff_credit', $ref, $note) : WalletService::debit($uid, -$amt, 'staff_debit', $ref, $note);
    if (!$ok) throw new RuntimeException('Wallet inactive or balance would go negative');
    try { DB::run('INSERT INTO activity_log(user_id,action,detail,ip) VALUES(?,?,?,"cli")', [$uid, 'wallet_credit', sprintf('%+.2f NGN %s (%s)', $amt, $note, $ref)]); } catch (Throwable) {}
    $db->commit();
    $bal = WalletService::balance($uid);
    printf("OK %s (#%d): %+.2f -> balance NGN %s\n", $u['name'], $uid, $amt, number_format($bal, 2));
} catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); fwrite(STDERR, "Failed: " . $e->getMessage() . "\n"); exit(1); }
