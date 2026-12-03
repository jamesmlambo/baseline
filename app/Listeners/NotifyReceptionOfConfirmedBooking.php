<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\BookingConfirmed;
use App\Models\Setting;
use App\Notifications\NewConfirmedBooking;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * Emails reception (setting "booking.reception_email") whenever a booking is confirmed, for example
 * after a successful online payment. A failed email never undoes or blocks the confirmation.
 */
class NotifyReceptionOfConfirmedBooking
{
    public function handle(BookingConfirmed $event): void
    {
        $inbox = Setting::get('booking.reception_email');

        if (! is_string($inbox) || ! filter_var($inbox, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            Notification::route('mail', $inbox)->notify(new NewConfirmedBooking($event->booking));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
