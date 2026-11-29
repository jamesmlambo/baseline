<?php

declare(strict_types=1);

use App\Enums\ServiceCategory;
use App\Models\Page;
use App\Models\Service;
use Database\Seeders\SettingSeeder;
use Database\Seeders\WebsiteContentSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
    $this->seed([SettingSeeder::class, WebsiteContentSeeder::class]);
});

function spaTreatment(string $name, int $cents, array $attributes = []): Service
{
    return Service::query()->create([
        'name' => $name,
        'slug' => str($name)->slug()->value(),
        'category' => ServiceCategory::Spa,
        'description' => 'Includes use of the lodge facilities.',
        'duration_minutes' => 60,
        'price_cents' => $cents,
        'opening_hours' => [],
        'bookable_by_guests' => false,
        ...$attributes,
    ]);
}

it('LSR-01 lists the active spa treatments with duration and price per person on the spa page', function (): void {
    spaTreatment('Foot massage', 18_000, ['duration_minutes' => 30, 'sort_order' => 2]);
    spaTreatment('Full body massage', 45_000, ['sort_order' => 1]);
    spaTreatment('Old facial', 30_000, ['is_active' => false]);
    spaTreatment('DEMO Spa massage', 45_000, ['is_demo' => true]);
    Service::query()->create(['name' => 'Braai area', 'slug' => 'braai-area', 'category' => ServiceCategory::Braai, 'duration_minutes' => 180, 'price_cents' => 15_000, 'opening_hours' => []]);

    $html = $this->get('/spa-and-massage')->assertOk()->assertSee('Treatments &amp; prices', false)->getContent();

    expect($html)->toMatch('/Full body massage.*60 min.*R 450\.00.*per person.*Foot massage.*30 min.*R 180\.00/s')
        ->not->toContain('Old facial')
        ->not->toContain('DEMO Spa massage')
        ->not->toContain('Braai area')
        ->toContain('Book a Spa Treatment');
});

it('LSR-01 shows no price list on other pages', function (): void {
    spaTreatment('Full body massage', 45_000);

    $this->get('/about-us')->assertOk()->assertDontSee('Treatments &amp; prices', false);
});

it('LSR-01 shows each treatment\'s photo next to its price', function (): void {
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'hot-stones.jpg';
    imagejpeg(imagecreatetruecolor(60, 40), $path);
    spaTreatment('Full body massage with hot stones', 49_000)->addMedia($path)->withCustomProperties(['alt' => 'Hot stone massage'])->toMediaCollection('photo');
    spaTreatment('Foot massage', 18_000, ['sort_order' => 2]);

    expect($this->get('/spa-and-massage')->assertOk()->getContent())
        ->toMatch('/hot-stones.*alt="Hot stone massage".*Full body massage with hot stones.*R 490\.00/s');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('WEB-03 shows a page\'s gallery photos as cards', function (): void {
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'spa-room.jpg';
    imagejpeg(imagecreatetruecolor(60, 40), $path);
    Page::query()->where('key', 'spa')->firstOrFail()->addMedia($path)->withCustomProperties(['alt' => 'Spa treatment room'])->toMediaCollection('gallery');

    expect($this->get('/spa-and-massage')->assertOk()->getContent())
        ->toMatch('/aria-label="Photos".*spa-room.*alt="Spa treatment room"/s');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');
