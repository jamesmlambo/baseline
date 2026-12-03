<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

/**
 * MAIL-01: a folder as the server lists it, with its flags (special-use flags such as \Sent or \Trash).
 */
final readonly class RemoteFolder
{
    /**
     * @param  list<string>  $flags
     */
    public function __construct(public string $path, public array $flags = []) {}

    public function hasFlag(string $flag): bool
    {
        return in_array(strtolower($flag), array_map('strtolower', $this->flags), true);
    }
}
