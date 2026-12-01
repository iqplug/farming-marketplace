<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ApiContext;
use IqpBox\Routing\MiddlewareInterface;

/** Sets API version headers and initializes request context. */
final class ApiVersionMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        ApiContext::start();
        header('X-API-Version: ' . ApiContext::version());
        header('X-Request-Id: ' . ApiContext::requestId());
        $next();
    }
}
