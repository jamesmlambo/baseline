<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\Booking;
use App\Models\BookingExtra;
use App\Models\BookingRoom;
use App\Models\CreditNote;
use App\Models\Guest;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\User;
use App\Support\BillTo;
use App\Support\Discount;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Issues quotations, invoices, receipts and credit notes (PAY-01..04). Every document is
 * numbered and written in one transaction and is immutable afterwards.
 */
class DocumentIssuer
{
    public function __construct(
        private readonly DocumentNumberer $numberer,
        private readonly FinanceSettings $settings,
    ) {}

    public function quotationForBooking(Booking $booking, ?User $by = null, int $validDays = 7): Quotation
    {
        return DB::transaction(function () use ($booking, $by, $validDays): Quotation {
            $lines = $this->bookingLines($booking);

            $quotation = Quotation::query()->create([
                'number' => $this->numberer->next('quotation'),
                'booking_id' => $booking->id,
                'guest_id' => $booking->guest_id,
                'recipient_name' => $booking->lead_guest_name,
                'bill_to' => $this->billTo($booking)?->toArray(),
                ...$this->amounts($lines),
                'valid_until' => today()->addDays($validDays)->toDateString(),
                'public_token' => Str::random(48),
                'issued_by' => $by?->id,
                'issued_at' => now(),
            ]);

            $this->writeLines($quotation, $lines);

            return $quotation;
        });
    }

    /**
     * PAY-01: a quotation for a customer who has not booked yet, priced by QuoteBuilder.
     *
     * @param  array{name: string, email?: string|null, phone?: string|null}  $customer
     * @param  list<array{description: string, quantity: float|int, unit: Money, total: Money}>  $lines
     * @param  array<string, mixed>|null  $items  what the quote was made of, so it can be booked later
     * @param  Discount|null  $discount  PAY-11: a percentage or amount off the subtotal
     * @param  BillTo|null  $billTo  the company the quotation is for, or the person's country and VAT number
     */
    public function quotationForCustomer(array $customer, array $lines, int $validDays, ?string $notes = null, ?User $by = null, ?array $items = null, ?Discount $discount = null, ?BillTo $billTo = null): Quotation
    {
        if ($lines === [] || trim($customer['name']) === '') {
            throw new InvalidArgumentException('A quotation needs a customer name and at least one item.');
        }

        if ($validDays < 1) {
            throw new InvalidArgumentException('A quotation must be valid for at least one day.');
        }

        return DB::transaction(function () use ($customer, $lines, $validDays, $notes, $by, $items, $discount, $billTo): Quotation {
            $quotation = Quotation::query()->create([
                'number' => $this->numberer->next('quotation'),
                'recipient_name' => trim($customer['name']),
                'bill_to' => $billTo?->toArray(),
                'recipient_email' => filled($customer['email'] ?? null) ? trim((string) $customer['email']) : null,
                'recipient_phone' => filled($customer['phone'] ?? null) ? trim((string) $customer['phone']) : null,
                ...$this->amounts($lines, $discount),
                'valid_until' => today()->addDays($validDays)->toDateString(),
                'notes' => filled($notes) ? trim((string) $notes) : null,
                'items' => $items,
                'public_token' => Str::random(48),
                'issued_by' => $by?->id,
                'issued_at' => now(),
            ]);

            $this->writeLines($quotation, $lines);

            return $quotation;
        });
    }

    public function invoiceForBooking(Booking $booking, ?User $by = null, ?Discount $discount = null): Invoice
    {
        return DB::transaction(function () use ($booking, $by, $discount): Invoice {
            $lines = $this->bookingLines($booking);

            return $this->createInvoice($booking, $lines, $by, discount: $discount);
        });
    }

    /**
     * A supplementary invoice for charges added after booking (extensions, items, services).
     *
     * @param  list<array{description: string, quantity: float|int, unit: Money, total: Money}>  $lines
     */
    public function invoiceForCharges(Booking $booking, array $lines, ?User $by = null, ?Discount $discount = null): Invoice
    {
        if ($lines === []) {
            throw new InvalidArgumentException('An invoice needs at least one line.');
        }

        return DB::transaction(fn (): Invoice => $this->createInvoice($booking, $lines, $by, discount: $discount));
    }

    /**
     * LSR-02/05: an invoice for a customer without a room booking (day visitor, spa walk-in).
     *
     * @param  list<array{description: string, quantity: float|int, unit: Money, total: Money}>  $lines
     */
    public function invoiceForWalkIn(string $recipientName, array $lines, ?User $by = null): Invoice
    {
        if ($lines === [] || trim($recipientName) === '') {
            throw new InvalidArgumentException('A walk-in invoice needs a name and at least one line.');
        }

        return DB::transaction(fn (): Invoice => $this->createInvoice(null, $lines, $by, recipientName: trim($recipientName)));
    }

    /**
     * PAY-04: turn a quotation into an invoice with the same lines, no retyping.
     */
    public function convertQuotation(Quotation $quotation, ?User $by = null): Invoice
    {
        if ($quotation->converted_invoice_id !== null) {
            throw new InvalidArgumentException("Quotation {$quotation->number} has already been converted.");
        }

        return DB::transaction(function () use ($quotation, $by): Invoice {
            $lines = $quotation->lines->map(fn ($line): array => [
                'description' => $line->description,
                'quantity' => (float) $line->quantity,
                'unit' => $line->unit_price_cents,
                'total' => $line->total_cents,
            ])->all();

            $invoice = $this->createInvoice($quotation->booking, $lines, $by, $quotation, discount: $quotation->discount());
            $quotation->forceFill(['converted_invoice_id' => $invoice->id])->save();

            return $invoice;
        });
    }

    public function receiptForPayment(Payment $payment): Receipt
    {
        $existing = $payment->receipt()->first();

        if ($existing !== null) {
            return $existing;
        }

        return DB::transaction(fn (): Receipt => Receipt::query()->create([
            'number' => $this->numberer->next('receipt'),
            'payment_id' => $payment->id,
            'invoice_id' => $payment->invoice_id,
            'booking_id' => $payment->booking_id,
            'recipient_name' => $payment->booking?->lead_guest_name ?? $payment->invoice?->recipient_name ?? 'Guest',
            'amount_cents' => $payment->amount_cents,
            'public_token' => Str::random(48),
            'issued_at' => now(),
        ]));
    }

    public function creditNote(Invoice $invoice, Money $amount, string $reason, ?User $by = null, ?Refund $refund = null): CreditNote
    {
        if ($amount->cents <= 0) {
            throw new InvalidArgumentException('A credit note must be for a positive amount.');
        }

        return DB::transaction(fn (): CreditNote => CreditNote::query()->create([
            'number' => $this->numberer->next('credit_note'),
            'invoice_id' => $invoice->id,
            'refund_id' => $refund?->id,
            'booking_id' => $invoice->booking_id,
            'recipient_name' => $invoice->recipient_name,
            'reason' => $reason,
            'total_cents' => $amount,
            'issued_by' => $by?->id,
            'issued_at' => now(),
        ]));
    }

    /**
     * @param  list<array{description: string, quantity: float|int, unit: Money, total: Money}>  $lines
     */
    private function createInvoice(?Booking $booking, array $lines, ?User $by, ?Quotation $quotation = null, ?string $recipientName = null, ?Discount $discount = null): Invoice
    {
        $invoice = Invoice::query()->create([
            'number' => $this->numberer->next('invoice'),
            'booking_id' => $booking?->id,
            'guest_id' => $booking?->guest_id ?? $quotation?->guest_id,
            'quotation_id' => $quotation?->id,
            'recipient_name' => $booking?->lead_guest_name ?? $quotation?->recipient_name ?? $recipientName ?? 'Guest',
            'bill_to' => $this->billTo($booking, $quotation)?->toArray(),
            ...$this->amounts($lines, $discount),
            'due_on' => today()->addDays($this->settings->invoiceDueDays())->toDateString(),
            'public_token' => Str::random(48),
            'issued_by' => $by?->id,
            'issued_at' => now(),
        ]);

        $this->writeLines($invoice, $lines);

        return $invoice;
    }

    /**
     * Who the document is billed to, copied from the guest profile (company or private person),
     * or from the quotation it came from.
     */
    private function billTo(?Booking $booking, ?Quotation $quotation = null): ?BillTo
    {
        $guest = $booking?->guest_id !== null ? Guest::query()->find($booking->guest_id) : null;

        return BillTo::fromGuest($guest) ?? $quotation?->billTo();
    }

    /**
     * @return list<array{description: string, quantity: float|int, unit: Money, total: Money}>
     */
    private function bookingLines(Booking $booking): array
    {
        $booking->loadMissing(['activeBookingRooms.accommodationType', 'extras']);
        $nights = $booking->nights();
        $lines = [];

        foreach ($booking->activeBookingRooms as $bookingRoom) {
            /** @var BookingRoom $bookingRoom */
            $lines[] = [
                'description' => sprintf(
                    '%s, %s – %s (%d %s, %d %s)',
                    $bookingRoom->accommodationType->name,
                    $bookingRoom->arrival_date->format('j M Y'),
                    $bookingRoom->departure_date->format('j M Y'),
                    $nights,
                    Str::plural('night', $nights),
                    $bookingRoom->adults + $bookingRoom->children,
                    Str::plural('guest', $bookingRoom->adults + $bookingRoom->children),
                ),
                'quantity' => 1,
                'unit' => $bookingRoom->accommodation_total_cents,
                'total' => $bookingRoom->accommodation_total_cents,
            ];
        }

        foreach ($booking->extras as $extra) {
            /** @var BookingExtra $extra */
            $lines[] = [
                'description' => $extra->description,
                'quantity' => $extra->quantity,
                'unit' => $extra->unit_price_cents,
                'total' => $extra->total_cents,
            ];
        }

        return $lines;
    }

    /**
     * The amount columns of an invoice or quotation: subtotal of the lines, then any discount
     * (PAY-05), then VAT on what is left (only when a rate is configured; VERIFY with a tax adviser).
     *
     * @param  list<array{total: Money}>  $lines
     * @return array{subtotal_cents: Money, discount_cents: Money, discount_percent: string|null, discount_reason: string|null, tax_cents: Money, total_cents: Money}
     */
    public function amounts(array $lines, ?Discount $discount = null): array
    {
        $subtotal = array_reduce($lines, fn (Money $carry, array $line): Money => $carry->add($line['total']), Money::zero());
        $discountColumns = $discount?->columns($subtotal) ?? ['discount_cents' => Money::zero(), 'discount_percent' => null, 'discount_reason' => null];
        $afterDiscount = $subtotal->subtract($discountColumns['discount_cents']);
        $rate = $this->settings->vatRatePercent();
        $tax = $rate !== null ? Money::cents(intdiv($afterDiscount->cents * $rate + 50, 100)) : Money::zero();

        return ['subtotal_cents' => $subtotal, ...$discountColumns, 'tax_cents' => $tax, 'total_cents' => $afterDiscount->add($tax)];
    }

    /**
     * @param  list<array{description: string, quantity: float|int, unit: Money, total: Money}>  $lines
     */
    private function writeLines(Invoice|Quotation $document, array $lines): void
    {
        foreach (array_values($lines) as $index => $line) {
            $document->lines()->create([
                'description' => $line['description'],
                'quantity' => $line['quantity'],
                'unit_price_cents' => $line['unit'],
                'total_cents' => $line['total'],
                'sort_order' => $index,
            ]);
        }
    }
}
