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
 * Custom breakfast (client, 22 Dec 2026): the guest's breakfast link, emailed by reception. The link opens the
 * breakfast form for this stay without a sign-in, so the Emails section lists it without its contents.
 */
class BreakfastLinkMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Booking $booking, public readonly string $breakfastLink, public readonly string $cutoffTime) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Choose your breakfast at Lodge@Nyala');
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.breakfast-link', with: [
            'name' => Str::before(trim($this->booking->lead_guest_name), ' '),
            'breakfastLink' => $this->breakfastLink,
            'cutoffTime' => $this->cutoffTime,
        ]);
    }
}
