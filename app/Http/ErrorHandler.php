<?php

namespace IqpBox\Http;

use IqpBox\Middleware\JsonResponse;

final class ErrorHandler
{
    public static function forbidden(string $message = 'Forbidden', bool $json = false): never
    {
        http_response_code(403);
        if ($json || self::wantsJson()) {
            JsonResponse::failure($message, 403, [], ApiErrorCode::AUTH_FORBIDDEN);
        }
        self::renderPage(403, $message);
    }

    public static function notFound(string $message = 'Page not found'): never
    {
        http_response_code(404);
        if (self::wantsJson()) {
            JsonResponse::failure($message, 404, [], ApiErrorCode::NOT_FOUND);
        }
        self::renderPage(404, $message);
    }

    public static function unauthorized(string $message = 'Authentication required.'): never
    {
        http_response_code(401);
        if (self::wantsJson()) {
            JsonResponse::failure($message, 401, [], ApiErrorCode::AUTH_REQUIRED);
        }
        self::renderPage(401, $message);
    }

    private static function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        return str_contains($accept, 'application/json')
            || str_starts_with($uri, '/api/')
            || str_contains($uri, '/api/');
    }

    private static function renderPage(int $code, string $message): never
    {
        $file = dirname(__DIR__, 2) . '/errors/' . $code . '.php';
        if (is_file($file)) {
            $errorMessage = $message;
            $errorCode = $code;
            require $file;
            exit;
        }
        echo '<!DOCTYPE html><html><head><title>' . $code . '</title></head><body><h1>' . $code . '</h1><p>' . htmlspecialchars($message) . '</p></body></html>';
        exit;
    }
}
