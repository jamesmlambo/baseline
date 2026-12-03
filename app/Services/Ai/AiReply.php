<?php

declare(strict_types=1);

namespace App\Services\Ai;

/**
 * MAIL-06: what the AI returned, with the tokens it was billed for.
 */
final readonly class AiReply
{
    public function __construct(
        public string $text,
        public int $inputTokens,
        public int $outputTokens,
        public string $model,
    ) {}
}
