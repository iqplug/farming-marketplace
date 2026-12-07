<?php

declare(strict_types=1);

require_once __DIR__ . '/env.php';

/*
|--------------------------------------------------------------------------
| Database Configuration
|--------------------------------------------------------------------------
*/

defined('DB_HOST') || define('DB_HOST', getenv('DB_HOST') ?: 'localhost');
defined('DB_PORT') || define('DB_PORT', getenv('DB_PORT') ?: '3306');
defined('DB_NAME') || define('DB_NAME', getenv('DB_NAME') ?: '');
defined('DB_USER') || define('DB_USER', getenv('DB_USER') ?: '');
defined('DB_PASS') || define('DB_PASS', getenv('DB_PASS') ?: '');
defined('DB_CHARSET') || define('DB_CHARSET', 'utf8mb4');

/*
|--------------------------------------------------------------------------
| Site Configuration
|--------------------------------------------------------------------------
*/

defined('SITE_URL') || define('SITE_URL', rtrim(getenv('SITE_URL') ?: 'https://iqpbox.com', '/'));
defined('SITE_NAME') || define('SITE_NAME', 'IQP Farms Marketplace');

defined('UPLOAD_DIR') || define('UPLOAD_DIR', dirname(__DIR__) . '/uploads/');
defined('UPLOAD_URL') || define('UPLOAD_URL', SITE_URL . '/uploads/');

defined('ASSET_VERSION') || define(
    'ASSET_VERSION',
    getenv('ASSET_VERSION') ?: '20260707'
);

/*
|--------------------------------------------------------------------------
| Database Class
|--------------------------------------------------------------------------
*/

if (!class_exists('DB', false)) {

    class DB
    {
        private static ?PDO $pdo = null;
        private static ?string $lastError = null;

        public static function conn(): PDO
        {
            if (self::$pdo === null) {

                $dsn = sprintf(
                    'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                    DB_HOST,
                    DB_PORT,
                    DB_NAME,
                    DB_CHARSET
                );

                try {

                    self::$pdo = new PDO(
                        $dsn,
                        DB_USER,
                        DB_PASS,
                        [
                            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                            PDO::ATTR_EMULATE_PREPARES => false,
                        ]
                    );
                    // v12: make MySQL's NOW() agree with PHP's clock. Times written with PHP date() are compared with
                    // NOW() in SQL (scheduled events, cron marks, expiries); hosts often run MySQL on a different zone.
                    self::$pdo->exec("SET time_zone = '" . (new \DateTime())->format('P') . "'");

                    self::$lastError = null;

                } catch (PDOException $e) {

                    self::$pdo = null;
                    self::$lastError = $e->getMessage();

                    throw $e;
                }
            }

            return self::$pdo;
        }

        public static function query(string $sql, array $params = []): PDOStatement
        {
            $stmt = self::conn()->prepare($sql);
            $stmt->execute($params);

            return $stmt;
        }

        public static function fetch(string $sql, array $params = []): ?array
        {
            return self::query($sql, $params)->fetch() ?: null;
        }

        public static function fetchAll(string $sql, array $params = []): array
        {
            return self::query($sql, $params)->fetchAll();
        }

        public static function insert(string $sql, array $params = []): string
        {
            self::query($sql, $params);

            return self::conn()->lastInsertId();
        }

        public static function run(string $sql, array $params = []): int
        {
            return self::query($sql, $params)->rowCount();
        }

        public static function isAvailable(): bool
        {
            return self::$pdo !== null;
        }

        public static function lastError(): ?string
        {
            return self::$lastError;
        }
    }
}