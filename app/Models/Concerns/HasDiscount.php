<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Support\Discount;

/**
 * Invoices and quotations can carry a discount (PAY-11), stored as the amount taken off the
 * subtotal, the percentage it came from (null for a fixed amount) and an optional reason.
 */
trait HasDiscount
{
    public function hasDiscount(): bool
    {
        return $this->discount_cents !== null && $this->discount_cents->cents > 0;
    }

    /**
     * e.g. "Discount 10% (returning guest)" or "Discount (long stay)".
     */
    public function discountLabel(): string
    {
        $percent = $this->discount_percent !== null
            ? ' '.rtrim(rtrim((string) $this->discount_percent, '0'), '.').'%'
            : '';

        return 'Discount'.$percent.($this->discount_reason ? " ({$this->discount_reason})" : '');
    }

    /**
     * The same discount, to apply again elsewhere (a quotation's discount on the booking made from it).
     */
    public function discount(): ?Discount
    {
        return $this->hasDiscount() || $this->discount_percent !== null
            ? Discount::fromStored($this->discount_cents?->cents ?? 0, $this->discount_percent, $this->discount_reason)
            : null;
    }
}
