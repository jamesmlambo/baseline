<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\BookingStatus;
use App\Mail\BreakfastLinkMail;
use App\Models\Booking;
use App\Models\BreakfastOrder;
use App\Models\Setting;
use App\Support\BreakfastMenu;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use InvalidArgumentException;

/**
 * Custom breakfast ordering (client, 22 Dec 2026). A booking may order for each morning of its stay (the day after
 * each night, up to the departure day) until the cut-off at 22:00 the evening before; until then the guest can change
 * the order. One plate per guest; anyone staying may order and reception checks what was paid for.
 */
class BreakfastOrders
{
    public const TIMEZONE = 'Africa/Johannesburg';

    public const MAX_PLATES = 12;

    public const MAX_NOTE_LENGTH = 500;

    public function cutoffTime(): string
    {
        $time = Setting::get('breakfast.order_cutoff');

        return is_string($time) && preg_match('/^\d{2}:\d{2}/', $time) === 1 ? substr($time, 0, 5) : '22:00';
    }

    /**
     * When orders for [morning] close: the cut-off time on the evening before.
     */
    public function cutoffFor(CarbonImmutable $morning): CarbonImmutable
    {
        [$hour, $minute] = array_map('intval', explode(':', $this->cutoffTime()));

        return CarbonImmutable::parse($morning->toDateString(), self::TIMEZONE)->subDay()->setTime($hour, $minute);
    }

    public function canOrder(Booking $booking): bool
    {
        return in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::CheckedIn], true);
    }

    /**
     * The mornings of the stay that can still be ordered for at [now], earliest first.
     *
     * @return list<CarbonImmutable>
     */
    public function openMornings(Booking $booking, ?CarbonImmutable $now = null): array
    {
        if (! $this->canOrder($booking)) {
            return [];
        }

        $now ??= CarbonImmutable::now();
        $mornings = [];
        $morning = CarbonImmutable::parse($booking->arrival_date->toDateString(), self::TIMEZONE)->addDay();
        $last = CarbonImmutable::parse($booking->departure_date->toDateString(), self::TIMEZONE);

        // A guest still checked in after the booked departure (a late check-out not yet recorded) can order for tomorrow.
        if ($booking->status === BookingStatus::CheckedIn) {
            $tomorrow = CarbonImmutable::parse($now->setTimezone(self::TIMEZONE)->toDateString(), self::TIMEZONE)->addDay();
            $last = $last->max($tomorrow);
        }

        for (; $morning->lessThanOrEqualTo($last); $morning = $morning->addDay()) {
            if ($now->lessThan($this->cutoffFor($morning))) {
                $mornings[] = $morning;
            }
        }

        return $mornings;
    }

    /**
     * How many plates the form offers: everyone on the booking's rooms (at least one).
     */
    public function guestsStaying(Booking $booking): int
    {
        $guests = (int) $booking->activeBookingRooms->sum(fn ($room): int => (int) $room->adults + (int) $room->children);

        return max(1, min(self::MAX_PLATES, $guests));
    }

    /**
     * Save (or replace) the order for one morning.
     *
     * @param  list<array<string, mixed>>  $plates
     */
    public function submit(Booking $booking, string $servedOn, array $plates, ?string $notes, string $source, ?CarbonImmutable $now = null): BreakfastOrder
    {
        $now ??= CarbonImmutable::now();

        if (! $this->canOrder($booking)) {
            throw new InvalidArgumentException('Breakfast can only be ordered for a confirmed stay.');
        }

        $morning = collect($this->openMornings($booking, $now))->first(fn (CarbonImmutable $day): bool => $day->toDateString() === $servedOn);

        if ($morning === null) {
            throw new InvalidArgumentException("Breakfast for that morning can no longer be ordered or changed: orders close at {$this->cutoffTime()} the evening before.");
        }

        if ($plates === [] || count($plates) > $this->guestsStaying($booking)) {
            throw new InvalidArgumentException('Please fill in a breakfast for each guest, up to '.$this->guestsStaying($booking).'.');
        }

        $clean = array_map(fn (array $plate, int $index): array => BreakfastMenu::plate($plate, $index + 1), $plates, array_keys($plates));
        $notes = $notes !== null ? trim(mb_substr($notes, 0, self::MAX_NOTE_LENGTH)) : null;

        return DB::transaction(fn (): BreakfastOrder => BreakfastOrder::query()->updateOrCreate(
            ['booking_id' => $booking->id, 'served_on' => $morning->toDateString()],
            ['plates' => $clean, 'notes' => $notes !== '' ? $notes : null, 'source' => $source, 'submitted_at' => $now],
        ));
    }

    /**
     * The link a guest is sent (WhatsApp) or opens from the portal or the TV QR code. Valid until noon the day after
     * departure.
     */
    public function linkFor(Booking $booking, ?string $morning = null, string $via = BreakfastOrder::SOURCE_LINK): string
    {
        $lastMorning = collect($this->openMornings($booking))->last();
        $expires = CarbonImmutable::parse(($lastMorning ?? $booking->departure_date)->toDateString(), self::TIMEZONE)->max(
            CarbonImmutable::parse($booking->departure_date->toDateString(), self::TIMEZONE),
        )->addDay()->setTime(12, 0);

        return URL::temporarySignedRoute('breakfast.show', $expires, array_filter([
            'booking' => $booking->id,
            'morning' => $morning,
            'via' => $via !== BreakfastOrder::SOURCE_LINK ? $via : null,
        ]));
    }

    /**
     * Stays that can still order a breakfast, for reception to send the link to: confirmed or checked in, with a
     * morning still open, soonest arrival first.
     *
     * @return Collection<int, Booking>
     */
    public function staysToInvite(?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();

        return Booking::query()
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::CheckedIn])
            ->where(fn ($query) => $query->where('status', BookingStatus::CheckedIn)
                ->orWhereDate('departure_date', '>=', $now->setTimezone(self::TIMEZONE)->toDateString()))
            ->with('activeBookingRooms.room')
            ->orderBy('arrival_date')
            ->get()
            ->filter(fn (Booking $booking): bool => $this->openMornings($booking, $now) !== [])
            ->values();
    }

    public function emailLink(Booking $booking, string $email): void
    {
        Mail::to($email)->send(new BreakfastLinkMail($booking, $this->linkFor($booking), $this->cutoffTime()));
    }

    public function whatsAppText(Booking $booking): string
    {
        $name = strtok((string) $booking->lead_guest_name, ' ') ?: 'there';

        return "Hi {$name}, choose your Lodge@Nyala breakfast here:\n".$this->linkFor($booking)
            ."\nPlease order by {$this->cutoffTime()} the evening before. You can change it until then.";
    }
}
