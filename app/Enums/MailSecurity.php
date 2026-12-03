<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-01: how the app talks to a mail server. SSL/TLS from the first byte (IMAP 993, SMTP 465),
 * STARTTLS (SMTP 587) or, only for local test servers, none.
 */
enum MailSecurity: string
{
    case Ssl = 'ssl';
    case StartTls = 'starttls';
    case None = 'none';

    public function label(): string
    {
        return match ($this) {
            self::Ssl => 'SSL/TLS',
            self::StartTls => 'STARTTLS',
            self::None => 'None (local testing only)',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
