<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';

use App\Services\Finance\DocumentNumberer;
use Illuminate\Support\Facades\DB;

beforeEach(function (): void {
    seedFinanceSettings();
    $this->travelTo(now('Africa/Johannesburg')->setDate(2027, 6, 1)->setTime(9, 0));
});

it('PAY-02 numbers new bookings and documents with LN', function (): void {
    $booking = reserve();

    expect($booking->reference)->toStartWith('LN-')
        ->and($booking->currentInvoice()->number)->toBe('LN-INV-000001')
        ->and(DB::transaction(fn (): string => app(DocumentNumberer::class)->next('quotation')))->toBe('LN-QUO-000001')
        ->and(DB::transaction(fn (): string => app(DocumentNumberer::class)->next('receipt')))->toBe('LN-REC-000001')
        ->and(DB::transaction(fn (): string => app(DocumentNumberer::class)->next('credit_note')))->toBe('LN-CRN-000001');
});

it('PAY-02 renames existing BL and INV numbers to LN, and carries on the same sequence', function (): void {
    $booking = reserve();
    startFakePayment($booking);
    $invoice = $booking->currentInvoice();

    // The numbers as they were before the change.
    DB::table('document_sequences')->where('type', 'invoice')->update(['prefix' => 'INV']);
    DB::table('bookings')->where('id', $booking->id)->update(['reference' => 'BL-ABC234']);
    DB::table('invoices')->where('id', $invoice->id)->update(['number' => 'INV-000001']);
    DB::table('payments')->where('booking_id', $booking->id)->update(['payer_reference' => 'BL-ABC234']);

    (require database_path('migrations/2026_12_08_100000_use_ln_prefix_for_reference_numbers.php'))->up();

    expect($booking->fresh()->reference)->toBe('LN-ABC234')
        ->and($invoice->fresh()->number)->toBe('LN-INV-000001')
        ->and(DB::table('payments')->where('booking_id', $booking->id)->pluck('payer_reference')->unique()->all())->toBe(['LN-ABC234'])
        ->and(DB::transaction(fn (): string => app(DocumentNumberer::class)->next('invoice')))->toBe('LN-INV-000002');
});
