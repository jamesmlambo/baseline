<?php

declare(strict_types=1);

namespace App\Services\MailCentre\Server;

use App\Enums\MailSecurity;
use App\Models\Mailbox;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\Smtp\EsmtpTransport;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\RawMessage;

/**
 * MAIL-02: the SMTP connection of a mailbox. With the fake servers on (automated tests) or a fake mailbox,
 * nothing leaves the app: the message is kept in memory so tests can read it.
 */
class MailTransports
{
    /** @var list<array{mailbox: string, raw: string, recipients: list<string>}> */
    private static array $sent = [];

    public function for(Mailbox $mailbox): TransportInterface
    {
        if ($mailbox->driver === Mailbox::DRIVER_FAKE || config('mail_centre.fake_servers') === true) {
            return $this->fake($mailbox);
        }

        $transport = new EsmtpTransport((string) $mailbox->smtp_host, (int) $mailbox->smtp_port, $mailbox->smtp_security === MailSecurity::Ssl);

        if ($mailbox->smtp_security === MailSecurity::None) {
            $transport->setAutoTls(false);
        } elseif ($mailbox->smtp_security === MailSecurity::StartTls) {
            $transport->setRequireTls(true);
        }

        $transport->setUsername((string) $mailbox->username);
        $transport->setPassword((string) $mailbox->password);

        return $transport;
    }

    /**
     * @return list<array{mailbox: string, raw: string, recipients: list<string>}>
     */
    public static function sent(): array
    {
        return self::$sent;
    }

    public static function reset(): void
    {
        self::$sent = [];
    }

    private function fake(Mailbox $mailbox): TransportInterface
    {
        return new class($mailbox->address) implements TransportInterface
        {
            public function __construct(private readonly string $address) {}

            public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
            {
                $envelope ??= Envelope::create($message);
                $sent = new SentMessage($message, $envelope);
                MailTransports::record($this->address, $sent->toString(), array_map(fn ($address): string => $address->getAddress(), $envelope->getRecipients()));

                return $sent;
            }

            public function __toString(): string
            {
                return 'fake://'.$this->address;
            }
        };
    }

    /**
     * @param  list<string>  $recipients
     *
     * @internal used by the fake transport
     */
    public static function record(string $mailbox, string $raw, array $recipients): void
    {
        self::$sent[] = ['mailbox' => $mailbox, 'raw' => $raw, 'recipients' => $recipients];
    }
}
