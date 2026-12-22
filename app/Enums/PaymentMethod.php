<?php

declare(strict_types=1);

namespace App\Enums;

use App\Services\Payments\PaymentGatewayManager;

/**
 * Payment methods. Guests pay by card only on the website (client decision, 22 Dec 2026, replacing DEC-05 and PEND-03);
 * staff can still record cash and bank transfers, and older Instant EFT payments keep their method.
 */
enum PaymentMethod: string
{
    case InstantEft = 'instant_eft';
    case Card = 'card';
    case Eft = 'eft';
    case Cash = 'cash';

    public function label(): string
    {
        return match ($this) {
            self::InstantEft => 'Instant EFT',
            self::Card => 'Card',
            self::Eft => 'EFT (bank transfer)',
            self::Cash => 'Cash',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::InstantEft => 'Pay straight from your bank account. Confirmed immediately.',
            self::Card => 'Pay by credit or debit card on a secure payment page.',
            self::Eft => 'Transfer from your bank. Your booking is confirmed once the money reaches our account.',
            self::Cash => 'At reception only.',
        };
    }

    /**
     * Paid through an online payment gateway (as opposed to recorded by staff).
     */
    public function isOnline(): bool
    {
        return in_array($this, [self::InstantEft, self::Card], true);
    }

    /**
     * Methods offered to guests on the website: card only (client decision, 22 Dec 2026). Nothing is offered while
     * no payment provider can be used, except to the PayFast test e-mail addresses.
     *
     * @return list<self>
     */
    public static function onlineOrder(): array
    {
        $gateways = app(PaymentGatewayManager::class);

        return $gateways->takesOnlinePayments() || $gateways->inPayfastTestMode() ? [self::Card] : [];
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
