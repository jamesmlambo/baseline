<?php

declare(strict_types=1);

require_once __DIR__.'/../Finance/FinanceTestHelpers.php';

use App\Actions\Messaging\CreatePriceList;
use App\Enums\StaffRole;
use App\Filament\Resources\Guests\Pages\EditGuest;
use App\Filament\Resources\PriceLists\Pages\CreatePriceListPage;
use App\Models\Guest;
use App\Models\PriceList;
use App\Support\GuestLinks;
use App\Support\PhoneNumbers;
use App\Support\StayDates;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-06-01 10:00', 'Africa/Johannesburg'));
});

it('PHONE-01 turns a number and its country into the right WhatsApp link', function (string $region, string $typed, string $link): void {
    expect(PhoneNumbers::whatsAppUrl($typed, region: $region))->toBe($link);
})->with([
    'South African local number' => ['ZA', '0821234567', 'https://wa.me/27821234567'],
    'South African international number' => ['ZA', '+27821234567', 'https://wa.me/27821234567'],
    'Zimbabwean local number' => ['ZW', '0771234567', 'https://wa.me/263771234567'],
    'Mozambican number without a leading 0' => ['MZ', '841234567', 'https://wa.me/258841234567'],
    'United Kingdom local number' => ['GB', '07911123456', 'https://wa.me/447911123456'],
]);

it('PHONE-01 cleans spaces, brackets, hyphens and international prefixes into E.164', function (string $typed): void {
    expect(PhoneNumbers::normalise($typed, 'ZA'))->toBe('+27821234567');
})->with([
    'spaces' => ['082 123 4567'],
    'brackets and hyphen' => ['(082) 123-4567'],
    '00 prefix' => ['0027 82 123 4567'],
    'country code and trunk 0' => ['+27 (0)82 123 4567'],
]);

it('PHONE-01 never repeats the country code', function (string $typed): void {
    expect(PhoneNumbers::normalise($typed, 'ZA'))->toBe('+27821234567')
        ->and(PhoneNumbers::whatsAppUrl($typed, region: 'ZA'))->toBe('https://wa.me/27821234567');
})->with([
    'code typed without plus' => ['27821234567'],
    'code and leading 0' => ['27 082 123 4567'],
]);

it('PHONE-01 detects the country of a full international number', function (): void {
    expect(PhoneNumbers::detectRegion('+263 77 123 4567', 'ZA'))->toBe('ZW')
        ->and(PhoneNumbers::detectRegion('00258 84 123 4567', 'ZA'))->toBe('MZ')
        ->and(PhoneNumbers::detectRegion('263771234567', 'ZA'))->toBe('ZW')
        ->and(PhoneNumbers::normalise('263771234567', 'ZA'))->toBe('+263771234567')
        ->and(PhoneNumbers::detectRegion('082 123 4567', 'ZA'))->toBe('ZA')
        ->and(PhoneNumbers::detectRegion('07911123456', 'GB'))->toBe('GB');
});

it('PHONE-01 rejects numbers that are not valid for the country and builds no number into the link', function (): void {
    expect(PhoneNumbers::normalise('12345', 'ZA'))->toBeNull()
        ->and(PhoneNumbers::isValid('082 123 456 789', 'ZA'))->toBeFalse()
        ->and(PhoneNumbers::isValid('0821234567', 'ZW'))->toBeFalse()
        ->and(PhoneNumbers::whatsAppUrl('12345', 'Hello'))->toBe('https://wa.me/?text=Hello')
        ->and(PhoneNumbers::invalidMessage('ZW'))->toStartWith('This is not a valid Zimbabwe (+263) number.');
});

it('PHONE-01 lists every country with its flag and calling code, South Africa first', function (): void {
    $options = PhoneNumbers::countryOptions();

    expect(array_key_first($options))->toBe('ZA')
        ->and($options['ZA'])->toBe('🇿🇦 South Africa (+27)')
        ->and($options['ZW'])->toBe('🇿🇼 Zimbabwe (+263)')
        ->and(count($options))->toBeGreaterThan(200);
});

it('PHONE-01 saves a WhatsApp price list number for the chosen country in E.164 and shows its link', function (): void {
    seedFinanceSettings();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::test(CreatePriceListPage::class)
        ->assertFormSet(['customer_phone_country' => 'ZA'])
        ->fillForm(['arrival' => '2027-06-10', 'departure' => '2027-06-12', 'adults' => 2, 'customer_phone_country' => 'ZW', 'customer_phone' => '0771234567', 'send' => false])
        ->assertSee('https://wa.me/263771234567')
        ->assertSee('Open WhatsApp')
        ->call('create')
        ->assertHasNoFormErrors();

    expect(PriceList::query()->sole()->customer_phone)->toBe('+263771234567');
});

it('PHONE-01 switches the country when a number is typed with its country code', function (): void {
    seedFinanceSettings();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::test(CreatePriceListPage::class)
        ->fillForm(['customer_phone' => '+258 84 123 4567'])
        ->assertFormSet(['customer_phone_country' => 'MZ'])
        ->assertSee('https://wa.me/258841234567');
});

it('PHONE-01 refuses an invalid number with a clear message', function (): void {
    seedFinanceSettings();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::test(CreatePriceListPage::class)
        ->fillForm(['arrival' => '2027-06-10', 'departure' => '2027-06-12', 'adults' => 2, 'customer_phone' => '082 123 456 789', 'send' => false])
        ->call('create')
        ->assertHasFormErrors(['customer_phone'])
        ->assertSee('This is not a valid South Africa (+27) number.');

    expect(PriceList::query()->count())->toBe(0);
});

it('PHONE-01 leaves a number already on file as it was when it is not changed', function (string $onFile): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Manager));
    $guest = Guest::factory()->create(['phone' => $onFile, 'id_number' => 'A1234567', 'country_code' => 'ZA']);

    Livewire::test(EditGuest::class, ['record' => $guest->getRouteKey()])
        ->fillForm(['id_number' => 'A1234567'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($guest->fresh()->phone)->toBe($onFile);
})->with([
    'valid number in local form' => ['082 123 4567'],
    'old number that does not check out' => ['12345'],
]);

it('PHONE-01 stores a changed guest number in E.164', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Manager));
    $guest = Guest::factory()->create(['phone' => '082 123 4567', 'id_number' => 'A1234567', 'country_code' => 'ZA']);

    Livewire::test(EditGuest::class, ['record' => $guest->getRouteKey()])
        ->fillForm(['id_number' => 'A1234567', 'phone_country' => 'GB', 'phone' => '07911 123456'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($guest->fresh()->phone)->toBe('+447911123456');
});

it('PHONE-02 puts guest links on their own line so WhatsApp makes them tappable', function (): void {
    seedFinanceSettings();
    config(['app.url' => 'https://lodge.example.com']);
    URL::forceRootUrl('https://lodge.example.com');
    URL::forceScheme('https');
    $priceList = app(CreatePriceList::class)->handle(new StayDates('2027-06-10', '2027-06-12'), 2, 0, staffUser(StaffRole::Receptionist), 'Thabo', '082 777 0001', false);

    $text = rawurldecode(Str::after(CreatePriceList::clickToChatUrl($priceList), '?text='));

    expect($text)->toContain("\n".$priceList->url()."\n")
        ->and($priceList->url())->toStartWith('https://lodge.example.com/p/');
});

it('PHONE-02 knows which site addresses guests can open from WhatsApp', function (string $siteAddress, bool $guestsCanOpen): void {
    expect(GuestLinks::canGuestsOpen($siteAddress))->toBe($guestsCanOpen)
        ->and(GuestLinks::warning($siteAddress) === null)->toBe($guestsCanOpen);
})->with([
    'online site with https' => ['https://baseline-production-6v3it8.laravel.cloud', true],
    'laptop site' => ['http://baseline-lodge.test', false],
    'laptop site with https' => ['https://baseline-lodge.test', false],
    'online site without https' => ['http://lodge.example.com', false],
    'localhost' => ['http://localhost:8000', false],
    'private network address' => ['https://192.168.1.20', false],
]);

it('PHONE-02 warns staff in the WhatsApp window when links from this site cannot be opened by guests', function (): void {
    seedFinanceSettings();
    config(['app.url' => 'http://baseline-lodge.test']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::test(CreatePriceListPage::class)
        ->assertSee('WhatsApp will not make them clickable');
});
