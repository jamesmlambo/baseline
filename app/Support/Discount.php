<?php

declare(strict_types=1);

namespace App\Support;

use InvalidArgumentException;

/**
 * A discount on an invoice or quotation (PAY-11): either a percentage of the subtotal or a fixed
 * amount, taken off before VAT. A fixed amount larger than the subtotal is reduced to the subtotal.
 */
final readonly class Discount
{
    private function __construct(
        public ?string $percent,
        public ?Money $amount,
        public ?string $reason,
    ) {}

    /**
     * @param  string  $percent  e.g. "10" or "12.5" (0.01 to 100)
     */
    public static function percent(string $percent, ?string $reason = null): self
    {
        $normalised = str_replace(',', '.', trim($percent));

        if (! preg_match('/^\d{1,3}(\.\d{1,2})?$/', $normalised) || (float) $normalised <= 0 || (float) $normalised > 100) {
            throw new InvalidArgumentException('Enter a discount between 0.01% and 100%.');
        }

        return new self(number_format((float) $normalised, 2, '.', ''), null, self::cleanReason($reason));
    }

    public static function amount(Money $amount, ?string $reason = null): self
    {
        if ($amount->cents <= 0) {
            throw new InvalidArgumentException('Enter a discount amount above R0.00.');
        }

        return new self(null, $amount, self::cleanReason($reason));
    }

    /**
     * The same discount as stored on a document (to carry a quotation's discount into a booking).
     */
    public static function fromStored(int $discountCents, ?string $percent, ?string $reason): ?self
    {
        return match (true) {
            $percent !== null => self::percent($percent, $reason),
            $discountCents > 0 => self::amount(Money::cents($discountCents), $reason),
            default => null,
        };
    }

    /**
     * How much comes off this subtotal, rounded to the nearest cent and never more than the subtotal.
     */
    public function amountOff(Money $subtotal): Money
    {
        $cents = $this->percent !== null
            ? intdiv($subtotal->cents * (int) round((float) $this->percent * 100) + 5_000, 10_000)
            : $this->amount->cents;

        return Money::cents(max(0, min($cents, $subtotal->cents)));
    }

    /**
     * Columns written on the invoice or quotation.
     *
     * @return array{discount_cents: Money, discount_percent: string|null, discount_reason: string|null}
     */
    public function columns(Money $subtotal): array
    {
        return [
            'discount_cents' => $this->amountOff($subtotal),
            'discount_percent' => $this->percent,
            'discount_reason' => $this->reason,
        ];
    }

    private static function cleanReason(?string $reason): ?string
    {
        $reason = trim((string) $reason);

        return $reason === '' ? null : mb_substr($reason, 0, 255);
    }
}
