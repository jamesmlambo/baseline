<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

/**
 * MAIL-01: one message fetched from a server: its UID, the raw RFC 822 text and its flags.
 */
final readonly class RemoteMessage
{
    /**
     * @param  list<string>  $flags
     */
    public function __construct(public int $uid, public string $raw, public array $flags = []) {}

    public function isSeen(): bool
    {
        return in_array('\seen', array_map('strtolower', $this->flags), true);
    }

    public function isFlagged(): bool
    {
        return in_array('\flagged', array_map('strtolower', $this->flags), true);
    }
}
