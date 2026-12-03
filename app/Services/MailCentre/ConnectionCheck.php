<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Models\Mailbox;
use App\Services\MailCentre\Server\MailServerFactory;
use App\Services\MailCentre\Server\MailTransports;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Throwable;

/**
 * MAIL-01: "Test connection" in Mailbox settings. Logs in to IMAP (and lists the folders) and to SMTP without
 * sending anything. Errors never contain the password. With the fake servers on (automated tests) SMTP is not
 * contacted.
 */
final class ConnectionCheck
{
    public function __construct(private readonly MailServerFactory $servers, private readonly MailTransports $transports) {}

    /**
     * @return array{imap: ?string, smtp: ?string, folders: list<string>} null means it worked, otherwise the error
     */
    public function check(Mailbox $mailbox): array
    {
        return [...$this->imap($mailbox), 'smtp' => $this->smtp($mailbox)];
    }

    /**
     * @return array{imap: ?string, folders: list<string>}
     */
    public function imap(Mailbox $mailbox): array
    {
        $server = $this->servers->for($mailbox);

        try {
            $server->connect();
            $folders = array_map(fn ($folder): string => $folder->path, $server->folders());

            return ['imap' => null, 'folders' => array_values($folders)];
        } catch (Throwable $exception) {
            return ['imap' => $this->safe($exception->getMessage(), $mailbox), 'folders' => []];
        } finally {
            try {
                $server->disconnect();
            } catch (Throwable) {
            }
        }
    }

    public function smtp(Mailbox $mailbox): ?string
    {
        if ($mailbox->driver === Mailbox::DRIVER_FAKE || config('mail_centre.fake_servers') === true) {
            return null;
        }

        try {
            $transport = $this->transports->for($mailbox);

            if (! $transport instanceof EsmtpTransport) {
                return null;
            }

            $transport->start();
            $transport->stop();

            return null;
        } catch (Throwable $exception) {
            return $this->safe($exception->getMessage(), $mailbox);
        }
    }

    private function safe(string $message, Mailbox $mailbox): string
    {
        $password = (string) $mailbox->password;

        if ($password !== '') {
            $message = str_replace([$password, base64_encode($password)], '********', $message);
        }

        return mb_substr(trim($message), 0, 300);
    }
}
