<?php

namespace IqpBox\Services;

final class AiService
{
    public function handle(string $action, array $post, ?array $user): array
    {
        $user = $user ?: [];

        return match ($action) {
            'market_brief' => $this->marketBrief($post, $user),
            'seller_strategy' => ['text' => aiGenerateSellerStrategy($user) ?: 'Unable to generate seller strategy.'],
            'generate_listing' => ['text' => aiGenerateListingCopy($this->listingFields($post)) ?: 'Unable to generate listing copy.'],
            'fertilizer_advice' => ['text' => aiGenerateFertilizerAdvice($user) ?: 'Unable to generate fertilizer advice.'],
            'disease_advice' => ['text' => aiGenerateDiseaseAdvisor($user) ?: 'Unable to generate disease advice.'],
            'harvest_plan' => ['text' => aiGenerateHarvestPlan($user) ?: 'Unable to generate harvest plan.'],
            'chat' => $this->chat($post, $user),
            default => throw new \InvalidArgumentException('Unknown action: ' . $action),
        };
    }

    private function marketBrief(array $post, array $user): array
    {
        $marketData = getLatestMarketData();
        if (!empty($post['market'])) {
            $decoded = json_decode((string)$post['market'], true);
            if (is_array($decoded)) {
                $marketData = $decoded;
            }
        }
        $text = aiGenerateMarketBrief($marketData, $user);
        return ['text' => $text ?: 'Unable to generate market brief.'];
    }

    private function chat(array $post, array $user): array
    {
        $prompt = trim((string)($post['prompt'] ?? ''));
        $system = trim((string)($post['system'] ?? ''));
        if ($prompt === '') {
            throw new \InvalidArgumentException('Prompt is required.');
        }
        if ($system === '') {
            $system = 'You are IQP AI Farm Advisor for IQP Farms Limited, Ibadan Nigeria. Help with market prices, crop advisory, export guidance, pest and disease diagnosis, soil management, fertilizer schedules, harvest planning, farm finance, and IQPBox platform features. Be concise, practical, Nigeria-market-aware, and encouraging.';
        }

        $history = [];
        if (!empty($post['history'])) {
            $decoded = json_decode((string)$post['history'], true);
            if (is_array($decoded)) { $history = $decoded; }
        }
        $history[] = ['role' => 'user', 'content' => $prompt];
        $text = function_exists('claudeChatRequest')
            ? claudeChatRequest($history, $system, 900)
            : claudeRequest("System instructions:\n{$system}\n\nUser question:\n{$prompt}", 900);
        if ($text === null) {
            throw new \RuntimeException('AI service unavailable. Check API configuration.');
        }

        if (dbTableExists('ai_insights')) {
            \DB::insert(
                'INSERT INTO ai_insights (user_id,module,prompt,response,source) VALUES (?,?,?,?,?)',
                [$user['id'] ?? null, 'chat', $prompt, $text, 'api/ai.php']
            );
        }

        return ['text' => $text, 'message' => $text];
    }

    private function listingFields(array $post): array
    {
        return [
            'name' => sanitize($post['name'] ?? ''),
            'origin' => sanitize($post['origin'] ?? ''),
            'unit' => sanitize($post['unit'] ?? 'kg'),
            'moq' => (int)($post['moq'] ?? 1),
            'delivery_days' => (int)($post['delivery_days'] ?? 7),
            'cert' => sanitize($post['cert'] ?? ''),
            'description' => sanitize($post['description'] ?? ''),
        ];
    }
}
