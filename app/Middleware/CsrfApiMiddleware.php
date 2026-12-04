<?php

namespace IqpBox\Middleware;

use IqpBox\Http\ErrorHandler;
use IqpBox\Routing\MiddlewareInterface;

/**
 * Security audit (December 2026): every POST from a signed-in session must carry the session's CSRF token,
 * as the form field csrf_token or the header X-CSRF-Token. The session cookie is already SameSite=Lax, which
 * stops most cross-site posts in current browsers; this is the second line for older browsers and same-site
 * pages. Requests without a session (sign-in, registration, payment webhooks) have nothing to protect yet.
 */
final class CsrfApiMiddleware implements MiddlewareInterface
{
    public function handle(callable $next): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && isLoggedIn()) {
            $sent = (string)($_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
            if ($sent === '' || !hash_equals(csrfToken(), $sent)) {
                ErrorHandler::forbidden('Your session expired. Refresh the page and try again.', true);
            }
        }
        $next();
    }
}
