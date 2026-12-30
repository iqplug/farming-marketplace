<?php

namespace IqpBox\Database;

final class MigrationRunner
{
    private string $migrationsDir;

    public function __construct(?string $migrationsDir = null)
    {
        $this->migrationsDir = $migrationsDir ?: dirname(__DIR__, 2) . '/database/migrations';
    }

    /** @return list<string> Applied migration basenames */
    public function runPending(): array
    {
        $this->ensureMigrationsTable();
        $applied = [];

        foreach ($this->pendingFiles() as $file) {
            $name = basename($file);
            $sql = file_get_contents($file);
            if ($sql === false) {
                continue;
            }
            foreach ($this->splitStatements($sql) as $statement) {
                try {
                    \DB::conn()->exec($statement);
                } catch (\Throwable $e) {
                    // Skip duplicate index/column errors (idempotent re-runs)
                    $msg = $e->getMessage();
                    if (!$this->isIgnorableError($msg)) {
                        error_log("Migration {$name} failed: {$msg}");
                        throw $e;
                    }
                }
            }
            \DB::run(
                'INSERT INTO schema_migrations (migration, applied_at) VALUES (?, NOW())',
                [$name]
            );
            $applied[] = $name;
        }

        return $applied;
    }

    /** @return list<string> */
    public function pendingFiles(): array
    {
        if (!is_dir($this->migrationsDir)) {
            return [];
        }
        $done = $this->appliedNames();
        $files = glob($this->migrationsDir . '/*.sql') ?: [];
        sort($files);
        return array_values(array_filter($files, static fn (string $f): bool => !in_array(basename($f), $done, true)));
    }

    /** @return list<string> */
    private function appliedNames(): array
    {
        try {
            $rows = \DB::fetchAll('SELECT migration FROM schema_migrations ORDER BY id ASC');
            return array_column($rows, 'migration');
        } catch (\Throwable) {
            return [];
        }
    }

    private function ensureMigrationsTable(): void
    {
        \DB::conn()->exec(
            'CREATE TABLE IF NOT EXISTS schema_migrations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                migration VARCHAR(191) NOT NULL UNIQUE,
                applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
    }

    /** @return list<string> */
    private function splitStatements(string $sql): array
    {
        $parts = preg_split('/;\s*\n/', $sql) ?: [];
        $out = [];
        foreach ($parts as $part) {
            // v15.20: drop the comment lines at the top of a part, not the whole part (a file's comment header used to
            // make the runner skip the first statement after it; 051 and 052 lost their first command that way)
            $lines = preg_split('/\R/', trim($part)) ?: [];
            while ($lines && (trim($lines[0]) === '' || str_starts_with(ltrim($lines[0]), '--'))) {
                array_shift($lines);
            }
            $part = trim(implode("\n", $lines));
            if ($part === '') {
                continue;
            }
            $out[] = $part;
        }
        return $out;
    }

    private function isIgnorableError(string $message): bool
    {
        $patterns = [
            'Duplicate key name',
            'Duplicate column name',
            'already exists',
            '1060', // Duplicate column
            '1061', // Duplicate key
            '1062', // Duplicate entry for unique
        ];
        foreach ($patterns as $p) {
            if (str_contains($message, $p)) {
                return true;
            }
        }
        return false;
    }
}
