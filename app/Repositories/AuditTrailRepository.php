<?php

namespace IqpBox\Repositories;

final class AuditTrailRepository
{
    public function insert(
        ?int $userId,
        ?string $userName,
        string $ip,
        string $action,
        string $entityType,
        ?string $entityId,
        ?string $beforeJson,
        ?string $afterJson,
    ): void {
        \DB::run(
            'INSERT INTO audit_trail (user_id, user_name, ip, action, entity_type, entity_id, before_json, after_json, created_at)
             VALUES (?,?,?,?,?,?,?,?,NOW())',
            [$userId, $userName, $ip, $action, $entityType, $entityId, $beforeJson, $afterJson]
        );
    }

    /** @return list<array<string,mixed>> */
    public function listRecent(int $limit = 300, ?string $entityType = null, ?string $action = null): array
    {
        $where = ['1=1'];
        $params = [];
        if ($entityType !== null && $entityType !== '') {
            $where[] = 'entity_type = ?';
            $params[] = $entityType;
        }
        if ($action !== null && $action !== '') {
            $where[] = 'action = ?';
            $params[] = $action;
        }
        $params[] = $limit;

        return \DB::fetchAll(
            'SELECT at.*, u.name AS actor_name
             FROM audit_trail at
             LEFT JOIN users u ON u.id = at.user_id
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY at.created_at DESC
             LIMIT ?',
            $params
        );
    }
}
