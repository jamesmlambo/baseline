<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Filament\Resources\Bookings\BookingResource;
use App\Models\Booking;
use App\Models\BookingRoom;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells reception that a booking is confirmed (MSG-03): who booked, when, which rooms and what
 * was paid. Contact details and ID stay in the admin area, which the email links to.
 */
class NewConfirmedBooking extends Notification
{
    public function __construct(public readonly Booking $booking) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;
        $rooms = $booking->activeBookingRooms()->with('accommodationType')->get();
        $nights = $booking->nights();
        $adults = (int) $rooms->sum('adults');
        $children = (int) $rooms->sum('children');
        $roomNames = $rooms->map(fn (BookingRoom $room): string => $room->accommodationType->name)->countBy()
            ->map(fn (int $count, string $name): string => $count > 1 ? "{$count} × {$name}" : $name)
            ->implode(', ');
        $lastPayment = $booking->payments()->latest('id')->first();

        $guests = $adults.' '.str('adult')->plural($adults).($children > 0 ? ', '.$children.' '.str('child')->plural($children) : '');

        return (new MailMessage)
            ->subject("New confirmed booking: {$booking->lead_guest_name} ({$booking->reference})")
            ->greeting('New confirmed booking')
            ->line("**{$booking->lead_guest_name}** has made a booking, and it is confirmed.")
            ->line("**Reference:** {$booking->reference}")
            ->line('**Stay:** '.$booking->arrival_date->format('D j M Y').' to '.$booking->departure_date->format('D j M Y')." ({$nights} ".str('night')->plural($nights).')')
            ->lineIf($roomNames !== '', "**Room:** {$roomNames}")
            ->lineIf($adults > 0, "**Guests:** {$guests}")
            ->line('**Paid:** '.$booking->paidTotal()->format().' of '.$booking->total_cents->format().($lastPayment?->method ? ' ('.$lastPayment->method->label().')' : ''))
            ->action('Open the booking', BookingResource::getUrl('view', ['record' => $booking], panel: 'admin'))
            ->salutation('Lodge@Nyala booking system');
    }
}
