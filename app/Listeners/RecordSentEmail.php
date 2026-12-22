<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceived;
use App\Mail\BreakfastLinkMail;
use App\Mail\DailyReportMail;
use App\Mail\InvoiceMail;
use App\Mail\PortalCodeMail;
use App\Mail\PortalWelcomeMail;
use App\Mail\QuotationMail;
use App\Models\SentEmail;
use App\Notifications\GuestRequestEscalated;
use App\Notifications\MessagingSpendAlert;
use App\Notifications\NewConfirmedBooking;
use App\Notifications\NewWebsiteEnquiry;
use App\Notifications\StaffAlert;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Part\DataPart;
use Throwable;

/**
 * Keeps a copy of every email the system sends, for the admin Emails section. Recording never
 * stops an email: a failure here is logged and the send goes ahead.
 */
class RecordSentEmail
{
    /**
     * @var array<class-string, string>
     */
    private const KINDS = [
        InvoiceMail::class => 'invoice',
        QuotationMail::class => 'quotation',
        BookingReceived::class => 'booking_received',
        BookingConfirmedMail::class => 'booking_confirmed',
        DailyReportMail::class => 'daily_report',
        NewWebsiteEnquiry::class => 'enquiry',
        NewConfirmedBooking::class => 'reception_booking',
        PortalCodeMail::class => 'portal',
        PortalWelcomeMail::class => 'portal',
        BreakfastLinkMail::class => 'portal',
        StaffAlert::class => 'staff_alert',
        GuestRequestEscalated::class => 'staff_alert',
        MessagingSpendAlert::class => 'staff_alert',
    ];

    public function handle(MessageSent $event): void
    {
        try {
            $this->record($event);
        } catch (Throwable $exception) {
            Log::warning('Could not record a sent email.', ['error' => $exception->getMessage()]);
        }
    }

    private function record(MessageSent $event): void
    {
        $message = $event->message;
        $class = $event->data['__laravel_mailable'] ?? $event->data['__laravel_notification'] ?? null;
        $kind = $class !== null ? (self::KINDS[$class] ?? null) : null;

        // Emails the system did not write itself (password resets, sign-in codes) carry one-time links:
        // they are listed, but their contents are not kept.
        $kind ??= $class !== null && ! str_starts_with($class, 'App\\') ? 'account' : 'other';
        // Guest-portal emails carry a sign-in code or link, so their contents are not kept either.
        $keepContent = ! in_array($kind, ['account', 'portal'], true);

        $addresses = fn (array $list): string => implode(', ', array_map(fn (Address $address): string => $address->getAddress(), $list));
        $related = collect($event->data)->first(fn (mixed $value): bool => $value instanceof Model && $value->exists);

        SentEmail::query()->create([
            'kind' => $kind,
            'mailable' => $class,
            'subject' => $message->getSubject(),
            'recipients' => $addresses($message->getTo()),
            'cc' => $message->getCc() !== [] ? $addresses($message->getCc()) : null,
            'html_body' => $keepContent ? $this->asString($message->getHtmlBody()) : null,
            'text_body' => $keepContent ? $this->asString($message->getTextBody()) : null,
            'attachments' => array_values(array_map(
                fn (DataPart $part): string => $part->getFilename() ?? 'attachment',
                $message->getAttachments(),
            )) ?: null,
            'related_type' => $related?->getMorphClass(),
            'related_id' => $related?->getKey(),
            'sent_by' => auth()->id(),
            'sent_at' => now(),
        ]);
    }

    private function asString(mixed $body): ?string
    {
        return match (true) {
            is_string($body) => $body,
            is_resource($body) => (string) stream_get_contents($body),
            default => null,
        };
    }
}
