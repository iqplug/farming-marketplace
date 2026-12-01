<?php

namespace IqpBox\Http;

use IqpBox\Http\Exceptions\AppException;
use IqpBox\Middleware\JsonResponse;

/**
 * Unified exception handler — routes exceptions to appropriate output format.
 * Handles logging, monitoring, and user-friendly error responses.
 */
final class ExceptionHandler
{
    private static ?string $logPath = null;
    private static int $verbosity = 1; // 0=silent, 1=errors only, 2=all

    public static function register(): void
    {
        set_exception_handler([self::class, 'handle']);
        set_error_handler([self::class, 'handleError']);
        register_shutdown_function([self::class, 'handleFatalError']);
    }

    public static function setLogPath(string $path): void
    {
        self::$logPath = $path;
    }

    public static function setVerbosity(int $level): void
    {
        self::$verbosity = $level;
    }

    /**
     * Main exception handler — catches all exceptions.
     */
    public static function handle(\Throwable $exception): void
    {
        $isAppException = $exception instanceof AppException;
        $statusCode = $isAppException ? $exception->getStatusCode() : 500;
        $errorCode = $isAppException ? $exception->getErrorCode() : 'UNCAUGHT_EXCEPTION';

        // Log exception if required
        if ($isAppException ? $exception->shouldLog() : true) {
            self::log($exception, $statusCode, $errorCode);
        }

        if (!headers_sent()) {
            http_response_code($statusCode);
        }

        // Route to appropriate output format
        if (self::wantsJson()) {
            self::handleJsonException($exception, $statusCode, $errorCode);
        } else {
            self::handleHtmlException($exception, $statusCode, $errorCode);
        }

        exit;
    }

    /**
     * PHP error handler — converts errors to exceptions.
     */
    public static function handleError(
        int $errno,
        string $errstr,
        string $errfile,
        int $errline
    ): bool {
        // Don't handle suppressed errors
        if (!(error_reporting() & $errno)) {
            return false;
        }

        // Convert to exception
        throw new \ErrorException($errstr, 0, $errno, $errfile, $errline);
    }

    /**
     * Fatal error handler — catches fatal errors at shutdown.
     */
    public static function handleFatalError(): void
    {
        $error = error_get_last();
        if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            return;
        }

        self::handle(new \ErrorException(
            $error['message'],
            0,
            $error['type'],
            $error['file'],
            $error['line']
        ));
    }

    private static function handleJsonException(\Throwable $exception, int $statusCode, string $errorCode): void
    {
        $data = [
            'code' => $errorCode,
            'message' => $exception instanceof AppException
                ? $exception->getUserMessage()
                : 'An unexpected error occurred.',
            'status' => $statusCode,
        ];

        // Include validation errors for 422 responses
        if ($exception instanceof Exceptions\ValidationException) {
            $data['errors'] = $exception->getErrors();
        }

        // Include debug details in development
        if (getenv('APP_ENV') === 'development' && $exception instanceof AppException) {
            $data['details'] = $exception->getMessage();
            $data['trace'] = self::sanitizeTrace($exception->getTraceAsString());
        }

        JsonResponse::failure(
            $data['message'],
            $statusCode,
            $data,
            $errorCode
        );
    }

    private static function handleHtmlException(\Throwable $exception, int $statusCode, string $errorCode): void
    {
        $file = dirname(__DIR__, 2) . '/errors/' . $statusCode . '.php';
        
        $errorMessage = $exception instanceof AppException
            ? $exception->getUserMessage()
            : 'An unexpected error occurred. Please try again later.';

        $errorCode = $errorCode;
        $exception = $exception;
        $isDev = getenv('APP_ENV') === 'development';

        if (is_file($file)) {
            require $file;
        } else {
            self::renderFallbackErrorPage($statusCode, $errorMessage, $isDev ? $exception->getMessage() : null);
        }
    }

    private static function renderFallbackErrorPage(int $statusCode, string $message, ?string $details = null): void
    {
        $statusText = match ($statusCode) {
            400 => 'Bad Request',
            401 => 'Unauthorized',
            403 => 'Forbidden',
            404 => 'Not Found',
            419 => 'Session Expired',
            422 => 'Unprocessable Entity',
            429 => 'Too Many Requests',
            500 => 'Internal Server Error',
            default => 'Error',
        };

        echo <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>$statusCode — $statusText</title>
    <link rel="stylesheet" href="/assets/css/main.min.css?v=20260707">
</head>
<body class="error-page">
    <main class="error-page__box" role="main">
        <h1 class="error-page__code">$statusCode</h1>
        <p class="error-page__msg">$message</p>
        {self::renderDetailsIfDev($details)}
        <p><a href="/">Return to marketplace</a></p>
    </main>
</body>
</html>
HTML;
    }

    private static function renderDetailsIfDev(?string $details): string
    {
        if (!$details || getenv('APP_ENV') !== 'development') {
            return '';
        }
        return "<details style=\"margin-top:2rem;padding:1rem;background:#f5f5f5;border-radius:4px;\">"
            . "<summary style=\"cursor:pointer;font-weight:bold;\">Debug Details</summary>"
            . "<pre style=\"margin-top:1rem;overflow:auto;font-size:0.85rem;\">"
            . htmlspecialchars($details, ENT_QUOTES, 'UTF-8')
            . "</pre></details>";
    }

    private static function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        return str_contains($accept, 'application/json')
            || str_starts_with($uri, '/api/')
            || str_contains($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '', 'XMLHttpRequest');
    }

    private static function log(\Throwable $exception, int $statusCode, string $errorCode): void
    {
        if (!self::$logPath) {
            return;
        }

        $logEntry = [
            'timestamp' => date('Y-m-d H:i:s'),
            'level' => $statusCode >= 500 ? 'ERROR' : 'WARNING',
            'code' => $errorCode,
            'status' => $statusCode,
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'uri' => $_SERVER['REQUEST_URI'] ?? '',
            'method' => $_SERVER['REQUEST_METHOD'] ?? '',
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
            'user_id' => $_SESSION['user']['id'] ?? null,
            'trace' => self::sanitizeTrace($exception->getTraceAsString()),
        ];

        if ($exception instanceof AppException) {
            $logEntry['user_message'] = $exception->getUserMessage();
            $logEntry['context'] = $exception->getContext();
        }

        $logLine = json_encode($logEntry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
        @error_log($logLine, 3, self::$logPath);
    }

    private static function sanitizeTrace(string $trace): string
    {
        // Remove sensitive paths for display
        return preg_replace(
            [
                '|' . preg_quote(__DIR__, '|') . '|',
                '|' . preg_quote(dirname(dirname(__DIR__)), '|') . '|',
            ],
            ['<app>', '<root>'],
            $trace
        );
    }
}
