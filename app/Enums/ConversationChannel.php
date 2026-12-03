<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-01: the channel a conversation came in on. Email only for now; WhatsApp or SMS can join later
 * without changing the conversation tables.
 */
enum ConversationChannel: string
{
    case Email = 'email';

    public function label(): string
    {
        return match ($this) {
            self::Email => 'Email',
        };
    }
}
