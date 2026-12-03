<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-02: how an email in the Email Centre was started.
 */
enum ComposeMode: string
{
    case New = 'new';
    case Reply = 'reply';
    case ReplyAll = 'reply_all';
    case Forward = 'forward';

    public function label(): string
    {
        return match ($this) {
            self::New => 'New email',
            self::Reply => 'Reply',
            self::ReplyAll => 'Reply all',
            self::Forward => 'Forward',
        };
    }
}
