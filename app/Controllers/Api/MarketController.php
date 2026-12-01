<?php

namespace IqpBox\Controllers\Api;

use IqpBox\Http\ApiErrorCode;
use IqpBox\Middleware\JsonResponse;
use IqpBox\Repositories\MarketReadRepository;

final class MarketController
{
    public function handle(string $action): void
    {
        match ($action) {
            'latest' => $this->latest(),
            'crops' => $this->crops(),
            default => JsonResponse::failure(
                'Unknown action: ' . htmlspecialchars($action),
                400,
                [],
                ApiErrorCode::UNKNOWN_ACTION
            ),
        };
    }

    private function latest(): void
    {
        $repo = new MarketReadRepository();
        $prices = $repo->latestPricesCached(120);
        JsonResponse::success(['data' => $prices, 'source' => 'db']);
    }

    private function crops(): void
    {
        $crops = (new MarketReadRepository())->cropsCached(300);
        JsonResponse::success(['data' => $crops]);
    }
}
