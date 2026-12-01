<?php

namespace IqpBox\Services;

/**
 * Centralized application logging with file rotation and optional DB persistence.
 */
final class LoggerService
{
    private const MAX_BYTES = 5242880; // 5 MB
    private const MAX_ROTATED = 10;

    private static ?self $instance = null;

    private string $logDir;

    private function __construct()
    {
        $this->logDir = dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($this->logDir)) {
            @mkdir($this->logDir, 0755, true);
        }
    }

    public static function get(): self
    {
        return self::$instance ??= new self();
    }

    public function error(string $message, array $context = []): void
    {
        $this->write('error', 'error', $message, $context);
    }

    public function failedLogin(string $email, string $reason, array $context = []): void
    {
        $this->write('security', 'warning', 'Failed login: ' . $reason, array_merge($context, [
            'email' => $email,
            'ip' => $this->clientIp(),
        ]));
        if (function_exists('logActivity')) {
            try {
                \DB::run(
                    'INSERT INTO activity_log (user_id, action, detail, ip) VALUES (NULL, ?, ?, ?)',
                    ['failed_login', $email . ': ' . $reason, $this->clientIp()]
                );
            } catch (\Throwable) {
            }
        }
    }

    public function adminAction(string $action, array $context = []): void
    {
        $uid = $context['user_id'] ?? (function_exists('auth') ? (auth()['id'] ?? null) : null);
        $this->write('admin', 'info', $action, array_merge($context, ['user_id' => $uid]));
    }

    public function sellerAction(string $action, array $context = []): void
    {
        $uid = $context['user_id'] ?? (function_exists('auth') ? (auth()['id'] ?? null) : null);
        $this->write('seller', 'info', $action, array_merge($context, ['user_id' => $uid]));
    }

    public function purchase(string $orderRef, array $context = []): void
    {
        $this->write('commerce', 'info', 'Purchase: ' . $orderRef, $context);
    }

    public function apiRequest(
        string $method,
        string $uri,
        int $status,
        int $durationMs,
        string $action = '',
        ?int $userId = null,
    ): void {
        $this->write('api', $status >= 400 ? 'warning' : 'info', $method . ' ' . $uri, [
            'status' => $status,
            'duration_ms' => $durationMs,
            'action' => $action,
            'user_id' => $userId,
            'request_id' => class_exists(\IqpBox\Http\ApiContext::class) ? \IqpBox\Http\ApiContext::requestId() : null,
        ]);
    }

    public function cron(string $job, array $context = []): void
    {
        $this->write('cron', 'info', 'Cron: ' . $job, $context);
    }

    public function job(string $job, array $context = []): void
    {
        $this->write('jobs', 'info', 'Job: ' . $job, $context);
    }

    public function info(string $channel, string $message, array $context = []): void
    {
        $this->write($channel, 'info', $message, $context);
    }

    private function write(string $channel, string $level, string $message, array $context = []): void
    {
        $record = [
            'time' => date('c'),
            'level' => $level,
            'channel' => $channel,
            'message' => $message,
            'context' => $context,
            'ip' => $this->clientIp(),
        ];

        $this->writeFile($channel, $record);
        $this->writeDb($channel, $level, $message, $context);
    }

    /** @param array<string,mixed> $record */
    private function writeFile(string $channel, array $record): void
    {
        $path = $this->logDir . '/' . preg_replace('/[^a-z0-9_-]/', '', strtolower($channel)) . '.log';
        $this->rotateIfNeeded($path);
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
        @file_put_contents($path, $line, FILE_APPEND | LOCK_EX);

        if ($record['level'] === 'error') {
            $errorPath = $this->logDir . '/error.log';
            $this->rotateIfNeeded($errorPath);
            @file_put_contents($errorPath, $line, FILE_APPEND | LOCK_EX);
        }
    }

    /** @param array<string,mixed> $context */
    private function writeDb(string $channel, string $level, string $message, array $context): void
    {
        if (!function_exists('dbTableExists') || !dbTableExists('api_logs')) {
            return;
        }
        try {
            \DB::run(
                'INSERT INTO api_logs (channel, level, message, context_json, user_id, ip, request_id, created_at)
                 VALUES (?,?,?,?,?,?,?,NOW())',
                [
                    $channel,
                    $level,
                    mb_substr($message, 0, 500),
                    json_encode($context, JSON_UNESCAPED_UNICODE),
                    $context['user_id'] ?? (function_exists('auth') ? (auth()['id'] ?? null) : null),
                    $this->clientIp(),
                    $context['request_id'] ?? null,
                ]
            );
        } catch (\Throwable) {
        }
    }

    private function rotateIfNeeded(string $path): void
    {
        if (!is_file($path) || filesize($path) < self::MAX_BYTES) {
            return;
        }
        for ($i = self::MAX_ROTATED - 1; $i >= 1; $i--) {
            $from = $path . '.' . $i;
            $to = $path . '.' . ($i + 1);
            if (is_file($from)) {
                @rename($from, $to);
            }
        }
        @rename($path, $path . '.1');
        if (is_file($path . '.' . (self::MAX_ROTATED + 1))) {
            @unlink($path . '.' . (self::MAX_ROTATED + 1));
        }
    }

    private function clientIp(): string
    {
        return PHP_SAPI === 'cli' ? 'cli' : \IqpBox\Security\ClientIp::get();
    }
}
