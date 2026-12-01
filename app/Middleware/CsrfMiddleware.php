<?php

namespace IqpBox\Middleware;

final class CsrfMiddleware
{
    public static function verifyPost(): void
    {
        verifyCsrf();
    }
}
