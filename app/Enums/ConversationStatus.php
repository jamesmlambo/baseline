<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-04: where a conversation stands. No status means open (needs an answer).
 */
enum ConversationStatus: string
{
    case Waiting = 'waiting';
    case Done = 'done';

    public function label(): string
    {
        return match ($this) {
            self::Waiting => 'Waiting for guest',
            self::Done => 'Done',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Waiting => 'warning',
            self::Done => 'success',
        };
    }
}
