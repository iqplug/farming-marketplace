<?php
// Install/upgrade the database: schema.sql, then every migration in order. Safe to re-run.
//   php scripts/install_db.php [--seed]      (--seed also loads the product catalog: scripts/seed_catalog.php)
// Tolerates "already exists" errors (1050 table, 1060 column, 1061 key, 1091 can't drop). Reports everything else.
if (php_sapi_name() !== 'cli') { http_response_code(403); exit('CLI only'); }
require_once __DIR__ . '/../config/database.php';
$root = dirname(__DIR__);
// separate connection with emulated prepares so multi-statement files run in one call
$pdo = new PDO(sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', DB_HOST, DB_PORT, DB_NAME), DB_USER, DB_PASS,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_EMULATE_PREPARES => true]);
$files = array_merge([$root . '/database/schema.sql'], glob($root . '/database/migrations/*.sql') ?: []);
$tolerated = [1050, 1060, 1061, 1091]; $warn = 0;
foreach ($files as $f) {
    $label = str_replace($root . '/', '', $f);
    try { $st = $pdo->query(file_get_contents($f)); while ($st && $st->nextRowset()) {} echo "  ok       $label\n"; }
    catch (PDOException $e) {
        $code = (int)($e->errorInfo[1] ?? 0);
        if (in_array($code, $tolerated, true)) { echo "  skipped  $label (already applied: $code)\n"; }
        else { echo "  FAILED   $label: " . $e->getMessage() . "\n"; exit(1); }
    }
}
$n = (int)$pdo->query('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()')->fetchColumn();
echo "Database ready: $n tables" . ($warn ? " ($warn known warning)" : '') . ".\n";
if (in_array('--seed', $argv, true)) { echo "Seeding catalog...\n"; passthru(PHP_BINARY . ' ' . escapeshellarg($root . '/scripts/seed_catalog.php')); echo "Seeding Farm World...\n"; passthru(PHP_BINARY . ' ' . escapeshellarg($root . '/scripts/seed_world.php')); }
