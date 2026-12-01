<?php
// Run pending database migrations — CLI or admin only.
require __DIR__ . '/../config/helpers.php';

$isCli = php_sapi_name() === 'cli';
if (!$isCli && !isAdmin()) {
    http_response_code(403);
    exit('Forbidden');
}

use IqpBox\Database\MigrationRunner;

try {
    $runner = new MigrationRunner();
    $applied = $runner->runPending();
    if (empty($applied)) {
        echo "No pending migrations.\n";
    } else {
        echo 'Applied migrations:' . PHP_EOL;
        foreach ($applied as $name) {
            echo "  - {$name}\n";
        }
    }
} catch (Throwable $e) {
    http_response_code(500);
    echo 'Migration failed: ' . $e->getMessage() . PHP_EOL;
    exit(1);
}
