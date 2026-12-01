<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Repositories\ApiKeyRepository;
use IqpBox\Routing\MiddlewareInterface;

/**
 * Optional API key authentication via X-API-Key header.
 * Session auth remains primary for browser clients.
 */
final class ApiKeyMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        $key = trim((string)($_SERVER['HTTP_X_API_KEY'] ?? ''));
        if ($key === '') {
            $next();
            return;
        }

        if (!class_exists(ApiKeyRepository::class) || !function_exists('dbTableExists') || !dbTableExists('api_keys')) {
            JsonResponse::failure('API key authentication is not configured.', 503, [], ApiErrorCode::SERVICE_UNAVAILABLE);
        }

        $record = (new ApiKeyRepository())->findActiveByKey($key);
        if (!$record) {
            JsonResponse::failure('Invalid API key.', 401, [], ApiErrorCode::AUTH_INVALID);
        }

        $_SESSION['api_key_id'] = (int)$record['id'];
        $_SESSION['api_key_name'] = $record['name'];

        $next();
    }
}
