<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';
require_once __DIR__.'/../Bookings/BookingTestHelpers.php';

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Filament\Forms\DiscountFields;
use App\Filament\Resources\Invoices\Pages\CreateInvoice;
use App\Filament\Resources\Quotations\Pages\CreateQuotation;
use App\Filament\Resources\Quotations\Pages\ViewQuotation;
use App\Models\Booking;
use App\Models\Quotation;
use App\Services\Finance\DocumentPdf;
use App\Services\Payments\PaymentLedger;
use App\Support\Discount;
use App\Support\Money;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    seedFinanceSettings();
    Mail::fake();
    $this->travelTo(now('Africa/Johannesburg')->setDate(2027, 6, 1)->setTime(9, 0));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Receptionist));
});

it('PAY-11 works out percentage discounts to the cent, and never takes off more than the subtotal', function (): void {
    expect(Discount::percent('12.5')->amountOff(Money::cents(99_999))->cents)->toBe(12_500)
        ->and(Discount::percent('10')->amountOff(Money::cents(15))->cents)->toBe(2)
        ->and(Discount::amount(Money::cents(50_000))->amountOff(Money::cents(30_000))->cents)->toBe(30_000)
        ->and(fn () => Discount::percent('101'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Discount::percent('0'))->toThrow(InvalidArgumentException::class)
        ->and(fn () => Discount::amount(Money::zero()))->toThrow(InvalidArgumentException::class);
});

it('PAY-11 gives a percentage discount on an extra-charge invoice, shown on the PDF and in what the guest owes', function (): void {
    $booking = reserve();
    app(PaymentLedger::class)->recordAtReception($booking, PaymentMethod::Cash, $booking->total_cents, staffUser(StaffRole::Receptionist));

    Livewire::test(CreateInvoice::class)
        ->fillForm([
            'booking_id' => $booking->id, 'kind' => 'charge', 'description' => 'Airport transfer', 'quantity' => 2, 'unit_price' => '250',
            'discount_type' => DiscountFields::PERCENT, 'discount_percent' => '10', 'discount_reason' => 'Returning guest',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $invoice = $booking->invoices()->reorder()->latest('id')->first();

    expect($invoice->subtotal_cents->cents)->toBe(50_000)
        ->and($invoice->discount_cents->cents)->toBe(5_000)
        ->and($invoice->total_cents->cents)->toBe(45_000)
        ->and($invoice->discountLabel())->toBe('Discount 10% (Returning guest)')
        ->and($booking->fresh()->balanceDue()->cents)->toBe(45_000)
        ->and(app(DocumentPdf::class)->html($invoice))->toContain('Discount 10% (Returning guest)')->toContain('&minus; R 50.00');
});

it('PAY-11 lowers the booking total and deposit when the whole stay is invoiced with an amount off, so paying it confirms the booking', function (): void {
    $type = financeRoomType();
    $booking = bookType($type, stay('2027-06-10', '2027-06-12'), BookingStatus::Hold);
    $booking->forceFill(['deposit_due_cents' => $booking->total_cents])->save();

    Livewire::test(CreateInvoice::class)
        ->fillForm(['booking_id' => $booking->id, 'kind' => 'stay', 'discount_type' => DiscountFields::AMOUNT, 'discount_amount' => '300'])
        ->call('create')
        ->assertHasNoFormErrors();

    $booking->refresh();
    $invoice = $booking->currentInvoice();

    expect($invoice->total_cents->cents)->toBe(170_000)
        ->and($booking->total_cents->cents)->toBe(170_000)
        ->and($booking->deposit_due_cents->cents)->toBe(170_000);

    app(PaymentLedger::class)->recordAtReception($booking, PaymentMethod::Cash, Money::cents(170_000), staffUser(StaffRole::Receptionist));

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($invoice->fresh()->statusLabel())->toBe('PAID');
});

it('PAY-11 refuses a discount above 100%', function (): void {
    $booking = reserve();

    Livewire::test(CreateInvoice::class)
        ->fillForm(['booking_id' => $booking->id, 'kind' => 'charge', 'description' => 'Tour', 'quantity' => 1, 'unit_price' => '100', 'discount_type' => DiscountFields::PERCENT, 'discount_percent' => '150'])
        ->call('create')
        ->assertHasFormErrors(['discount_percent']);

    expect($booking->invoices()->count())->toBe(1);
});

it('PAY-11 carries a quotation\'s discount into the booking and invoice made from it', function (): void {
    $undoRepeaterFake = Repeater::fake();
    $type = financeRoomType();

    Livewire::test(CreateQuotation::class)
        ->fillForm([
            'recipient_name' => 'Thandi Demo', 'recipient_email' => 'thandi@example.test', 'arrival' => '2027-06-10', 'departure' => '2027-06-12',
            'rooms' => [['accommodation_type_id' => $type->id, 'rooms' => 1, 'adults' => 2, 'children' => 0]], 'extras' => [], 'services' => [],
            'valid_days' => 7, 'discount_type' => DiscountFields::PERCENT, 'discount_percent' => '15',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $quotation = Quotation::query()->sole();

    expect($quotation->subtotal_cents->cents)->toBe(200_000)
        ->and($quotation->discount_cents->cents)->toBe(30_000)
        ->and($quotation->total_cents->cents)->toBe(170_000);

    Livewire::test(ViewQuotation::class, ['record' => $quotation->getRouteKey()])
        ->callAction('book', data: ['first_name' => 'Thandi', 'last_name' => 'Demo', 'email' => 'thandi@example.test', 'phone' => '082 555 0199', 'id_number' => '8001015009087', 'country' => 'ZA', 'source' => 'phone', 'hold_until' => '2027-06-03 12:00'])
        ->assertHasNoActionErrors();

    $booking = Booking::query()->sole();

    expect($booking->total_cents->cents)->toBe(170_000)
        ->and($booking->currentInvoice()->total_cents->cents)->toBe(170_000)
        ->and($booking->currentInvoice()->discountLabel())->toBe('Discount 15%');

    $undoRepeaterFake();
});
