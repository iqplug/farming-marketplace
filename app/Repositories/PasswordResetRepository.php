<?php

namespace IqpBox\Repositories;

/**
 * Password reset links. Security audit (December 2026):
 * - Only the SHA-256 of the token is stored, so someone who reads the database (a leaked backup, an SQL bug)
 *   cannot use the rows to take over accounts. The emailed link carries the token itself.
 * - The expiry is set and checked by the database clock alone. PHP and MySQL can run in different time zones
 *   on shared hosting, which made links expire early or late when PHP wrote the time.
 */
final class PasswordResetRepository
{
    public static function digest(string $token): string
    {
        return hash('sha256', $token);
    }

    public function deleteForUser(int $userId): void
    {
        \DB::run('DELETE FROM password_resets WHERE user_id=?', [$userId]);
    }

    public function create(int $userId, string $token, int $ttlSeconds): void
    {
        \DB::insert(
            'INSERT INTO password_resets (user_id,token,expires_at) VALUES (?,?, NOW() + INTERVAL ? SECOND)',
            [$userId, self::digest($token), $ttlSeconds]
        );
    }

    public function findValid(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) {
            return null;   // links are 48 hex characters; anything else (including a stored digest) is not one
        }
        return \DB::fetch(
            'SELECT pr.user_id,u.email,u.name FROM password_resets pr
             JOIN users u ON u.id=pr.user_id
             WHERE pr.token=? AND pr.expires_at>=NOW()',
            [self::digest($token)]
        );
    }
}
