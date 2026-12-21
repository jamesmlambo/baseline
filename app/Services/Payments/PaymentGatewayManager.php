<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Services\Payments\Contracts\PaymentGateway;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\Gateways\PayfastGateway;
use InvalidArgumentException;

/**
 * Resolves the configured gateway by name. Real providers are registered here once approved.
 *
 * Verify-5 N5-06: the fake gateway exists only where it is switched on by name (PAYMENT_FAKE_ALLOWED) and the site
 * is not production. Anywhere else no gateway is usable, so the website offers bank transfer only and no booking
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
