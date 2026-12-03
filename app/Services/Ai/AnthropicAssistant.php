<?php

declare(strict_types=1);

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * MAIL-06: Anthropic's Claude through the Messages API, using Laravel's HTTP client (no SDK package). The API key
 * is sent only in the request header and never logged. No tools are offered, so the model can only return text.
 */
final class AnthropicAssistant implements AiAssistant
{
    /** Models that may decline on safety grounds and can be retried on another model by the provider. */
    private const FALLBACK_MODELS = ['claude-sonnet-5-5', 'claude-opus-5-5'];

    public function complete(AiPrompt $prompt, string $apiKey): AiReply
    {
        $body = [
            'model' => $prompt->model,
            'max_tokens' => $prompt->feature->maxTokens(),
            'system' => $prompt->instructions,
            'messages' => [[
                'role' => 'user',
                'content' => "<email_data>\n{$prompt->data}\n</email_data>\n\n{$prompt->task}",
            ]],
            'output_config' => [
                'effort' => $prompt->feature->usesWritingModel() ? 'medium' : 'low',
                ...($prompt->jsonSchema !== null ? ['format' => ['type' => 'json_schema', 'schema' => $prompt->jsonSchema]] : []),
            ],
        ];
        $headers = ['x-api-key' => $apiKey, 'anthropic-version' => (string) config('ai.api_version')];

        if (in_array($prompt->model, self::FALLBACK_MODELS, true)) {
            $body['fallbacks'] = 'default';
            $headers['anthropic-beta'] = 'server-side-fallback-2026-07-01';
        }

        try {
            $response = Http::withHeaders($headers)->acceptJson()->asJson()
                ->timeout((int) config('ai.timeout_seconds'))
                ->post((string) config('ai.endpoint'), $body);
        } catch (ConnectionException) {
            throw new AiFailed('The AI service could not be reached. Try again later.');
        }

        $usage = (array) $response->json('usage', []);
        $inputTokens = (int) ($usage['input_tokens'] ?? 0) + (int) ($usage['cache_read_input_tokens'] ?? 0) + (int) ($usage['cache_creation_input_tokens'] ?? 0);
        $outputTokens = (int) ($usage['output_tokens'] ?? 0);

        if ($response->failed()) {
            throw new AiFailed(match ($response->status()) {
                401, 403 => 'The AI service did not accept the API key. Check it on Settings → AI assistant.',
                429 => 'The AI service is busy. Try again in a minute.',
                default => 'The AI service had a problem ('.$response->status().'). Try again later.',
            });
        }

        $stopReason = (string) $response->json('stop_reason');

        if ($stopReason === 'refusal') {
            throw new AiFailed('The AI declined this request. Write the reply yourself.', $inputTokens, $outputTokens);
        }

        if ($stopReason === 'max_tokens') {
            throw new AiFailed('The AI reply was too long and was cut off. Try again.', $inputTokens, $outputTokens);
        }

        $text = collect((array) $response->json('content', []))
            ->filter(fn (mixed $block): bool => is_array($block) && ($block['type'] ?? null) === 'text')
            ->pluck('text')->implode('');

        return new AiReply(trim($text), $inputTokens, $outputTokens, (string) ($response->json('model') ?: $prompt->model));
    }
}
