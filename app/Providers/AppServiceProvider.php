<?php

namespace IqpBox\Providers;

use IqpBox\Routing\RouteRegistry;
use IqpBox\Routing\Router;

final class AppServiceProvider
{
    public static function register(): void
    {
        self::loadRoutes();
    }

    private static function loadRoutes(): void
    {
        $apiRoutes = dirname(__DIR__, 2) . '/routes/api.php';
        $webRoutes = dirname(__DIR__, 2) . '/routes/web.php';

        if (is_file($apiRoutes)) {
            require $apiRoutes;
        }
        if (is_file($webRoutes)) {
            require $webRoutes;
        }
    }

    public static function routeUrl(string $name): string
    {
        return RouteRegistry::url($name);
    }

    public static function dispatch(string $name): void
    {
        Router::dispatch($name);
    }
}
