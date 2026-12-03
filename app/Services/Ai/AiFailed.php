<?php

declare(strict_types=1);

namespace App\Services\Ai;

use RuntimeException;

/**
 * MAIL-06: the AI assistant could not help (switched off, cap reached, no access, provider error). The message
 * is safe to show staff.
 */
final class AiFailed extends RuntimeException
{
    public function __construct(string $message, public readonly int $inputTokens = 0, public readonly int $outputTokens = 0)
    {
        parent::__construct($message);
    }
}
