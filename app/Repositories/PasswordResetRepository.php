<?php

namespace IqpBox\Repositories;

final class PasswordResetRepository
{
    public function deleteForUser(int $userId): void
    {
        \DB::run('DELETE FROM password_resets WHERE user_id=?', [$userId]);
    }

    public function create(int $userId, string $token, string $expiresAt): void
    {
        \DB::insert(
            'INSERT INTO password_resets (user_id,token,expires_at) VALUES (?,?,?)',
            [$userId, $token, $expiresAt]
        );
    }

    public function findValid(string $token): ?array
    {
        return \DB::fetch(
            'SELECT pr.user_id,u.email,u.name FROM password_resets pr
             JOIN users u ON u.id=pr.user_id
             WHERE token=? AND expires_at>=NOW()',
            [$token]
        );
    }
}
