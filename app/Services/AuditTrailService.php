<?php

namespace IqpBox\Services;

use IqpBox\Repositories\AuditTrailRepository;

/**
 * Immutable audit trail: user, timestamp, IP, action, before, after.
 */
final class AuditTrailService
{
    private const MAX_JSON_BYTES = 16384;

    private static ?self $instance = null;

    public function __construct(
        private AuditTrailRepository $repo = new AuditTrailRepository(),
    ) {
    }

    public static function get(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * @param mixed $before Prior state (array|scalar|null)
     * @param mixed $after  New state (array|scalar|null)
     */
    public function record(
        string $action,
        string $entityType,
        int|string|null $entityId,
        mixed $before = null,
        mixed $after = null,
        ?int $userId = null,
    ): void {
        $user = null;
        if ($userId === null && function_exists('auth') && function_exists('isLoggedIn') && isLoggedIn()) {
            $user = auth();
            $userId = (int)($user['id'] ?? 0) ?: null;
        }

        $userName = is_array($user) ? ($user['name'] ?? null) : null;
        if ($userName === null && $userId && function_exists('DB')) {
            try {
                $row = \DB::fetch('SELECT name FROM users WHERE id=?', [$userId]);
                $userName = $row['name'] ?? null;
            } catch (\Throwable) {
            }
        }

        $ip = PHP_SAPI === 'cli' ? 'cli' : \IqpBox\Security\ClientIp::get();
        $entityIdStr = $entityId !== null ? (string)$entityId : null;
        $beforeJson = $this->encode($before);
        $afterJson = $this->encode($after);

        if (function_exists('dbTableExists') && dbTableExists('audit_trail')) {
            try {
                $this->repo->insert(
                    $userId,
                    $userName,
                    $ip,
                    $action,
                    $entityType,
                    $entityIdStr,
                    $beforeJson,
                    $afterJson,
                );
            } catch (\Throwable $e) {
                LoggerService::get()->error('AuditTrail insert failed: ' . $e->getMessage(), [
                    'action' => $action,
                    'entity_type' => $entityType,
                ]);
            }
        }

        LoggerService::get()->info('audit', $action, [
            'entity_type' => $entityType,
            'entity_id' => $entityIdStr,
            'user_id' => $userId,
            'ip' => $ip,
            'before' => $beforeJson ? json_decode($beforeJson, true) : null,
            'after' => $afterJson ? json_decode($afterJson, true) : null,
        ]);
    }

    /** @return list<array<string,mixed>> */
    public function listRecent(int $limit = 300, ?string $entityType = null, ?string $action = null): array
    {
        if (!function_exists('dbTableExists') || !dbTableExists('audit_trail')) {
            return [];
        }
        return $this->repo->listRecent($limit, $entityType, $action);
    }

    private function encode(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }
        if (!is_array($value)) {
            $value = ['value' => $value];
        }
        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            return null;
        }
        if (strlen($json) > self::MAX_JSON_BYTES) {
            return json_encode(['_truncated' => true, 'preview' => mb_substr($json, 0, 4000)], JSON_UNESCAPED_UNICODE);
        }
        return $json;
    }
}
