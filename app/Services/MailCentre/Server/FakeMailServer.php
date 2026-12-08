<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

use App\Models\Mailbox;
use Carbon\CarbonImmutable;
use ZBateson\MailMimeParser\Header\HeaderConsts;
use ZBateson\MailMimeParser\MailMimeParser;

/**
 * MAIL-01: an in-memory mail server for automated tests and demos. Folders and messages live in a static store
 * keyed by mailbox address; tests drop sample .eml files into it with deliver(). It records every flag change,
 * move and append so tests can check the Email Centre did the same on the server.
 */
final class FakeMailServer implements MailServer
{
    /**
     * @var array<string, array{folders: array<string, array{flags: list<string>, validity: int, next: int, messages: array<int, array{raw: string, flags: list<string>}>}>, failing: ?string, idle: bool, log: list<array<string, mixed>>}>
     */
    private static array $store = [];

    /** @var array<string, int> fetches left that return nothing for a listed message, keyed "address|path|uid" */
    private static array $unavailable = [];

    /** @var (\Closure(string, int): void)|null called on every fetch, so a test can make the server slow */
    private static ?\Closure $onFetch = null;

    /** @var (\Closure(string): void)|null called on every listing of a folder */
    private static ?\Closure $onListing = null;

    private bool $connected = false;

    /** Runs before a folder's new emails are listed: a test uses it to let time pass, like a slow server. */
    public static function onEachListing(?\Closure $callback): void
    {
        self::$onListing = $callback;
    }

    /** Runs before each fetch is answered (path and UID): a test uses it to let time pass, like a slow server. */
    public static function onEachFetch(?\Closure $callback): void
    {
        self::$onFetch = $callback;
    }

    /** The next $times fetches of this message return nothing although it is still listed. */
    public static function withholdFetches(string $address, string $path, int $uid, int $times): void
    {
        self::$unavailable["{$address}|{$path}|{$uid}"] = $times;
    }

    public function __construct(private readonly string $address) {}

    public static function for(Mailbox|string $mailbox): self
    {
        return new self($mailbox instanceof Mailbox ? $mailbox->address : $mailbox);
    }

    public static function reset(): void
    {
        self::$store = [];
        self::$unavailable = [];
        self::$onFetch = null;
        self::$onListing = null;
    }

    /**
     * A Gmail-like server: INBOX and the [Gmail] folders with their special-use flags.
     */
    public static function gmail(string $address): void
    {
        self::$store[$address] = [
            'folders' => [],
            'failing' => null,
            'idle' => true,
            'log' => [],
        ];

        foreach (['INBOX' => [], '[Gmail]/Sent Mail' => ['\\Sent'], '[Gmail]/Drafts' => ['\\Drafts'], '[Gmail]/Spam' => ['\\Junk'], '[Gmail]/Trash' => ['\\Trash'], '[Gmail]/All Mail' => ['\\All'], '[Gmail]/Starred' => ['\\Flagged']] as $path => $flags) {
            self::addFolder($address, $path, $flags);
        }
    }

    /**
     * A server without special-use flags (folders have to be chosen by hand).
     *
     * @param  list<string>  $paths
     */
    public static function plain(string $address, array $paths = ['INBOX', 'Sent', 'Drafts', 'Junk', 'Trash']): void
    {
        self::$store[$address] = ['folders' => [], 'failing' => null, 'idle' => false, 'log' => []];

        foreach ($paths as $path) {
            self::addFolder($address, $path, []);
        }
    }

    /**
     * @param  list<string>  $flags
     */
    public static function addFolder(string $address, string $path, array $flags, int $validity = 1): void
    {
        self::$store[$address]['folders'][$path] = ['flags' => $flags, 'validity' => $validity, 'next' => 1, 'messages' => []];
    }

    /**
     * Puts a message in a folder and returns its UID.
     *
     * @param  list<string>  $flags
     */
    public static function deliver(string $address, string $path, string $raw, array $flags = []): int
    {
        $uid = self::$store[$address]['folders'][$path]['next']++;
        self::$store[$address]['folders'][$path]['messages'][$uid] = ['raw' => $raw, 'flags' => $flags];

        return $uid;
    }

    /**
     * Gives a folder a new UIDVALIDITY (as a server does after rebuilding it): all UIDs start again.
     */
    public static function renumber(string $address, string $path, int $validity): void
    {
        $folder = self::$store[$address]['folders'][$path];
        $messages = array_values($folder['messages']);
        $folder['validity'] = $validity;
        $folder['messages'] = [];
        $folder['next'] = 1;

        foreach ($messages as $message) {
            $folder['messages'][$folder['next']++] = $message;
        }

        self::$store[$address]['folders'][$path] = $folder;
    }

    public static function failWith(string $address, ?string $reason): void
    {
        self::$store[$address]['failing'] = $reason;
    }

    public static function withoutIdle(string $address): void
    {
        self::$store[$address]['idle'] = false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function log(string $address): array
    {
        return self::$store[$address]['log'] ?? [];
    }

    /**
     * @return array<int, array{raw: string, flags: list<string>}>
     */
    public static function messagesIn(string $address, string $path): array
    {
        return self::$store[$address]['folders'][$path]['messages'] ?? [];
    }

    public function connect(): void
    {
        if (! isset(self::$store[$this->address])) {
            throw new MailServerException('No such mailbox on the test server.');
        }

        if (self::$store[$this->address]['failing'] !== null) {
            throw new MailServerException((string) self::$store[$this->address]['failing']);
        }

        $this->connected = true;
        self::$store[$this->address]['log'][] = ['action' => 'connect'];
    }

    public function disconnect(): void
    {
        $this->connected = false;
    }

    public function folders(): array
    {
        $this->assertConnected();

        return collect(self::$store[$this->address]['folders'])
            ->map(fn (array $folder, string $path): RemoteFolder => new RemoteFolder($path, $folder['flags']))
            ->values()->all();
    }

    public function uidValidity(string $path): int
    {
        return $this->folder($path)['validity'];
    }

    public function uidsSince(string $path, CarbonImmutable $since): array
    {
        $uids = [];

        foreach ($this->folder($path)['messages'] as $uid => $message) {
            $date = (new MailMimeParser)->parse($message['raw'], false)->getHeader(HeaderConsts::DATE)?->getDateTime();

            if ($date === null || CarbonImmutable::instance($date)->greaterThanOrEqualTo($since->startOfDay())) {
                $uids[] = $uid;
            }
        }

        return $uids;
    }

    public function uidsAfter(string $path, int $uid): array
    {
        if (self::$onListing !== null) {
            (self::$onListing)($path);
        }

        return array_values(array_filter(array_keys($this->folder($path)['messages']), fn (int $found): bool => $found > $uid));
    }

    public function fetch(string $path, int $uid): ?RemoteMessage
    {
        $message = $this->folder($path)['messages'][$uid] ?? null;
        self::$store[$this->address]['log'][] = ['action' => 'fetch', 'path' => $path, 'uid' => $uid];

        if (self::$onFetch !== null) {
            (self::$onFetch)($path, $uid);
        }

        if ($message === null) {
            return null;
        }

        if ((self::$unavailable["{$this->address}|{$path}|{$uid}"] ?? 0) > 0) {
            self::$unavailable["{$this->address}|{$path}|{$uid}"]--;

            return null;
        }

        // The same size limit as a real server: an oversized message is never handed over whole.
        if (RemoteMessage::exceeds(strlen($message['raw']))) {
            return RemoteMessage::tooLarge($uid, (string) preg_split('/\r?\n\r?\n/', $message['raw'], 2)[0], strlen($message['raw']), $message['flags']);
        }

        return new RemoteMessage($uid, $message['raw'], $message['flags']);
    }

    public function setFlags(string $path, int $uid, array $add, array $remove): void
    {
        $this->folder($path);

        if (! isset(self::$store[$this->address]['folders'][$path]['messages'][$uid])) {
            return;
        }

        $flags = self::$store[$this->address]['folders'][$path]['messages'][$uid]['flags'];
        $flags = array_values(array_unique(array_diff([...$flags, ...$add], $remove)));
        self::$store[$this->address]['folders'][$path]['messages'][$uid]['flags'] = $flags;
        self::$store[$this->address]['log'][] = ['action' => 'flags', 'path' => $path, 'uid' => $uid, 'add' => $add, 'remove' => $remove];
    }

    public function move(string $path, int $uid, string $toPath): ?int
    {
        $message = $this->folder($path)['messages'][$uid] ?? null;
        $this->folder($toPath);

        if ($message === null) {
            return null;
        }

        unset(self::$store[$this->address]['folders'][$path]['messages'][$uid]);
        $newUid = self::deliver($this->address, $toPath, $message['raw'], $message['flags']);
        self::$store[$this->address]['log'][] = ['action' => 'move', 'path' => $path, 'uid' => $uid, 'to' => $toPath];

        return $newUid;
    }

    public function append(string $path, string $raw, array $flags = []): ?int
    {
        $this->folder($path);
        $uid = self::deliver($this->address, $path, $raw, $flags);
        self::$store[$this->address]['log'][] = ['action' => 'append', 'path' => $path, 'uid' => $uid];

        return $uid;
    }

    public function supportsIdle(): bool
    {
        $this->assertConnected();

        return self::$store[$this->address]['idle'];
    }

    /**
     * The test server "announces" new mail once if there are messages above what the app has seen: tests call
     * deliver() before starting the listener, and the listener's sync picks them up.
     */
    public function idle(string $path, callable $onNewMail, int $seconds, callable $shouldStop): void
    {
        $this->folder($path);
        self::$store[$this->address]['log'][] = ['action' => 'idle', 'path' => $path];

        if (! $shouldStop()) {
            $onNewMail();
        }
    }

    /**
     * @return array{flags: list<string>, validity: int, next: int, messages: array<int, array{raw: string, flags: list<string>}>}
     */
    private function folder(string $path): array
    {
        $this->assertConnected();

        return self::$store[$this->address]['folders'][$path] ?? throw new MailServerException("The folder \"{$path}\" was not found on the server.");
    }

    private function assertConnected(): void
    {
        if (! $this->connected) {
            throw new MailServerException('Not connected.');
        }
    }
}
