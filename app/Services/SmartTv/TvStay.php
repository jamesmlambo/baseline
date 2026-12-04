<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\PaymentRecordStatus;
use App\Models\Booking;
use App\Models\DocumentLine;
use App\Models\GuestRequest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\TvDevice;
use App\Services\Finance\InvoiceDelivery;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Throwable;

/**
 * TV-13: My Stay. Dates, nights left and the bill come from the booking and its invoices, exactly as the guest
 * portal shows them. The TV never takes a payment: "Pay on your phone" is the room's portal QR code, where the
 * guest signs in with a code sent to their phone. Asking for more nights or a late checkout only tells reception;
 * nothing is changed automatically.
 */
final class TvStay
{
    public const MAX_EXTRA_NIGHTS = 7;

    /** One statement email per stay in this many minutes, however often the button is pressed. */
    public const STATEMENT_COOLDOWN_MINUTES = 10;

    /**
     * @return array<string, mixed>
     */
    public function payload(TvDevice $device, Booking $stay): array
    {
        $today = CarbonImmutable::now('Africa/Johannesburg')->startOfDay();
        $departure = CarbonImmutable::parse($stay->departure_date->toDateString(), 'Africa/Johannesburg');
        $balance = $stay->balanceDue();
        $credited = $stay->creditedTotal();

        $charges = [];
        foreach ($stay->invoices()->whereNull('voided_at')->with('lines')->get() as $invoice) {
            /** @var Invoice $invoice */
            foreach ($invoice->lines as $line) {
                /** @var DocumentLine $line */
                $quantity = (float) $line->quantity;
                $charges[] = [
                    'label' => $line->description.($quantity !== 1.0 ? ' × '.rtrim(rtrim((string) $line->quantity, '0'), '.') : ''),
                    'amount' => $line->total_cents->format(),
                ];
            }
            if (! $invoice->tax_cents->isZero()) {
                $charges[] = ['label' => 'VAT', 'amount' => $invoice->tax_cents->format()];
            }
        }
        if (! $credited->isZero()) {
            $charges[] = ['label' => 'Credits', 'amount' => '−'.$credited->format()];
        }

        return [
            'arrival' => $stay->arrival_date->format('D j M'),
            'departure' => $stay->departure_date->format('D j M'),
            'check_out_time' => $this->checkOutTime(),
            'nights' => $stay->nights(),
            'nights_left' => max(0, (int) $today->diffInDays($departure, false)),
            'charges' => $charges,
            'payments' => $stay->payments()->where('status', PaymentRecordStatus::Succeeded)->get()
                ->map(fn (Payment $payment): array => ['label' => 'Paid, '.$payment->method->label(), 'amount' => '−'.$payment->refundableAmount()->format()])
                ->values()->all(),
            'total' => $stay->owedTotal()->format(),
            'paid' => $stay->paidTotal()->format(),
            'balance' => Money::cents(max(0, $balance->cents))->format(),
            'settled' => $balance->cents <= 0,
            'awaiting_verification' => $stay->payments()->where('status', PaymentRecordStatus::PendingVerification)->exists(),
            // The room's portal QR identifies the room only; the guest proves who they are on their phone.
            'pay_qr' => $balance->cents > 0 && $device->room !== null ? TvInfo::qrRows($device->room->portalUrl()) : [],
            'can_email_statement' => $stay->currentInvoice() !== null && $this->emailFor($stay) !== null,
            'max_extra_nights' => self::MAX_EXTRA_NIGHTS,
        ];
    }

    /**
     * Emails the current invoice to the address on the booking (never one typed on the TV). A repeat of the same
     * press is answered as sent; a new press within the cooldown is refused.
     */
    public function emailStatement(TvDevice $device, Booking $stay, string $key): void
    {
        $pressKey = 'tv-statement:'.$device->id.':'.$key;

        if (Cache::has($pressKey)) {
            return;
        }

        $invoice = $stay->currentInvoice();
        $email = $this->emailFor($stay);

        if ($invoice === null || $email === null) {
            throw new InvalidArgumentException('There is no statement to email yet. Please ask reception.');
        }

        if (! Cache::add('tv-statement-stay:'.$stay->id, true, now()->addMinutes(self::STATEMENT_COOLDOWN_MINUTES))) {
            throw new InvalidArgumentException('Your statement was emailed a few minutes ago. Please check your inbox.');
        }

        try {
            app(InvoiceDelivery::class)->email($invoice, $email, message: 'Sent at your request from the TV in your room.');
        } catch (Throwable $exception) {
            Cache::forget('tv-statement-stay:'.$stay->id);
            report($exception);

            throw new InvalidArgumentException('The statement could not be emailed just now. Please ask reception.');
        }

        Cache::put($pressKey, true, now()->addDay());
    }

    /**
     * Tells reception the guest would like more nights or a late checkout. It is a guest request like any other,
     * so it shows on the reception screens; the booking itself is not touched.
     *
     * @return array{request: GuestRequest, created: bool}
     */
    public function askReception(TvDevice $device, Booking $stay, string $kind, ?int $nights, string $key): array
    {
        $idempotencyKey = 'tv-'.$device->id.'-'.$key;
        $existing = GuestRequest::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            if ($existing->booking_id !== $stay->id) {
                throw new InvalidArgumentException('That action belongs to another stay.');
            }

            return ['request' => $existing, 'created' => false];
        }

        $nights = max(1, min(self::MAX_EXTRA_NIGHTS, (int) $nights));
        $details = match ($kind) {
            'extend' => 'Would like to stay '.$nights.' more '.($nights === 1 ? 'night' : 'nights').' (please confirm with the guest)',
            'late_checkout' => 'Would like a late checkout (please confirm with the guest)',
            default => throw new InvalidArgumentException('Please choose what to ask for.'),
        };

        try {
            $request = GuestRequest::query()->create([
                'booking_id' => $stay->id,
                'room_id' => $device->room_id,
                'type' => GuestRequestType::Other,
                'status' => GuestRequestStatus::New,
                'details' => $details,
                'source' => GuestRequest::SOURCE_TV,
                'tv_device_id' => $device->id,
                'idempotency_key' => $idempotencyKey,
            ]);
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            return ['request' => GuestRequest::query()->where('idempotency_key', $idempotencyKey)->firstOrFail(), 'created' => false];
        }

        return ['request' => $request, 'created' => true];
    }

    private function emailFor(Booking $stay): ?string
    {
        $email = $stay->guest?->email ?: $stay->lead_guest_email;

        return is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false ? $email : null;
    }

    private function checkOutTime(): ?string
    {
        $value = Setting::get('booking.check_out_time');

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value)->format('H:i');
        } catch (Throwable) {
            return null;
        }
    }
}
