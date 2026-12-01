<?php

namespace IqpBox\Models;

/**
 * Lightweight session user shape returned to the SPA.
 */
final class UserSession
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly string $email,
        public readonly string $role,
        public readonly string $avatar,
    ) {
    }

    public static function fromRow(array $row): self
    {
        return new self(
            (int)$row['id'],
            (string)$row['name'],
            (string)$row['email'],
            (string)$row['role'],
            (string)($row['avatar'] ?? '👤'),
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'avatar' => $this->avatar,
        ];
    }
}
