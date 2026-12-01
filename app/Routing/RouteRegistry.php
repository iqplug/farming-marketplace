<?php

namespace IqpBox\Routing;

final class RouteRegistry
{
    /** @var array<string, RouteDefinition> */
    private static array $routes = [];

    public static function register(RouteDefinition $route): void
    {
        self::$routes[$route->name] = $route;
    }

    public static function get(string $name): ?RouteDefinition
    {
        return self::$routes[$name] ?? null;
    }

    public static function url(string $name): string
    {
        $route = self::get($name);
        if (!$route) {
            return '/';
        }
        return $route->uri;
    }

    /** @return array<string, RouteDefinition> */
    public static function all(): array
    {
        return self::$routes;
    }
}
