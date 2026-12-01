<?php

namespace IqpBox\Routing;

final class RouteDefinition
{
    /** @param mixed $handler @param list<string> $middleware @param list<string> $methods */
    public function __construct(
        public readonly string $name,
        public readonly string $uri,
        public readonly array $methods,
        public readonly mixed $handler,
        public readonly array $middleware = [],
    ) {
    }
}
