<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Actions\Bookings\CreateReservation;
use App\Actions\Bookings\Data\ReservationRequest;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Exceptions\RoomUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\CaptureCampaign;
use App\Http\Requests\Site\ReservationFormRequest;
use App\Mail\BookingReceived;
use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\Extra;
use App\Models\Payment;
use App\Models\PriceList;
use App\Services\Availability\AvailabilityService;
use App\Services\Finance\FinanceSettings;
use App\Services\Payments\Gateways\PayfastGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Services\Pricing\RateCalculator;
use App\Support\Money;
use App\Support\StayDates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\View\View;
use InvalidArgumentException;
use Throwable;

/**
 * Online booking (page 15, §8): choose extras, enter details, pick a payment method.
 * Creates a held booking with an invoice, then sends the guest to pay.
 */
class BookingController extends Controller
{
    /** How many times the page checks again for the provider's confirmation, five seconds apart. */
    public const AFTER_PAYMENT_CHECKS = 12;

    public function create(Request $request, AvailabilityService $availability, RateCalculator $rates, FinanceSettings $finance): View|RedirectResponse
    {
        $type = AccommodationType::query()->active()->find($request->integer('type'));
        $stay = $this->stayFrom($request);
        $adults = max(1, $request->integer('adults', 2));
        $children = max(0, $request->integer('children'));

        if ($type === null || $stay === null || ($stay->arrival->isPast() && ! $stay->arrival->isToday())) {
            return redirect()->route('availability');
        }

        try {
            $quote = $rates->quote($type, $stay, $adults, $children);
        } catch (InvalidArgumentException) {
            return redirect()->route('availability', ['arrival' => $stay->arrivalString(), 'departure' => $stay->departureString(), 'adults' => $adults, 'children' => $children])
                ->withErrors(['adults' => "{$type->name} sleeps at most {$type->max_occupancy}."]);
        }

        $priceList = self::usablePriceList($request->query('price_list'));

        return view('site.book', [
            'type' => $type,
            'stay' => $stay,
            'adults' => $adults,
            'children' => $children,
            'quote' => $quote,
            'extras' => Extra::query()->online()->get(),
            // Bookings from a WhatsApp price list are paid by bank transfer only.
            'methods' => $priceList !== null ? [PaymentMethod::Eft] : PaymentMethod::onlineOrder(),
            'depositPercent' => $finance->depositPercent(),
            'holdMinutes' => $finance->onlineHoldMinutes(),
            'bankDetailsAvailable' => $finance->bankDetails() !== null,
            'isAvailable' => $availability->availableRoomsQuery($type, $stay)->exists(),
            'priceListToken' => $priceList?->token,
        ]);
    }

    /**
     * A WhatsApp price list the guest came from, if it is still valid (WA-01/02).
     */
    public static function usablePriceList(mixed $token): ?PriceList
    {
        if (! is_string($token) || preg_match('/^[A-Za-z0-9]{48}$/', $token) !== 1) {
            return null;
        }

        $priceList = PriceList::query()->where('token', $token)->first();

        return $priceList?->isUsable() ? $priceList : null;
    }

    public function store(ReservationFormRequest $request, CreateReservation $create, FinanceSettings $finance): RedirectResponse
    {
        $type = AccommodationType::query()->findOrFail($request->integer('accommodation_type_id'));
        $stay = new StayDates($request->string('arrival')->value(), $request->string('departure')->value());
        $method = PaymentMethod::from($request->string('payment_method')->value());

        $priceList = self::usablePriceList($request->input('price_list'));

        if ($priceList !== null && $method !== PaymentMethod::Eft) {
            return back()->withInput()->withErrors(['payment_method' => 'Bookings from a WhatsApp price list are paid by bank transfer (EFT).']);
        }

        if ($method === PaymentMethod::Eft && $finance->bankDetails() === null) {
            return back()->withInput()->withErrors(['payment_method' => $priceList !== null
                ? 'Bank transfer is not available yet, so this booking cannot be made online. Please reply on WhatsApp and we will help you.'
                : (PaymentMethod::onlineOrder() === [PaymentMethod::Eft]
                    ? 'We cannot take website bookings at the moment. Please contact us and we will help you book.'
                    : 'EFT is not available yet. Please choose another way to pay, or contact us.')]);
        }

        try {
            $booking = $create->handle(new ReservationRequest(
                type: $type,
                stay: $stay,
                adults: $request->integer('adults'),
                children: $request->integer('children'),
                firstName: $request->string('first_name')->trim()->value(),
                lastName: $request->string('last_name')->trim()->value(),
                email: $request->string('email')->value(),
                phone: $request->string('phone')->value(),
                source: $priceList !== null ? BookingSource::WhatsApp : BookingSource::Website,
                status: BookingStatus::Hold,
                preferredPaymentMethod: $method,
                extraQuantities: $request->extraQuantities(),
                specialRequests: $request->validated('special_requests'),
                termsAccepted: true,
                marketingConsent: $request->boolean('marketing_consent'),
                details: $request->guestDetails(),
            ));
        } catch (RoomUnavailableException $exception) {
            return redirect()
                ->route('availability', ['arrival' => $stay->arrivalString(), 'departure' => $stay->departureString(), 'adults' => $request->integer('adults'), 'children' => $request->integer('children')])
                ->withErrors(['arrival' => $exception->getMessage()]);
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['adults' => $exception->getMessage()]);
        }

        $priceList?->forceFill(['booking_id' => $booking->id])->save();

        // REP-06: first-touch campaign source for this visit, if any.
        if (is_array($attribution = $request->session()->get(CaptureCampaign::SESSION_KEY))) {
            $booking->forceFill(['attribution' => $attribution])->save();
        }

        if ($booking->lead_guest_email) {
            try {
                Mail::to($booking->lead_guest_email)->send(new BookingReceived($booking));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return redirect()->route('booking.show', $booking->public_token);
    }

    public function show(Request $request, string $token): View
    {
        return $this->render($token, $request->query('payment') === 'cancelled' ? 'cancelled' : null);
    }

    /**
     * The booking page as the guest sees it on coming back from the payment provider (PAY-05).
     * The webhook, not this page, records the money: this only reports what has been recorded so far.
     * While the provider has not confirmed yet, the page checks again every few seconds, up to
     * AFTER_PAYMENT_CHECKS times.
     */
    public function afterPayment(string $token, int $check): View
    {
        $latest = self::findByToken($token)->payments
            ->filter(fn (Payment $payment): bool => $payment->gateway !== null)
            ->sortByDesc('id')
            ->first();

        $notice = match ($latest?->status) {
            PaymentRecordStatus::Succeeded => 'received',
            PaymentRecordStatus::Initiated => $check < self::AFTER_PAYMENT_CHECKS ? 'waiting' : 'still_waiting',
            PaymentRecordStatus::ReconciliationRequired => 'review',
            PaymentRecordStatus::Failed, PaymentRecordStatus::Cancelled => 'unsuccessful',
            default => null,
        };

        return $this->render($token, $notice, $latest, $check);
    }

    /**
     * @param  'cancelled'|'received'|'waiting'|'still_waiting'|'review'|'unsuccessful'|null  $paymentNotice
     */
    private function render(string $token, ?string $paymentNotice, ?Payment $payment = null, int $check = 0): View
    {
        $booking = $this->findByToken($token);
        $isPayfastTest = app(PaymentGatewayManager::class)->isPayfastTestBooking($booking);

        return view('site.booking', [
            'booking' => $booking,
            'invoice' => $booking->currentInvoice(),
            'methods' => match (true) {
                $booking->isBankTransferOnly() => [PaymentMethod::Eft],
                $isPayfastTest => [PaymentMethod::InstantEft, PaymentMethod::Card, PaymentMethod::Eft],
                default => PaymentMethod::onlineOrder(),
            },
            'payfastTestAmount' => $isPayfastTest ? Money::cents(PayfastGateway::TEST_AMOUNT_CENTS) : null,
            'bank' => app(FinanceSettings::class)->bankDetails(),
            'paymentNotice' => $paymentNotice,
            'noticePayment' => $payment,
            'nextCheckUrl' => $paymentNotice === 'waiting' ? route('booking.return', [$token, 'check' => $check + 1]) : null,
        ]);
    }

    public static function findByToken(string $token): Booking
    {
        return Booking::query()
            ->where('public_token', $token)
            ->with(['activeBookingRooms.accommodationType', 'extras', 'guest', 'payments', 'receipts'])
            ->firstOrFail();
    }

    private function stayFrom(Request $request): ?StayDates
    {
        try {
            return new StayDates((string) $request->query('arrival'), (string) $request->query('departure'));
        } catch (Throwable) {
            return null;
        }
    }
}
