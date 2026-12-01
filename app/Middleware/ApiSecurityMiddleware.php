<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ErrorHandler;
use IqpBox\Routing\MiddlewareInterface;
use IqpBox\Security\SecurityHeaders;

final class ApiSecurityMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        SecurityHeaders::sendApi();
        $next();
    }
}
