<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * MAIL-06: used while the AI assistant is switched off. Makes no calls.
 */
final class NullAssistant implements AiAssistant
{
    public function complete(AiPrompt $prompt, string $apiKey): AiReply
    {
        throw new AiFailed('The AI assistant is switched off.');
    }
}
