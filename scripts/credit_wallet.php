<?php
// Credit (or debit with a negative amount) a user's wallet. Use after you have CONFIRMED a bank transfer / top-up.
//   php scripts/credit_wallet.php --email=buyer@example.com --amount=50000 [--note="Bank transfer ref 123"]
// Atomic; creates the wallet row if missing; refuses to take a balance below zero; writes an audit line to activity_log.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/database.php';
$o = getopt('', ['email:', 'amount:', 'note::']);
$email = strtolower(trim($o['email'] ?? '')); $amt = (float)($o['amount'] ?? 0);
if ($email === '' || $amt == 0.0 || !is_finite($amt)) { fwrite(STDERR, "Usage: --email=... --amount=<NGN, negative to debit> [--note=...]\n"); exit(1); }
$u = DB::fetch('SELECT id,name FROM users WHERE email=?', [$email]);
if (!$u) { fwrite(STDERR, "No such user\n"); exit(1); }
$db = DB::conn(); $db->beginTransaction();
try {
    DB::run('INSERT INTO user_wallets(user_id,balance,currency,status) VALUES(?,0,"NGN","active") ON DUPLICATE KEY UPDATE user_id=user_id', [$u['id']]);
    $n = DB::run('UPDATE user_wallets SET balance=balance+?, updated_at=NOW() WHERE user_id=? AND status="active" AND balance+? >= 0', [$amt, $u['id'], $amt]);
    if ($n !== 1) throw new RuntimeException('Wallet inactive or balance would go negative');
    try { DB::run('INSERT INTO activity_log(user_id,action,detail,ip) VALUES(?,?,?,"cli")', [$u['id'], 'wallet_credit', sprintf('%+.2f NGN %s', $amt, $o['note'] ?? '')]); } catch (Throwable) {}
    $db->commit();
    $bal = DB::fetch('SELECT balance FROM user_wallets WHERE user_id=?', [$u['id']])['balance'];
    printf("OK %s (#%d): %+.2f -> balance NGN %s\n", $u['name'], $u['id'], $amt, number_format((float)$bal, 2));
} catch (Throwable $e) { $db->rollBack(); fwrite(STDERR, "Failed: " . $e->getMessage() . "\n"); exit(1); }
