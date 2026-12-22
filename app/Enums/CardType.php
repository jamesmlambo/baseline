<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * The kind of bank card a guest pays with. PayFast opens its page for one payment method only, and treats credit
 * and debit cards as two methods, so the guest chooses before leaving our site.
 */
enum CardType: string
{
    case Credit = 'credit';
    case Debit = 'debit';

    public function label(): string
    {
        return match ($this) {
            self::Credit => 'credit card',
            self::Debit => 'debit card',
        };
    }

    /** PayFast's "payment_method" value (https://developers.payfast.co.za/docs, read 22 Dec 2026). */
    public function payfastCode(): string
    {
        return match ($this) {
            self::Credit => 'cc',
            self::Debit => 'dc',
        };
    }
}
