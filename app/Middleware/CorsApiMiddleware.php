<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ErrorHandler;
use IqpBox\Routing\MiddlewareInterface;

final class CorsApiMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        CorsMiddleware::applyApi(getenv('APP_ORIGIN') ?: 'https://iqpbox.com');
        $next();
    }
}
