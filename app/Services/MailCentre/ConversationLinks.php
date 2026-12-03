<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Models\Booking;
use App\Models\Guest;
use App\Models\Invoice;
use App\Models\MailConversation;
use App\Models\Quotation;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * MAIL-03: the guest panel beside a conversation: who wrote (the sender), the linked guest, their bookings,
 * quotations and invoices, and linking or creating them. Every change is in the activity log.
 */
final class ConversationLinks
{
    /**
     * The guest's address and name as the email gave them (the first email received in the conversation).
     *
     * @return array{email: ?string, name: ?string, first_name: string, last_name: string}
     */
    public function sender(MailConversation $conversation): array
    {
        $message = $conversation->messages()->where('is_outgoing', false)->orderBy('sent_at')->orderBy('id')->first()
            ?? $conversation->messages()->orderBy('sent_at')->first();

        if ($message === null) {
            return ['email' => null, 'name' => null, 'first_name' => '', 'last_name' => ''];
        }

        if ($message->is_outgoing) {
            $email = $message->to_addresses[0]['email'] ?? null;
            $name = $message->to_addresses[0]['name'] ?? null;
        } else {
            $email = ($message->reply_to[0]['email'] ?? null) ?: $message->from_address;
            $name = $message->from_name;
        }

        $name = trim((string) $name);
        $first = $name !== '' ? (string) Str::of($name)->before(' ') : '';
        $last = $name !== '' && str_contains($name, ' ') ? trim((string) Str::of($name)->after(' ')) : '';

        return ['email' => $email !== null ? strtolower((string) $email) : null, 'name' => $name !== '' ? $name : null, 'first_name' => $first, 'last_name' => $last];
    }

    /**
     * @return Collection<int, Booking>
     */
    public function bookings(MailConversation $conversation): Collection
    {
        if ($conversation->guest_id === null) {
            return $conversation->booking !== null ? collect([$conversation->booking]) : collect();
        }

        return Booking::query()->where('guest_id', $conversation->guest_id)
            ->orWhere('id', $conversation->booking_id)
            ->orderByDesc('arrival_date')->limit(6)->get();
    }

    /**
     * @return Collection<int, Quotation>
     */
    public function quotations(MailConversation $conversation): Collection
    {
        return Quotation::query()
            ->where(fn ($query) => $query->when($conversation->guest_id !== null, fn ($q) => $q->where('guest_id', $conversation->guest_id))
                ->orWhere('id', $conversation->quotation_id)
                ->when($conversation->booking_id !== null, fn ($q) => $q->orWhere('booking_id', $conversation->booking_id)))
            ->latest('id')->limit(6)->get();
    }

    /**
     * @return Collection<int, Invoice>
     */
    public function invoices(MailConversation $conversation): Collection
    {
        if ($conversation->guest_id === null && $conversation->booking_id === null) {
            return collect();
        }

        return Invoice::query()
            ->where(fn ($query) => $query->when($conversation->guest_id !== null, fn ($q) => $q->where('guest_id', $conversation->guest_id))
                ->when($conversation->booking_id !== null, fn ($q) => $q->orWhere('booking_id', $conversation->booking_id)))
            ->latest('id')->limit(6)->get();
    }

    public function linkGuest(MailConversation $conversation, ?Guest $guest, User $by): void
    {
        $conversation->forceFill(['guest_id' => $guest?->id])->save();
        $this->log($conversation, $by, $guest !== null ? 'guest_linked' : 'guest_unlinked', $guest !== null ? 'Linked to guest' : 'Guest link removed');
    }

    public function linkBooking(MailConversation $conversation, ?Booking $booking, User $by): void
    {
        $conversation->forceFill([
            'booking_id' => $booking?->id,
            'guest_id' => $conversation->guest_id ?? $booking?->guest_id,
        ])->save();

        $this->log($conversation, $by, $booking !== null ? 'booking_linked' : 'booking_unlinked', $booking !== null ? 'Linked to booking '.$booking->reference : 'Booking link removed');
    }

    public function linkQuotation(MailConversation $conversation, Quotation $quotation, User $by): void
    {
        $conversation->forceFill([
            'quotation_id' => $quotation->id,
            'guest_id' => $conversation->guest_id ?? $quotation->guest_id,
        ])->save();

        $this->log($conversation, $by, 'quotation_linked', 'Linked to quotation '.$quotation->number);
    }

    /**
     * Creates the guest from the sender, unless exactly one guest already has that address (then that guest is
     * linked instead, so no duplicate is made).
     */
    public function createGuest(MailConversation $conversation, string $firstName, string $lastName, ?string $email, User $by): Guest
    {
        $hash = Guest::lookupHash('email', $email);
        $existing = $hash !== null ? Guest::query()->where('email_hash', $hash)->limit(2)->get() : collect();

        $guest = $existing->count() === 1
            ? $existing->first()
            : Guest::query()->create(['first_name' => trim($firstName), 'last_name' => trim($lastName), 'email' => $email !== null ? strtolower(trim($email)) : null]);

        $this->linkGuest($conversation, $guest, $by);

        return $guest;
    }

    private function log(MailConversation $conversation, User $by, string $event, string $description): void
    {
        activity('email_centre')->performedOn($conversation)->causedBy($by)->event($event)->log($description);
    }
}
