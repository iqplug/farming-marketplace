<?php

namespace IqpBox\Routing;

use IqpBox\Http\ErrorHandler;

final class Router
{
    /** @var array<string, class-string|callable> */
    private static array $middleware = [];

    public static function middleware(string $alias, callable|string $handler): void
    {
        self::$middleware[$alias] = $handler;
    }

    /**
     * @param list<string> $methods
     * @param list<string> $middleware
     */
    public static function route(
        string $name,
        string $uri,
        array $methods,
        callable $handler,
        array $middleware = [],
    ): void {
        RouteRegistry::register(new RouteDefinition($name, $uri, $methods, $handler, $middleware));
    }

    public static function dispatch(string $name): void
    {
        $route = RouteRegistry::get($name);
        if (!$route) {
            ErrorHandler::notFound('Route not found: ' . $name);
        }

        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, $route->methods, true) && !in_array('ANY', $route->methods, true)) {
            header('Allow: ' . implode(', ', $route->methods));
            http_response_code(405);
            \IqpBox\Middleware\JsonResponse::failure('Method not allowed for this route.', 405, [], \IqpBox\Http\ApiErrorCode::METHOD_NOT_ALLOWED);
        }

        self::runPipeline($route->middleware, $route->handler);
    }

    /** @param list<string> $middleware */
    public static function runPipeline(array $middleware, callable $handler): void
    {
        $pipeline = array_reduce(
            array_reverse($middleware),
            static function (callable $next, string $alias) {
                return static function () use ($next, $alias) {
                    self::resolveMiddleware($alias)($next);
                };
            },
            $handler
        );

        $pipeline();
    }

    private static function resolveMiddleware(string $alias): callable
    {
        if (!isset(self::$middleware[$alias])) {
            throw new \RuntimeException('Middleware not registered: ' . $alias);
        }

        $handler = self::$middleware[$alias];

        if (is_string($handler) && class_exists($handler)) {
            $instance = new $handler();
            return static function (callable $next) use ($instance) {
                if ($instance instanceof MiddlewareInterface) {
                    $instance->handle($next);
                    return;
                }
                $instance($next);
            };
        }

        return static function (callable $next) use ($handler) {
            $handler($next);
        };
    }
}
