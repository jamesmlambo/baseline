<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';

use App\Models\Setting;
use App\Services\Finance\DocumentPdf;
use App\Services\Payments\GatewayEvent;
use App\Support\DocumentTerms;
use Illuminate\Support\Facades\DB;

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
