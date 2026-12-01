<?php

use IqpBox\Controllers\ProcessController;
use IqpBox\Middleware\CsrfWebMiddleware;
use IqpBox\Routing\Router;

Router::middleware('csrf', CsrfWebMiddleware::class);

Router::route(
    'actions.process',
    '/actions/process.php',
    ['POST'],
    static function (): void {
        $action = sanitize($_POST['action'] ?? $_POST['act'] ?? '');
        (new ProcessController())->handle($action, $_POST, $_FILES);
    },
    ['csrf']
);
