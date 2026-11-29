<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Filament\Resources\AccommodationTypes\Pages\EditAccommodationType;
use App\Models\AccommodationType;
use Filament\Facades\Filament;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    Storage::fake('public');
    Storage::fake('local');
});

function roomPhoto(string $name): string
{
    $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.$name;
    imagejpeg(imagecreatetruecolor(60, 40), $path);

    return $path;
}

it('WEB-07 uses the separate header photo as the room banner, and shows every gallery photo as a card', function (): void {
    $type = AccommodationType::factory()->create(['slug' => 'garden-room']);
    $type->addMedia(roomPhoto('banner.jpg'))->toMediaCollection('header');
    $type->addMedia(roomPhoto('bed.jpg'))->toMediaCollection('gallery');

    $html = $this->get('/rooms/garden-room')->assertOk()->getContent();

    expect($type->fresh()->headerImageUrl())->toContain('banner')
        ->and($html)->toContain('banner')
        ->and($html)->toMatch('/aria-label="Photos".*bed-card\.webp/s')
        ->and($html)->toMatch('/bed-card\.webp".*data-lightbox="room" data-full="[^"]*bed[^"]*"/s')
        ->and($html)->toContain('id="lightbox"');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('WEB-07 falls back to the first gallery photo when there is no header photo', function (): void {
    $type = AccommodationType::factory()->create(['slug' => 'garden-room']);
    $type->addMedia(roomPhoto('first.jpg'))->toMediaCollection('gallery');
    $type->addMedia(roomPhoto('second.jpg'))->toMediaCollection('gallery');

    expect($type->fresh()->headerImageUrl())->toContain('first');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('WEB-07 saves the header photo from its own upload box, on the public disk, one per room type', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Owner));
    $type = AccommodationType::factory()->create();

    Livewire::test(EditAccommodationType::class, ['record' => $type->getRouteKey()])
        ->assertSee('Header photo')
        ->fillForm(['header' => [UploadedFile::fake()->image('banner.jpg', 160, 90)]])
        ->call('save')
        ->assertHasNoFormErrors();

    $header = $type->fresh()->getMedia('header');

    expect($header)->toHaveCount(1)
        ->and($header->first()->disk)->toBe('public')
        ->and($type->fresh()->getMedia('gallery'))->toHaveCount(0);
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');
