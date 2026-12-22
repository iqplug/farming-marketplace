<?php

namespace IqpBox\Services;

/** Naira wallet: credits (top-ups, refunds) and debits (ad payments). Every movement is recorded once per (reference, kind). */
final class WalletService
{
    public static function balance(int $userId): float
    {
        if (!dbTableExists('user_wallets')) return 0.0;
        return (float)(\DB::fetch('SELECT balance FROM user_wallets WHERE user_id=? AND status="active"', [$userId])['balance'] ?? 0);
    }

    /** Idempotent credit: a second call with the same reference+kind does nothing and returns false. */
    public static function credit(int $userId, float $amount, string $kind, string $reference, string $note = ''): bool
    {
        if ($amount <= 0) return false;
        // v15.13: the ledger row and the balance change together or not at all
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            try {
                \DB::run('INSERT INTO wallet_transactions (user_id,amount,kind,reference,note) VALUES (?,?,?,?,?)', [$userId, round($amount, 2), $kind, $reference, mb_substr($note, 0, 255) ?: null]);
            } catch (\PDOException $e) {
                if ((int)($e->errorInfo[1] ?? 0) === 1062) { if ($own) $pdo->rollBack(); return false; }
                throw $e;
            }
            \DB::run('INSERT INTO user_wallets (user_id,balance,currency,status) VALUES (?,?,"NGN","active") ON DUPLICATE KEY UPDATE balance=balance+VALUES(balance), updated_at=NOW()', [$userId, round($amount, 2)]);
            if ($own) $pdo->commit();
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
        return true;
    }

    /** Atomic debit: only if the wallet holds enough. Records the movement; returns false when funds are short or already debited. */
    public static function debit(int $userId, float $amount, string $kind, string $reference, string $note = ''): bool
    {
        if ($amount <= 0) return false;
        $pdo = \DB::conn(); $own = !$pdo->inTransaction(); if ($own) $pdo->beginTransaction();
        try {
            if (\DB::fetch('SELECT id FROM wallet_transactions WHERE reference=? AND kind=?', [$reference, $kind])) { if ($own) $pdo->rollBack(); return false; }
            $ok = \DB::run('UPDATE user_wallets SET balance=balance-?, updated_at=NOW() WHERE user_id=? AND status="active" AND balance>=?', [round($amount, 2), $userId, round($amount, 2)]) === 1;
            if (!$ok) { if ($own) $pdo->rollBack(); return false; }
            \DB::run('INSERT INTO wallet_transactions (user_id,amount,kind,reference,note) VALUES (?,?,?,?,?)', [$userId, -round($amount, 2), $kind, $reference, mb_substr($note, 0, 255) ?: null]);
            if ($own) $pdo->commit();
            return true;
        } catch (\Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); throw $e; }
    }

    public static function history(int $userId, int $limit = 20): array
    {
        return \DB::fetchAll('SELECT amount,kind,reference,note,created_at FROM wallet_transactions WHERE user_id=? ORDER BY id DESC LIMIT ' . max(1, min(100, $limit)), [$userId]);
    }
}
