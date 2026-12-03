<?php

declare(strict_types=1);

namespace App\Filament\Concerns;

use App\Models\Booking;
use App\Models\MailConversation;
use App\Models\Quotation;
use App\Services\MailCentre\ConversationLinks;
use Livewire\Attributes\Url;

/**
 * MAIL-03: "New booking" / "New quotation" from an Email Centre conversation. The form starts with the guest's
 * name and address from the email (or the linked guest), and the new record is linked to the conversation.
 * Only works for a conversation the user may open.
 */
trait StartsFromEmail
{
    #[Url(as: 'email_conversation')]
    public ?int $emailConversation = null;

    /** MAIL-06: also fill in the dates and guests the AI picked out of the email (staff check before saving). */
    #[Url(as: 'email_details')]
    public bool $useEmailDetails = false;

    protected function startingConversation(): ?MailConversation
    {
        if ($this->emailConversation === null) {
            return null;
        }

        $conversation = MailConversation::query()->with('guest')->find($this->emailConversation);

        return $conversation !== null && auth()->user()?->can('view', $conversation) ? $conversation : null;
    }

    /**
     * @return array{email: ?string, first_name: string, last_name: string}
     */
    protected function guestFromEmail(MailConversation $conversation): array
    {
        $guest = $conversation->guest;

        if ($guest !== null) {
            return ['email' => $guest->email, 'first_name' => (string) $guest->first_name, 'last_name' => (string) $guest->last_name];
        }

        $sender = app(ConversationLinks::class)->sender($conversation);

        return ['email' => $sender['email'], 'first_name' => $sender['first_name'], 'last_name' => $sender['last_name']];
    }

    /**
     * MAIL-06: the dates and party size picked out of the email, when asked for.
     *
     * @return array<string, mixed>
     */
    protected function detailsFromEmail(MailConversation $conversation): array
    {
        if (! $this->useEmailDetails) {
            return [];
        }

        $details = (array) ($conversation->ai_details ?? []);

        return array_filter([
            'arrival' => $details['arrival'] ?? null,
            'departure' => $details['departure'] ?? null,
            'adults' => $details['adults'] ?? null,
            'children' => $details['children'] ?? null,
        ], fn (mixed $value): bool => $value !== null);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    protected function prefillFromEmail(array $values): void
    {
        $this->form->fill([...$this->form->getRawState(), ...array_filter($values, fn (mixed $value): bool => filled($value))]);
    }

    protected function linkToEmail(Booking|Quotation $record): void
    {
        $conversation = $this->startingConversation();

        if ($conversation === null || ! auth()->user()->can('update', $conversation)) {
            return;
        }

        $links = app(ConversationLinks::class);
        $record instanceof Booking
            ? $links->linkBooking($conversation, $record, auth()->user())
            : $links->linkQuotation($conversation, $record, auth()->user());
    }
}
