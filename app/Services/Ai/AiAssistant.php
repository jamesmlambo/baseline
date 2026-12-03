<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * MAIL-06: sends one prompt to an AI model and returns its text. The AI gets no tools and can do nothing but
 * return text; the app checks what comes back.
 */
interface AiAssistant
{
    /**
     * @throws AiFailed
     */
    public function complete(AiPrompt $prompt, string $apiKey): AiReply;
}
