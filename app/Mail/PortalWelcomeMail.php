<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Str;

/**
 * GST-05: the guest-portal link, emailed at check-in as well as by SMS/WhatsApp (email is free and
 * works without an SMS provider). The link signs the guest in for this stay only and expires after
 * check-out. Listed in the Emails section without its contents, as it works like a sign-in link.
 */
class PortalWelcomeMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Booking $booking, public readonly string $portalLink) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Welcome to Lodge@Nyala: your guest portal');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.portal-welcome', with: [
            'name' => Str::before(trim($this->booking->lead_guest_name), ' '),
            'portalLink' => $this->portalLink,
        ]);
    }
}
