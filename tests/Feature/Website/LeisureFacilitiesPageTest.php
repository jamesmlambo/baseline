<?php

declare(strict_types=1);

use App\Enums\ServiceCategory;
use App\Models\Service;
use App\Models\Setting;
use Database\Seeders\SettingSeeder;
use Database\Seeders\WebsiteContentSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed([SettingSeeder::class, WebsiteContentSeeder::class]);
});

function leisureFacility(string $name, ServiceCategory $category, int $cents, array $attributes = []): Service
{
    return Service::query()->create([
        'name' => $name,
        'slug' => str($name)->slug()->value(),
        'category' => $category,
        'duration_minutes' => 480,
        'price_cents' => $cents,
        'opening_hours' => [],
        'bookable_by_guests' => false,
        ...$attributes,
    ]);
}

it('LSR-01 lists day visits and VIP areas with price, group rule and description on the Leisure Facilities page', function (): void {
    leisureFacility('VIP 2 Area', ServiceCategory::Vip, 15_000, ['sort_order' => 3, 'restrictions' => 'Minimum group of 10 people']);
    leisureFacility('Day Visit', ServiceCategory::DayPass, 10_000, ['sort_order' => 1, 'description' => "Pool and braai area.\n\nBring your friends."]);
    leisureFacility('Old pool pass', ServiceCategory::DayPass, 5_000, ['is_active' => false]);
    leisureFacility('DEMO VIP 1', ServiceCategory::Vip, 30_000, ['is_demo' => true]);
    leisureFacility('Full body massage', ServiceCategory::Spa, 45_000);

    $html = $this->get('/leisure-facilities')->assertOk()->assertSee('Leisure Facilities')->getContent();

    expect($html)->toMatch('/id="day-visit".*Day Visit.*R 100\.00.*per person.*<p>Pool and braai area\.<\/p>\s*<p>Bring your friends\.<\/p>.*id="vip-2-area".*VIP 2 Area.*R 150\.00.*Minimum group of 10 people/s')
        ->not->toContain('Old pool pass')
        ->not->toContain('DEMO VIP 1')
        ->not->toContain('Full body massage')
        ->toContain('Also at the lodge');
});

it('LSR-01 lists decorations after the VIP areas with a price table by group size', function (): void {
    leisureFacility('VIP 2 Area', ServiceCategory::Vip, 15_000, ['sort_order' => 3]);
    leisureFacility('Decorations', ServiceCategory::Decor, 250_000, [
        'sort_order' => 4,
        'pricing' => Service::PER_BOOKING,
        'restrictions' => 'Own decor is not allowed.',
        'price_tiers' => [['people' => 15, 'price_cents' => 300_000], ['people' => 10, 'price_cents' => 250_000]],
    ]);

    expect($this->get('/leisure-facilities')->assertOk()->getContent())
        ->toMatch('/id="vip-2-area".*id="decorations".*from.*R 2 500\.00.*Own decor is not allowed\..*10 people.*R 2 500\.00.*15 people.*R 3 000\.00/s');
});

it('LSR-01 offers "Book <service>" with WhatsApp, phone and email links that name the service', function (): void {
    leisureFacility('VIP 1 Area', ServiceCategory::Vip, 10_000);
    Setting::query()->where('key', 'contact.whatsapp')->sole()->update(['value' => '+27 65 590 0760']);
    Setting::query()->where('key', 'contact.phone')->sole()->update(['value' => '057 353 1660']);
    Setting::query()->where('key', 'contact.email')->sole()->update(['value' => 'bookings@baseline-lodge.test']);

    $this->get('/leisure-facilities')
        ->assertOk()
        ->assertSee('Book VIP 1 Area')
        ->assertSee('https://wa.me/27655900760?text=Hi.%20I%20would%20like%20to%20book%20VIP%201%20Area.', false)
        ->assertSee('href="tel:+27573531660"', false)
        ->assertSee('mailto:bookings@baseline-lodge.test?subject=Booking%3A%20VIP%201%20Area&amp;body=Hi.%20I%20would%20like%20to%20book%20VIP%201%20Area.', false)
        ->assertDontSee('Contact reception to book');
});

it('LSR-01 leaves out booking links for contact details that are not set', function (): void {
    leisureFacility('VIP 1 Area', ServiceCategory::Vip, 10_000);
    Setting::query()->where('key', 'contact.phone')->sole()->update(['value' => '057 353 1660']);

    $this->get('/leisure-facilities')
        ->assertOk()
        ->assertSee('Book VIP 1 Area')
        ->assertSee('href="tel:+27573531660"', false)
        ->assertDontSee('wa.me', false)
        ->assertDontSee('mailto:', false);
});

it('LSR-01 shows the first three leisure facilities and spa treatments on the home page', function (): void {
    foreach (['Day Visit', 'VIP 1 Area', 'VIP 2 Area', 'Decorations'] as $order => $name) {
        leisureFacility($name, $order === 3 ? ServiceCategory::Decor : ($order === 0 ? ServiceCategory::DayPass : ServiceCategory::Vip), 10_000, ['sort_order' => $order + 1]);
    }
    foreach (['Full body massage', 'Hot stones', 'Back and neck', 'Foot massage'] as $order => $name) {
        leisureFacility($name, ServiceCategory::Spa, 45_000, ['sort_order' => $order + 1, 'duration_minutes' => 60]);
    }
    leisureFacility('DEMO VIP', ServiceCategory::Vip, 30_000, ['is_demo' => true]);

    $html = $this->get('/')->assertOk()->getContent();

    expect($html)->toMatch('/id="leisure-heading".*Day Visit.*leisure-facilities#vip-1-area.*VIP 2 Area.*id="spa-heading".*Full body massage.*60 min.*Back and neck/s')
        ->not->toContain('Decorations')
        ->not->toContain('Foot massage')
        ->not->toContain('DEMO VIP');
});

it('LSR-01 shows a facility\'s first photo large and the rest as thumbnails', function (): void {
    $facility = leisureFacility('VIP 1 Area', ServiceCategory::Vip, 10_000);
    foreach (['lounge', 'bathroom'] as $name) {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR."{$name}.jpg";
        imagejpeg(imagecreatetruecolor(60, 40), $path);
        $facility->addMedia($path)->withCustomProperties(['alt' => ucfirst($name)])->toMediaCollection('gallery');
    }

    expect($this->get('/leisure-facilities')->assertOk()->getContent())
        ->toMatch('/lounge[^"]*" *\s*alt="Lounge".*More photos of VIP 1 Area.*bathroom[^"]*"\s*alt="Bathroom"/s');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');
