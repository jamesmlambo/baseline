<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * GST-02: the 6-digit guest-portal sign-in code, emailed to the booking's email address as well as sent
 * by SMS (email is free and works without an SMS provider). Listed in the Emails section without its
 * contents, so the code is never stored.
 */
class PortalCodeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $code, public readonly int $minutes) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your Lodge@Nyala guest portal code');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal-code', with: [
            'code' => $this->code,
            'minutes' => $this->minutes,
        ]);
    }
}
