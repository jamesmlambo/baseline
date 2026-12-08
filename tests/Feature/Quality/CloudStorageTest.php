<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Listeners\PictureRefused;
use App\Listeners\StripImageMetadata;
use App\Models\AccommodationType;
use App\Models\Task;
use App\Models\User;
use App\Rules\CleanablePicture;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Laravel Cloud stores files in buckets (S3-style), not on the server disk, which is wiped on every deploy.
 */
function useCloudStyleDisk(string $name): void
{
    config(["filesystems.disks.{$name}" => ['driver' => 's3', 'key' => 'x', 'secret' => 'x', 'region' => 'auto', 'bucket' => $name]]);
    Storage::fake($name);
}

function jpegWithExif(string $marker): string
{
    $path = tempnam(sys_get_temp_dir(), 'exif').'.jpg';
    imagejpeg(imagecreatetruecolor(40, 30), $path);
    $payload = "Exif\0\0II*\0\x08\0\0\0\0\0".$marker;
    $jpeg = (string) file_get_contents($path);
    file_put_contents($path, substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($payload) + 2).$payload.substr($jpeg, 2));

    return $path;
}

it('SEC-08 still removes location data from photos stored in cloud buckets', function (): void {
    useCloudStyleDisk('public');
    Exceptions::fake();
    $type = AccommodationType::factory()->create();

    $media = $type->addMedia(jpegWithExif('GPS-SECRET-LOCATION'))->toMediaCollection('gallery');
    Exceptions::assertNothingReported();
    $stored = (string) Storage::disk('public')->get($media->getPathRelativeToRoot());

    expect($stored)->not->toContain('GPS-SECRET-LOCATION')
        ->and($media->fresh()->size)->toBe(strlen($stored));
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('PRIV-01 keeps private photos on the default disk, which is the private bucket on Laravel Cloud', function (): void {
    useCloudStyleDisk('private-bucket');
    config(['filesystems.default' => 'private-bucket']);
    $task = Task::query()->create(['type' => TaskType::Repairs, 'title' => 'Fix tap', 'status' => 'open', 'priority' => 'normal', 'source' => 'manual']);

    $media = $task->addMedia(jpegWithExif('x'))->toMediaCollection('photos');

    expect($media->disk)->toBe('private-bucket')
        ->and(Storage::disk('private-bucket')->exists($media->getPathRelativeToRoot()))->toBeTrue();
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('creates the first Owner with a one-time password, and never overwrites an existing user', function (): void {
    $this->artisan('app:create-owner', ['email' => 'Owner@Example.test', 'name' => 'Lodge Owner'])
        ->expectsOutputToContain('Owner owner@example.test created.')
        ->expectsOutputToContain('One-time password:')
        ->assertSuccessful();

    $owner = User::query()->where('email', 'owner@example.test')->sole();

    expect($owner->hasRole(StaffRole::Owner->value))->toBeTrue()
        ->and($owner->is_active)->toBeTrue()
        ->and(Hash::needsRehash($owner->password))->toBeFalse();

    $this->artisan('app:create-owner', ['email' => 'owner@example.test', 'name' => 'Someone Else'])->assertFailed();

    expect(User::query()->where('email', 'owner@example.test')->sole()->name)->toBe('Lodge Owner');
});

it('REVIEW H-06 never opens a picture over the pixel budget in full', function (): void {
    useCloudStyleDisk('public');
    Exceptions::fake();
    Log::spy();
    config(['operations.images.max_pixels' => 1000]);
    $type = AccommodationType::factory()->create();
    $path = jpegWithExif('GPS-SECRET-LOCATION');
    $uploaded = (string) file_get_contents($path);

    expect(StripImageMetadata::overBudget(StripImageMetadata::pixels(jpegWithExif('x'))))->toBeTrue();

    if (extension_loaded('imagick')) {
        // Read at a reduced size and saved clean.
        $media = $type->addMedia($path)->toMediaCollection('gallery');

        expect((string) Storage::disk('public')->get($media->getPathRelativeToRoot()))->not->toContain('GPS-SECRET-LOCATION');
    } else {
        // VERIFY N-05: without ImageMagick it is refused and removed, never kept with its location data.
        expect(fn () => $type->addMedia($path)->toMediaCollection('gallery'))->toThrow(PictureRefused::class, 'too large');

        expect($type->fresh()->getMedia('gallery'))->toBeEmpty()
            ->and(collect(Storage::disk('public')->allFiles())->filter(fn (string $file): bool => str_contains((string) Storage::disk('public')->get($file), 'GPS-SECRET-LOCATION')))->toBeEmpty();
    }
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY N-05 removes a picture that cannot be read at all, instead of keeping it uncleaned', function (): void {
    useCloudStyleDisk('public');
    $type = AccommodationType::factory()->create();
    $path = tempnam(sys_get_temp_dir(), 'bad').'.jpg';
    // Starts like a JPEG so it is taken for a picture, but has no readable dimensions.
    file_put_contents($path, "\xFF\xD8\xFF\xE1".str_repeat('GPS-SECRET-LOCATION', 20));

    expect(fn () => $type->addMedia($path)->toMediaCollection('gallery'))->toThrow(PictureRefused::class);

    expect($type->fresh()->getMedia('gallery'))->toBeEmpty()
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('VERIFY N-05 tells the person choosing a picture why it is refused, before anything opens it', function (): void {
    config(['operations.images.max_pixels' => 12_000_000, 'operations.images.refuse_pixels' => 80_000_000]);

    expect(StripImageMetadata::refusal(0))->toContain('could not be read')
        ->and(StripImageMetadata::refusal(90_000_000))->toContain('too large (90 megapixels)')
        ->and(StripImageMetadata::refusal(1_000_000))->toBeNull()
        // Between the two limits it depends on whether this server can shrink it without opening it in full.
        ->and(StripImageMetadata::refusal(20_000_000) === null)->toBe(extension_loaded('imagick'));

    $failures = [];
    config(['operations.images.refuse_pixels' => 1000]);
    (new CleanablePicture)->validate('photo', UploadedFile::fake()->image('room.jpg', 40, 30), function (string $message) use (&$failures): void {
        $failures[] = $message;
    });

    expect($failures)->toHaveCount(1)->and($failures[0])->toContain('too large');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('REVIEW H-06 still cleans a picture inside the pixel budget', function (): void {
    config(['operations.images.max_pixels' => 12_000_000]);

    expect(StripImageMetadata::overBudget(40 * 30))->toBeFalse()
        ->and(StripImageMetadata::overBudget(12_000_001))->toBeTrue();

    config(['operations.images.max_pixels' => 0]);
    expect(StripImageMetadata::overBudget(900_000_000))->toBeFalse();
});
