<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ErrorHandler;
use IqpBox\Routing\MiddlewareInterface;

/** Requires any authenticated user session. */
final class AuthenticateMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        if (!isLoggedIn()) {
            ErrorHandler::unauthorized('Authentication required.');
        }
        $next();
    }
}
