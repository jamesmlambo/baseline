<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

use Carbon\CarbonImmutable;

/**
 * MAIL-01: what the Email Centre needs from a mail server. ImapMailServer talks to Gmail or Afrihost;
 * FakeMailServer serves sample .eml files, so automated tests never connect to a real mailbox.
 * One instance is one connection: the sync opens it once per run.
 */
interface MailServer
{
    /**
     * @throws MailServerException when the server cannot be reached or refuses the login
     */
    public function connect(): void;

    public function disconnect(): void;

    /**
     * @return list<RemoteFolder>
     */
    public function folders(): array;

    public function uidValidity(string $path): int;

    /**
     * UIDs of messages that arrived on or after the date (first import).
     *
     * @return list<int>
     */
    public function uidsSince(string $path, CarbonImmutable $since): array;

    /**
     * UIDs above the last one saved (every later sync).
     *
     * @return list<int>
     */
    public function uidsAfter(string $path, int $uid): array;

    /**
     * The whole message as it is on the server, without marking it read.
     */
    public function fetch(string $path, int $uid): ?RemoteMessage;

    /**
     * @param  list<string>  $add  e.g. ['\\Seen', '\\Flagged']
     * @param  list<string>  $remove
     */
    public function setFlags(string $path, int $uid, array $add, array $remove): void;

    /**
     * Moves a message and returns its UID in the new folder when the server tells it.
     */
    public function move(string $path, int $uid, string $toPath): ?int;

    /**
     * Saves a message into a folder (a copy of sent mail on servers that do not keep one).
     *
     * @param  list<string>  $flags
     */
    public function append(string $path, string $raw, array $flags = []): ?int;

    public function supportsIdle(): bool;

    /**
     * Waits on a folder and calls $onNewMail when the server announces new mail. Returns after $seconds
     * (so the caller can renew IDLE before the server's timeout) or when $shouldStop() says so.
     *
     * @param  callable(): void  $onNewMail
     * @param  callable(): bool  $shouldStop
     */
    public function idle(string $path, callable $onNewMail, int $seconds, callable $shouldStop): void;
}
