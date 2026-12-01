<?php

namespace IqpBox\Middleware;

use IqpBox\Routing\MiddlewareInterface;

final class CsrfWebMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            CsrfMiddleware::verifyPost();
        }
        $next();
    }
}
