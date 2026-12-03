<?php
/**
 * Load .env into getenv()/$_ENV without overwriting existing server values.
 */
if (defined('IQP_ENV_LOADED')) {
    return;
}
define('IQP_ENV_LOADED', true);

// PHP errors go to logs/php_error.log (web access denied by .htaccess) unless the host already chose a log file.
if (!ini_get('error_log')) {
    @ini_set('error_log', dirname(__DIR__) . '/logs/php_error.log');
}

// First readable file wins: explicit IQP_ENV_FILE -> one level ABOVE the webroot (recommended for production) -> inside the webroot.
$envFile = null;
foreach ([
    getenv('IQP_ENV_FILE') ?: null,
    dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . '.env',
    dirname(__DIR__) . DIRECTORY_SEPARATOR . '.env',
] as $candidate) {
    if ($candidate && is_readable($candidate) && is_file($candidate)) {
        $envFile = $candidate;
        break;
    }
}
if ($envFile === null) {
    return;
}

$lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
if ($lines === false) {
    return;
}

$envSetHere = [];
foreach ($lines as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#')) {
        continue;
    }
    if (!str_contains($line, '=')) {
        continue;
    }
    [$key, $value] = explode('=', $line, 2);
    $key = trim($key);
    $value = trim($value);
    if ($key === '') {
        continue;
    }
    if (
        (str_starts_with($value, '"') && str_ends_with($value, '"')) ||
        (str_starts_with($value, "'") && str_ends_with($value, "'"))
    ) {
        $value = substr($value, 1, -1);
    }
    // Server values always win. Within this file the first value wins, except that a later line with a value
    // fills an earlier empty one (copying .env.example leaves lines like "APP_KEY=" above the real one).
    $fromThisFile = isset($envSetHere[$key]);
    if ((getenv($key) !== false || array_key_exists($key, $_ENV)) && !($fromThisFile && $envSetHere[$key] === '' && $value !== '')) {
        continue;
    }
    putenv("$key=$value");
    $_ENV[$key] = $value;
    $envSetHere[$key] = $value;
}
