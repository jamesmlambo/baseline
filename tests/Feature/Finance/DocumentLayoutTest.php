<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';

use App\Actions\Payments\IssueBookingInvoice;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Quotations\Pages\CreateQuotation;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\Setting;
use App\Services\Finance\DocumentIssuer;
use App\Services\Finance\DocumentPdf;
use App\Services\Payments\GatewayEvent;
use App\Services\Payments\PaymentLedger;
use App\Support\DocumentTerms;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    seedFinanceSettings();
    $this->travelTo(now('Africa/Johannesburg')->setDate(2027, 6, 1)->setTime(9, 0));
});

it('PAY-02 prints the logo and the terms and conditions on invoices and receipts', function (): void {
    $booking = reserve();
    sendFakeWebhook(GatewayEvent::SUCCEEDED, startFakePayment($booking))->assertOk();
    $pdf = app(DocumentPdf::class);

    foreach ([$booking->currentInvoice(), $booking->receipts()->sole()] as $document) {
        expect($pdf->html($document))
            ->toContain('<img src="data:image/png;base64,')
            ->toContain('TERMS AND CONDITIONS')
            ->toContain('<strong>CANCELLATION POLICY:</strong> No-shows or cancellations on the day of arrival')
            ->toContain('<strong>ACCEPTANCE OF TERMS:</strong>');
    }
});

it('PAY-02 prints the terms as edited in the settings, and none when they are cleared', function (): void {
    $invoice = reserve()->currentInvoice();

    Setting::query()->where('key', DocumentTerms::SETTING_KEY)->sole()->update(['value' => "PAYMENT: Pay in full.\n\nThank you for staying with us."]);
    expect(app(DocumentPdf::class)->html($invoice))->toContain('<strong>PAYMENT:</strong> Pay in full.')->toContain('Thank you for staying with us.');

    Setting::query()->where('key', DocumentTerms::SETTING_KEY)->sole()->update(['value' => null]);
    expect(app(DocumentPdf::class)->html($invoice))->not->toContain('TERMS AND CONDITIONS');
});

it('PAY-02 keeps a normal invoice at full size on one page', function (): void {
    $result = app(DocumentPdf::class)->renderFitted(reserve()->currentInvoice());

    expect($result['pages'])->toBe(1)->and($result['fit'])->toBe(0)->and($result['pdf'])->toStartWith('%PDF');
});

it('PAY-02 makes a long invoice smaller so it still fits on one page with its terms', function (): void {
    $invoice = reserve()->currentInvoice();
    DB::table('document_lines')->insert(collect(range(1, 30))->map(fn (int $i): array => [
        'document_type' => $invoice->getMorphClass(), 'document_id' => $invoice->id, 'description' => "Breakfast for two, day {$i}",
        'quantity' => 1, 'unit_price_cents' => 15000, 'total_cents' => 15000, 'sort_order' => $i + 1, 'created_at' => now(), 'updated_at' => now(),
    ])->all());

    $result = app(DocumentPdf::class)->renderFitted($invoice->fresh());

    expect($result['pages'])->toBe(1)->and($result['fit'])->toBeGreaterThan(0);
});

it('PAY-02 prints the VAT number and "includes VAT" beside the total on invoices, quotations and receipts', function (): void {
    $booking = reserve();
    sendFakeWebhook(GatewayEvent::SUCCEEDED, startFakePayment($booking))->assertOk();
    $documents = [$booking->currentInvoice(), app(DocumentIssuer::class)->quotationForBooking($booking), $booking->receipts()->sole()];
    $pdf = app(DocumentPdf::class);

    foreach ($documents as $document) {
        expect($pdf->html($document))->not->toContain('VAT no.')->not->toContain('includes VAT');
    }

    Setting::query()->where('key', 'payments.vat_number')->sole()->update(['value' => '4999999999']);

    foreach ($documents as $document) {
        expect($pdf->html($document))->toContain('VAT no. 4999999999')->toContain('includes VAT');
    }
});

it('PAY-02 prints the banking details, with the Swift code, only on documents that asked for them', function (): void {
    setBankDetails();
    Setting::query()->where('key', 'payments.bank_swift_code')->sole()->update(['value' => 'DEMOZAJJ']);
    $invoice = reserve()->currentInvoice();
    $pdf = app(DocumentPdf::class);

    expect($pdf->html($invoice))->toContain('Banking details')->toContain('Account name: <strong>Lodge@Nyala (DEMO)</strong>')
        ->toContain('Branch code: 000000 · Swift code: DEMOZAJJ');

    $invoice->forceFill(['include_bank_details' => false])->save();

    expect($pdf->html($invoice->fresh()))->not->toContain('Banking details')->not->toContain('0000000000');
});

it('PAY-02 adds the banking details to a new invoice or quotation only when "Add Banking Details" is ticked', function (bool $ticked): void {
    $undoRepeaterFake = Repeater::fake();
    setBankDetails();
    $booking = reserve();
    app(PaymentLedger::class)->recordAtReception($booking, PaymentMethod::Cash, $booking->total_cents, staffUser(StaffRole::Receptionist));
    $this->actingAs(staffUser(StaffRole::Manager));

    Livewire::test(CreateInvoice::class)
        ->assertSchemaComponentExists('add_bank_details')
        ->fillForm(['booking_id' => $booking->id, 'kind' => IssueBookingInvoice::CHARGE, 'description' => 'Airport transfer', 'quantity' => 1, 'unit_price' => '350', 'add_bank_details' => $ticked])
        ->call('create')
        ->assertHasNoFormErrors();

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'recipient_name' => 'Thandi Demo', 'arrival' => '2027-06-10', 'departure' => '2027-06-12',
            'rooms' => [['accommodation_type_id' => financeRoomType()->id, 'rooms' => 1, 'adults' => 2, 'children' => 0]], 'extras' => [], 'services' => [],
            'valid_days' => 7, 'add_bank_details' => $ticked,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $invoice = Invoice::query()->latest('id')->first();
    expect($booking->invoices()->count())->toBe(2);
    $quotation = Quotation::query()->sole();

    expect($invoice->include_bank_details)->toBe($ticked)
        ->and($quotation->include_bank_details)->toBe($ticked)
        ->and(str_contains(app(DocumentPdf::class)->html($quotation), 'Banking details'))->toBe($ticked);

    $undoRepeaterFake();
})->with(['ticked' => true, 'not ticked' => false]);
