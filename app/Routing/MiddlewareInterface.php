<?php

namespace IqpBox\Routing;

interface MiddlewareInterface
{
    public function handle(callable $next): void;
}
