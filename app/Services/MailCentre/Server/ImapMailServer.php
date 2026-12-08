<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

use App\Enums\MailSecurity;
use App\Models\Mailbox as MailboxRecord;
use App\Services\MailCentre\MailboxSync;
use Carbon\CarbonImmutable;
use DirectoryTree\ImapEngine\Exceptions\Exception as ImapException;
use DirectoryTree\ImapEngine\FolderInterface;
use DirectoryTree\ImapEngine\Mailbox;
use DirectoryTree\ImapEngine\MessageInterface;
use Throwable;

/**
 * MAIL-01: a real IMAP server (Gmail, Afrihost) through directorytree/imapengine. Messages are read with
 * BODY.PEEK, so syncing never marks anything read on the server.
 */
final class ImapMailServer implements MailServer
{
    private ?Mailbox $client = null;

    public function __construct(private readonly MailboxRecord $mailbox) {}

    public function connect(): void
    {
        if ($this->client?->connected()) {
            return;
        }

        $this->client = new Mailbox([
            'host' => $this->mailbox->imap_host,
            'port' => $this->mailbox->imap_port,
            'username' => (string) $this->mailbox->username,
            'password' => (string) $this->mailbox->password,
            'encryption' => match ($this->mailbox->imap_security) {
                MailSecurity::Ssl => 'ssl',
                MailSecurity::StartTls => 'starttls',
                default => null,
            },
            'validate_cert' => true,
            'timeout' => MailboxSync::SERVER_ANSWER_SECONDS,
        ]);

        try {
            $this->client->connect();
        } catch (Throwable $exception) {
            $this->client = null;

            throw new MailServerException($this->describe($exception), previous: $exception);
        }
    }

    public function disconnect(): void
    {
        try {
            $this->client?->disconnect();
        } catch (Throwable) {
            // The connection is being closed anyway.
        }

        $this->client = null;
    }

    public function folders(): array
    {
        return $this->guard(fn (): array => $this->client()->folders()->get()
            ->map(fn (FolderInterface $folder): RemoteFolder => new RemoteFolder($folder->path(), array_values($folder->flags())))
            ->values()->all());
    }

    public function uidValidity(string $path): int
    {
        return $this->guard(fn (): int => (int) ($this->folder($path)->status()['UIDVALIDITY'] ?? 0));
    }

    public function uidsSince(string $path, CarbonImmutable $since): array
    {
        return $this->guard(fn (): array => $this->folder($path)->messages()->since($since)->uids()
            ->map(fn (mixed $uid): int => (int) $uid)->sort()->values()->all());
    }

    public function uidsAfter(string $path, int $uid): array
    {
        // "n:*" always returns the newest message, even when its UID is lower, so filter again.
        return $this->guard(fn (): array => $this->folder($path)->messages()->uid($uid + 1, INF)->uids()
            ->map(fn (mixed $found): int => (int) $found)->filter(fn (int $found): bool => $found > $uid)->sort()->values()->all());
    }

    /** How much of an oversized email's headers is kept for the notice shown to staff. */
    private const NOTICE_HEADER_BYTES = 65_536;

    public function fetch(string $path, int $uid): ?RemoteMessage
    {
        return $this->guard(function () use ($path, $uid): ?RemoteMessage {
            // OPS-MEM: only the size and flags are asked for first, nothing of the message itself.
            $light = $this->folder($path)->messages()->leaveUnread()->withFlags()->withSize()->find($uid);

            if (! $light instanceof MessageInterface) {
                return null;
            }

            if (RemoteMessage::exceeds($light->size())) {
                // A server that will not say how large a message is gets nothing more asked of it: not even the
                // headers are fetched on trust. Where the size is known, the headers alone are fetched for the notice.
                $head = $light->size() === null
                    ? ''
                    : (string) $this->folder($path)->messages()->leaveUnread()->withHeaders()->find($uid)?->head();

                // R4-04: only the start of the headers is kept for the notice. The mail library reads them whole
                // from the server first; mail servers limit their size, this site cannot.
                return RemoteMessage::tooLarge($uid, substr($head, 0, self::NOTICE_HEADER_BYTES), $light->size(), array_values($light->flags()));
            }

            $message = $this->folder($path)->messages()->leaveUnread()->withHeaders()->withBody()->withFlags()->find($uid);

            return $message instanceof MessageInterface
                ? new RemoteMessage($uid, (string) $message, array_values($message->flags()))
                : null;
        });
    }

    public function setFlags(string $path, int $uid, array $add, array $remove): void
    {
        $this->guard(function () use ($path, $uid, $add, $remove): void {
            $message = $this->folder($path)->messages()->leaveUnread()->withFlags()->find($uid);

            if (! $message instanceof MessageInterface) {
                return;
            }

            foreach ($add as $flag) {
                $message->flag($flag, '+');
            }

            foreach ($remove as $flag) {
                $message->flag($flag, '-');
            }
        });
    }

    public function move(string $path, int $uid, string $toPath): ?int
    {
        return $this->guard(function () use ($path, $uid, $toPath): ?int {
            $message = $this->folder($path)->messages()->leaveUnread()->withFlags()->find($uid);

            return $message instanceof MessageInterface ? $message->move($toPath, expunge: true) : null;
        });
    }

    public function append(string $path, string $raw, array $flags = []): ?int
    {
        return $this->guard(fn (): ?int => $this->folder($path)->messages()->append($raw, $flags));
    }

    public function supportsIdle(): bool
    {
        return $this->guard(fn (): bool => in_array('IDLE', $this->client()->capabilities(), true));
    }

    public function idle(string $path, callable $onNewMail, int $seconds, callable $shouldStop): void
    {
        $stopAt = CarbonImmutable::now()->addSeconds($seconds);

        $this->guard(fn () => $this->folder($path)->idle(
            fn () => $onNewMail(),
            timeout: fn () => ($shouldStop() || CarbonImmutable::now()->greaterThanOrEqualTo($stopAt)) ? false : min($seconds, 60),
        ));
    }

    private function client(): Mailbox
    {
        if ($this->client === null) {
            $this->connect();
        }

        /** @var Mailbox */
        return $this->client;
    }

    private function folder(string $path): FolderInterface
    {
        $folder = $this->client()->folders()->find($path);

        if ($folder === null) {
            throw new MailServerException("The folder \"{$path}\" was not found on the server.");
        }

        return $folder;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $call
     * @return T
     */
    private function guard(callable $call): mixed
    {
        try {
            return $call();
        } catch (MailServerException $exception) {
            throw $exception;
        } catch (ImapException|Throwable $exception) {
            throw new MailServerException($this->describe($exception), previous: $exception);
        }
    }

    /**
     * A short reason without anything secret (the library never puts the password in its messages,
     * but the text is trimmed and kept to one line anyway).
     */
    private function describe(Throwable $exception): string
    {
        $message = trim(preg_replace('/\s+/', ' ', $exception->getMessage()) ?? '');
        $password = (string) $this->mailbox->password;

        if ($password !== '') {
            $message = str_replace($password, '********', $message);
        }

        return mb_substr($message !== '' ? $message : class_basename($exception), 0, 300);
    }
}
