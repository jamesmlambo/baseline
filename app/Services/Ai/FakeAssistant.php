<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * MAIL-06: test driver. Returns replies queued with `reply()` (or a short default) and remembers every prompt it
 * was given. Never connects to anything.
 */
final class FakeAssistant implements AiAssistant
{
    /** @var list<AiPrompt> */
    private static array $prompts = [];

    /** @var list<string|AiFailed> */
    private static array $replies = [];

    public static function reset(): void
    {
        self::$prompts = [];
        self::$replies = [];
    }

    public static function reply(string|AiFailed $reply): void
    {
        self::$replies[] = $reply;
    }

    /**
     * @return list<AiPrompt>
     */
    public static function prompts(): array
    {
        return self::$prompts;
    }

    public function complete(AiPrompt $prompt, string $apiKey): AiReply
    {
        self::$prompts[] = $prompt;
        $reply = array_shift(self::$replies) ?? ($prompt->jsonSchema !== null ? '{}' : 'Fake AI reply.');

        if ($reply instanceof AiFailed) {
            throw $reply;
        }

        return new AiReply($reply, 1000, 200, $prompt->model);
    }
}
