<?php
/**
 * IQPBOX Application bootstrap — PSR-4 autoload for IqpBox\ namespace.
 */
if (defined('IQP_APP_BOOTSTRAPPED')) {
    return;
}
define('IQP_APP_BOOTSTRAPPED', true);

spl_autoload_register(static function (string $class): void {
    $prefix = 'IqpBox\\';
    if (!str_starts_with($class, $prefix)) {
        return;
    }
    $relative = str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix)));
    $file = __DIR__ . DIRECTORY_SEPARATOR . $relative . '.php';
    if (is_file($file)) {
        require_once $file;
    }
});

// Register global exception handler (Phase 13)
IqpBox\Http\ExceptionHandler::register();
IqpBox\Http\ExceptionHandler::setLogPath(dirname(__DIR__) . '/storage/logs/exceptions.log');
IqpBox\Http\ExceptionHandler::setVerbosity(1);

// Register HTTP helpers (Phase 13)
require_once __DIR__ . '/Http/helpers.php';

IqpBox\Providers\AppServiceProvider::register();
