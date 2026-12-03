<?php

namespace IqpBox\Repositories;

final class UserRepository
{
    public function findById(int $id): ?array
    {
        return \DB::fetch('SELECT * FROM users WHERE id=? LIMIT 1', [$id]);
    }

    public function findByEmail(string $email): ?array
    {
        return \DB::fetch('SELECT * FROM users WHERE email=?', [$email]);
    }

    public function emailExists(string $email): bool
    {
        return (bool)\DB::fetch('SELECT id FROM users WHERE email=?', [$email]);
    }

    public function create(string $name, string $email, string $hash, string $role, string $avatar): string
    {
        return \DB::insert(
            'INSERT INTO users (name,email,password,role,avatar,verified,status) VALUES (?,?,?,?,?,0,"active")',
            [$name, $email, $hash, $role, $avatar]
        );
    }

    public function updatePassword(int $userId, string $hash): void
    {
        \DB::run('UPDATE users SET password=? WHERE id=?', [$hash, $userId]);
    }
}
