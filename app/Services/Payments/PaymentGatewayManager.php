<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Booking;
use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\Gateways\PayfastGateway;
use InvalidArgumentException;

/**
 * Resolves the configured gateway by name. Real providers are registered here once approved.
 *
 * Verify-5 N5-06: the fake gateway exists only where it is switched on by name (PAYMENT_FAKE_ALLOWED) and the site
 * is not production. Anywhere else no gateway is usable, so the website takes no bookings and no booking
 * can be marked paid without money.
 */
class PaymentGatewayManager
{
    public function default(): PaymentGateway
    {
        return $this->driver((string) config('payments.gateway', 'fake'));
    }

    public function driver(string $name): PaymentGateway
    {
        return match (true) {
            $name === 'fake' && self::fakeAllowed() => app(FakeGateway::class),
            $name === 'payfast' && self::payfastUsable() => app(PayfastGateway::class),
            default => throw new InvalidArgumentException("Payment gateway [{$name}] is not configured."),
        };
    }

    /** Whether guests can pay online at all. False until a real provider is approved and set up. */
    public function takesOnlinePayments(): bool
    {
        try {
            $this->default();

            return true;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /** Whether this booking may pay online: everyone once a provider is on, or the PayFast test booking. */
    public function takesOnlinePaymentsFor(Booking $booking): bool
    {
        return $this->takesOnlinePayments() || $this->isPayfastTestBooking($booking);
    }

    /** The gateway this booking pays through. */
    public function forBooking(Booking $booking): PaymentGateway
    {
        return $this->isPayfastTestBooking($booking) ? $this->driver('payfast') : $this->default();
    }

    /**
     * PayFast test mode: PayFast is set up but not switched on for guests, and this booking was made with one of
     * the configured test e-mail addresses. Such a booking is charged only the test amount.
     */
    public function isPayfastTestBooking(Booking $booking): bool
    {
        return $this->isPayfastTestEmail((string) $booking->lead_guest_email);
    }

    public function isPayfastTestEmail(string $email): bool
    {
        return $this->inPayfastTestMode() && in_array(mb_strtolower(trim($email)), self::payfastTestEmails(), true);
    }

    /** PayFast is set up and has test e-mail addresses, but is not switched on for guests. */
    public function inPayfastTestMode(): bool
    {
        return self::payfastTestEmails() !== [] && self::payfastUsable() && ! $this->takesOnlinePayments();
    }

    /**
     * @return list<string>
     */
    private static function payfastTestEmails(): array
    {
        $emails = explode(',', mb_strtolower((string) config('payments.gateways.payfast.test_email')));

        return array_values(array_filter(array_map(trim(...), $emails), fn (string $email): bool => $email !== ''));
    }

    /** PayFast with all its details set, and never the sandbox on the live site. */
    public static function payfastUsable(): bool
    {
        return PayfastGateway::configured() && ! (PayfastGateway::sandbox() && app()->isProduction());
    }

    public static function fakeAllowed(): bool
    {
        return config('payments.fake_allowed') === true && ! app()->isProduction();
    }
}
