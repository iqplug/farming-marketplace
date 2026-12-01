<?php

namespace IqpBox\Validators;

final class AiRequestValidator
{
    private const ALLOWED = [
        'chat', 'market_brief', 'seller_strategy', 'generate_listing',
        'fertilizer_advice', 'disease_advice', 'harvest_plan',
    ];

    public static function action(string $action): ?string
    {
        if (!in_array($action, self::ALLOWED, true)) {
            return 'Unknown AI action.';
        }
        return null;
    }

    public static function prompt(array $input, string $action): ?string
    {
        if ($action !== 'chat') {
            return null;
        }
        $prompt = trim((string)($input['prompt'] ?? ''));
        if ($prompt === '') {
            return 'Prompt is required.';
        }
        if (strlen($prompt) > 8000) {
            return 'Prompt exceeds maximum length (8000 characters).';
        }
        return null;
    }
}
