<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\MoneyCast;
use App\Enums\PaymentRecordStatus;
use App\Models\Concerns\HasDiscount;
use App\Models\Concerns\HasEmailHistory;
use App\Models\Concerns\IsIssuedDocument;
use App\Support\BillTo;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An issued invoice. Immutable once issued (PAY-03); balance comes from the payments ledger.
 */
#[Fillable([
    'number', 'booking_id', 'guest_id', 'quotation_id', 'recipient_name', 'bill_to', 'subtotal_cents', 'discount_cents', 'discount_percent', 'discount_reason', 'tax_cents',
    'total_cents', 'due_on', 'public_token', 'issued_by', 'issued_at', 'voided_at',
])]
class Invoice extends Model
{
    use HasDiscount, HasEmailHistory, IsIssuedDocument;

    protected function casts(): array
    {
        return [
            'include_bank_details' => 'boolean',
            'bill_to' => 'encrypted:array',
            'subtotal_cents' => MoneyCast::class,
            'discount_cents' => MoneyCast::class,
            'discount_percent' => 'decimal:2',
            'tax_cents' => MoneyCast::class,
            'total_cents' => MoneyCast::class,
            'due_on' => 'immutable_date',
            'issued_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
        ];
    }

    protected function mutableAfterIssue(): array
    {
        return ['voided_at', 'include_bank_details', 'updated_at'];
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<CreditNote, $this>
     */
    public function creditNotes(): HasMany
    {
        return $this->hasMany(CreditNote::class);
    }

    /**
     * Verified money received, minus refunds.
     */
    public function amountPaid(): Money
    {
        $received = (int) $this->payments()->where('status', PaymentRecordStatus::Succeeded)->sum('amount_cents');
        $refunded = (int) $this->payments()->where('status', PaymentRecordStatus::Succeeded)->sum('refunded_cents');

        return Money::cents($received - $refunded);
    }

    /**
     * Total of credit notes that reduce what is owed (not those issued for refunds of money already paid).
     */
    public function creditedAmount(): Money
    {
        return Money::cents((int) $this->creditNotes()->whereNull('refund_id')->sum('total_cents'));
    }

    public function balanceDue(): Money
    {
        return $this->total_cents->subtract($this->creditedAmount())->subtract($this->amountPaid());
    }

    public function isPaid(): bool
    {
        return $this->balanceDue()->cents <= 0;
    }

    /**
     * Shown as PAID on the invoice: nothing left on this invoice, or the whole booking is paid
     * (one payment can cover the stay and later charge invoices together).
     */
    public function isSettled(): bool
    {
        if ($this->voided_at !== null) {
            return false;
        }

        if ($this->isPaid()) {
            return true;
        }

        $booking = $this->relationLoaded('booking') ? $this->booking : $this->booking()->first();

        return $booking !== null
            && $booking->paidTotal()->cents > 0
            && $booking->balanceDue()->cents <= 0;
    }

    /**
     * The stamp printed on the invoice and shown in the admin: PAID, UNPAID or VOID.
     */
    public function statusLabel(): string
    {
        return match (true) {
            $this->voided_at !== null => 'VOID',
            $this->isSettled() => 'PAID',
            default => 'UNPAID',
        };
    }

    /**
     * The guest's own link to this invoice (PDF). The QR code on the invoice points here.
     */
    public function publicUrl(): string
    {
        return route('documents.show', ['invoice', $this->public_token]);
    }

    /**
     * Who the invoice is billed to (company or person), as copied when it was issued.
     */
    public function billTo(): ?BillTo
    {
        return BillTo::fromArray($this->bill_to);
    }
}
