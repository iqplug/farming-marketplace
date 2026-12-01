<?php

namespace IqpBox\Repositories;

final class ApiKeyRepository
{
    public function findActiveByKey(string $plainKey): ?array
    {
        if ($plainKey === '') {
            return null;
        }
        $hash = hash('sha256', $plainKey);
        $row = \DB::fetch(
            'SELECT * FROM api_keys WHERE key_hash = ? AND active = 1 LIMIT 1',
            [$hash]
        );
        if ($row) {
            \DB::run('UPDATE api_keys SET last_used_at = NOW() WHERE id = ?', [(int)$row['id']]);
        }
        return $row ?: null;
    }
}
