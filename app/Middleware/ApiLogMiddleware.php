<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ApiContext;
use IqpBox\Routing\MiddlewareInterface;
use IqpBox\Services\LoggerService;

/** Logs API request duration and status on shutdown. */
final class ApiLogMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        $start = microtime(true);
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $action = (string)($_GET['action'] ?? $_POST['action'] ?? '');

        register_shutdown_function(static function () use ($start, $method, $uri, $action): void {
            $status = http_response_code();
            if ($status === false) {
                $status = 200;
            }
            $userId = null;
            if (function_exists('isLoggedIn') && isLoggedIn() && function_exists('auth')) {
                $userId = (int)(auth()['id'] ?? 0) ?: null;
            }
            LoggerService::get()->apiRequest(
                $method,
                $uri,
                (int)$status,
                (int) round((microtime(true) - $start) * 1000),
                $action,
                $userId,
            );
        });

        $next();
    }
}
