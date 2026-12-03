<?php

declare(strict_types=1);

require_once __DIR__.'/../Finance/FinanceTestHelpers.php';

use App\Enums\StaffRole;
use App\Filament\Resources\Bookings\Pages\CreateBooking;
use App\Models\Booking;
use App\Models\Guest;
use App\Services\Finance\DocumentPdf;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(function (): void {
    seedFinanceSettings();
    RateLimiter::clear('enquiries');
    Mail::fake();
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function detailsBookingForm(int $typeId, array $overrides = []): array
{
    return [
        'accommodation_type_id' => $typeId,
        'arrival' => '2027-06-10',
        'departure' => '2027-06-12',
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Lerato',
        'last_name' => 'Demo',
        'email' => 'lerato@example.test',
        'phone' => '082 555 0101',
        'id_number' => '8001015009087',
        'country' => 'ZA',
        'payment_method' => 'instant_eft',
        'accept_terms' => '1',
        ...$overrides,
    ];
}

it('BOOK-06 needs an ID or passport number and a country of residence to book online', function (): void {
    $type = financeRoomType();

    $this->post('/book', detailsBookingForm($type->id, ['id_number' => '', 'country' => '']))
        ->assertSessionHasErrors(['id_number', 'country']);

    $this->post('/book', detailsBookingForm($type->id, ['country' => 'XX']))
        ->assertSessionHasErrors('country');

    expect(Booking::query()->count())->toBe(0);
});

it('BOOK-06 needs the company name, address, contact person and phone when booking for a company', function (): void {
    $this->post('/book', detailsBookingForm(financeRoomType()->id, ['is_company' => '1']))
        ->assertSessionHasErrors(['company_name', 'company_address', 'company_contact_person', 'company_phone']);

    expect(Booking::query()->count())->toBe(0);
});

it('BOOK-06 keeps the ID number encrypted and out of the audit log, and saves a private guest\'s country and tax number', function (): void {
    // A private guest gives a tax number; a VAT number is only kept for a company booking.
    $this->post('/book', detailsBookingForm(financeRoomType()->id, ['country' => 'BW', 'tax_number' => '0123456789', 'vat_number' => '4123456789']))->assertRedirect();

    $guest = Guest::query()->sole();
    $invoice = Booking::query()->sole()->currentInvoice();

    expect($guest->id_number)->toBe('8001015009087')
        ->and($guest->country_code)->toBe('BW')
        ->and($guest->tax_number)->toBe('0123456789')
        ->and($guest->vat_number)->toBeNull()
        ->and(app(DocumentPdf::class)->html($invoice))
        ->toContain('Tax no. 0123456789')
        ->toContain('lerato@example.test')
        ->toContain('+27825550101')
        ->not->toContain('VAT no.')
        ->not->toContain('Botswana')
        ->not->toContain('8001015009087')
        ->and($guest->is_company)->toBeFalse()
        ->and(DB::table('guests')->value('id_number'))->not->toContain('8001015009087')
        ->and(DB::table('activity_log')->where('log_name', 'guests')->pluck('properties')->implode(' '))->not->toContain('8001015009087');
});

it('BOOK-06 bills a company booking to the company on the invoice', function (): void {
    $this->post('/book', detailsBookingForm(financeRoomType()->id, [
        'vat_number' => '4987654321',
        'is_company' => '1',
        'company_name' => 'Demo Mining (Pty) Ltd',
        'company_address' => "1 Demo Road\nWelkom",
        'company_contact_person' => 'Thabo Demo',
        'company_phone' => '057 000 0000',
    ]))->assertRedirect();

    $guest = Guest::query()->sole();
    $invoice = Booking::query()->sole()->currentInvoice();

    expect($guest->company_name)->toBe('Demo Mining (Pty) Ltd')
        ->and($invoice->billTo()->isCompany)->toBeTrue()
        ->and($invoice->billTo()->vatNumber)->toBe('4987654321')
        ->and(app(DocumentPdf::class)->html($invoice))
        ->toContain('Demo Mining (Pty) Ltd')
        ->toContain('Attn: Thabo Demo')
        ->toContain('1 Demo Road<br />')
        ->toContain('VAT no. 4987654321')
        ->toContain('Booked by Lerato Demo')
        ->toContain('lerato@example.test')
        ->not->toContain('Tax no.')
        ->not->toContain('South Africa</div>')
        ->not->toContain('8001015009087')
        ->and(DB::table('invoices')->value('bill_to'))->not->toContain('Demo Mining')->not->toContain('lerato@example.test');
});

it('BOOK-06 asks reception for the same details when they create a booking', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Receptionist));
    $type = financeRoomType();

    $form = [
        'accommodation_type_id' => $type->id,
        'arrival' => '2027-06-10',
        'departure' => '2027-06-12',
        'adults' => 2,
        'first_name' => 'Walk',
        'last_name' => 'In',
        'email' => 'walkin@example.test',
        'phone' => '082 111 2222',
        'source' => 'walk_in',
        'hold_expires_at' => now()->addHours(5)->format('Y-m-d H:i:s'),
    ];

    Livewire::test(CreateBooking::class)
        ->fillForm($form)
        ->call('create')
        ->assertHasFormErrors(['id_number' => 'required']);

    Livewire::test(CreateBooking::class)
        ->fillForm([...$form, 'id_number' => 'A12345678', 'country' => 'ZW', 'is_company' => true, 'company_name' => 'Demo Transport CC', 'company_address' => 'Harare', 'company_contact_person' => 'Walk In', 'company_phone' => '+263 242 700 000'])
        ->call('create')
        ->assertHasNoFormErrors();

    $guest = Guest::query()->sole();

    expect($guest->id_number)->toBe('A12345678')
        ->and($guest->country_code)->toBe('ZW')
        ->and($guest->company_name)->toBe('Demo Transport CC')
        ->and(Booking::query()->sole()->currentInvoice()->billTo()->companyName)->toBe('Demo Transport CC');
});
