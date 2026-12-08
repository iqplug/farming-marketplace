<?php

use IqpBox\Controllers\Api\AiController;
use IqpBox\Controllers\Api\AuthController;
use IqpBox\Controllers\Api\MarketController;
use IqpBox\Controllers\Api\MarketplaceController;
use IqpBox\Http\ApiContext;
use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\ApiKeyMiddleware;
use IqpBox\Middleware\ApiLogMiddleware;
use IqpBox\Middleware\ApiVersionMiddleware;
use IqpBox\Middleware\AuthenticateMiddleware;
use IqpBox\Middleware\CorsApiMiddleware;
use IqpBox\Middleware\ApiSecurityMiddleware;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Middleware\ThrottleMiddleware;
use IqpBox\Routing\Router;
use IqpBox\Services\PaymentVerifyService;

/** Shared API middleware stack */
$apiStack = ['cors', 'api', 'version', 'log', 'apikey', 'throttle.api'];
$apiStackPublic = ['cors', 'api', 'version', 'log', 'apikey', 'throttle.api'];

Router::middleware('cors', CorsApiMiddleware::class);
Router::middleware('api', ApiSecurityMiddleware::class);
Router::middleware('version', ApiVersionMiddleware::class);
Router::middleware('log', ApiLogMiddleware::class);
Router::middleware('apikey', ApiKeyMiddleware::class);
Router::middleware('auth', AuthenticateMiddleware::class);
// own alias: routes/web.php loads after this file and registers 'csrf' for HTML forms (guests included)
Router::middleware('csrf.api', \IqpBox\Middleware\CsrfApiMiddleware::class);
Router::middleware('throttle.api', static function (callable $next): void {
    ThrottleMiddleware::make('api_general', 120, 60)->handle($next);
});

$authHandler = static function (): void {
    $action = $_POST['action'] ?? $_GET['action'] ?? '';
    (new AuthController())->handle($action);
};

$aiHandler = static function (): void {
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        JsonResponse::failure('Method not allowed.', 405, [], ApiErrorCode::METHOD_NOT_ALLOWED);
    }
    $action = $_POST['action'] ?? 'chat';
    (new AiController())->handlePost($action);
};

$marketHandler = static function (): void {
    $action = $_GET['action'] ?? $_POST['action'] ?? 'latest';
    (new MarketController())->handle($action);
};

$marketplaceHandler = static function (): void {
    $action = $_GET['action'] ?? $_POST['action'] ?? 'products';
    $public = ['products', 'product'];
    if (!in_array($action, $public, true) && !isLoggedIn()) {
        JsonResponse::failure('Authentication required.', 401, [], ApiErrorCode::AUTH_REQUIRED);
    }
    (new MarketplaceController())->handle($action);
};

$paymentHandler = static function (): void {
    (new PaymentVerifyService())->verify($_POST);
};

$worldHandler = static function (): void {
    $action = $_GET['action'] ?? $_POST['action'] ?? 'cities';
    (new \IqpBox\Controllers\Api\WorldController())->handle($action);
};
$payHandler = static function (): void {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    (new \IqpBox\Controllers\Api\PayController())->handle($action);
};
Router::route('api.pay', '/api/pay.php', ['GET', 'POST', 'OPTIONS'], $payHandler, array_merge($apiStack, ['csrf.api']));
// Farm World polls once per second per client, so it gets a higher ceiling than the general API.
Router::middleware('throttle.world', static function (callable $next): void {
    ThrottleMiddleware::make('api_world', 300, 60)->handle($next);
});
Router::route('api.world', '/api/world.php', ['GET', 'POST', 'OPTIONS'], $worldHandler, ['cors', 'api', 'version', 'log', 'apikey', 'throttle.world']);

Router::route('api.auth', '/api/auth.php', ['GET', 'POST', 'OPTIONS'], $authHandler, $apiStack);
Router::route('api.ai', '/api/ai.php', ['POST', 'OPTIONS'], $aiHandler, array_merge($apiStack, ['csrf.api']));
Router::route('api.market', '/api/market.php', ['GET', 'POST', 'OPTIONS'], $marketHandler, $apiStackPublic);
Router::route('api.marketplace', '/api/marketplace.php', ['GET', 'POST', 'OPTIONS'], $marketplaceHandler, array_merge($apiStack, ['csrf.api']));
Router::route('api.payment.verify', '/api/payment_verify.php', ['POST', 'OPTIONS'], $paymentHandler, array_merge($apiStack, ['auth', 'csrf.api']));

Router::route('api.v1.auth', '/api/v1/auth.php', ['GET', 'POST', 'OPTIONS'], static function () use ($authHandler): void {
    ApiContext::start('api.v1.auth', '1.0');
    $authHandler();
}, $apiStack);

Router::route('api.v1.ai', '/api/v1/ai.php', ['POST', 'OPTIONS'], static function () use ($aiHandler): void {
    ApiContext::start('api.v1.ai', '1.0');
    $aiHandler();
}, array_merge($apiStack, ['csrf.api']));

Router::route('api.v1.market', '/api/v1/market.php', ['GET', 'POST', 'OPTIONS'], static function () use ($marketHandler): void {
    ApiContext::start('api.v1.market', '1.0');
    $marketHandler();
}, $apiStackPublic);

Router::route('api.v1.marketplace', '/api/v1/marketplace.php', ['GET', 'POST', 'OPTIONS'], static function () use ($marketplaceHandler): void {
    ApiContext::start('api.v1.marketplace', '1.0');
    $marketplaceHandler();
}, array_merge($apiStack, ['csrf.api']));

Router::route('api.v1.payment.verify', '/api/v1/payment_verify.php', ['POST', 'OPTIONS'], static function () use ($paymentHandler): void {
    ApiContext::start('api.v1.payment.verify', '1.0');
    $paymentHandler();
}, array_merge($apiStack, ['auth', 'csrf.api']));
