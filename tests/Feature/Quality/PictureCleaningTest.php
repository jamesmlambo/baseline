<?php

declare(strict_types=1);

require_once __DIR__.'/../Staff/StaffTestHelpers.php';

use App\Enums\StaffRole;
use App\Listeners\PictureRefused;
use App\Models\AccommodationType;
use App\Services\Staff\EmployeeProfiles;
use App\Support\PictureCleaner;
use App\Support\PictureInspector;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Config;
use League\Flysystem\Filesystem as Flysystem;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnableToWriteFile;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;

/** A made-up position, written the way a phone camera writes it: a real EXIF block with a GPS section. */
function gpsExifBlock(): string
{
    $rational = fn (int ...$parts): string => implode('', array_map(fn (int $part): string => pack('VV', $part, 1), $parts));
    $entry = fn (int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count).str_pad($value, 4, "\0");

    return "II*\0".pack('V', 8)
        .pack('v', 1).$entry(0x8825, 4, 1, pack('V', 26)).pack('V', 0)
        .pack('v', 4)
        .$entry(0x0001, 2, 2, "S\0").$entry(0x0002, 5, 3, pack('V', 80))
        .$entry(0x0003, 2, 2, "E\0").$entry(0x0004, 5, 3, pack('V', 104))
        .pack('V', 0)
        .$rational(25, 44, 12).$rational(28, 13, 45);
}

function cleaningDisk(): void
{
    config(['filesystems.disks.public' => ['driver' => 's3', 'key' => 'x', 'secret' => 'x', 'region' => 'auto', 'bucket' => 'public']]);
    Storage::fake('public');
}

/**
 * @param  list<array{0: int, 1: string}>  $segments  marker and contents, placed before the picture data
 */
function jpegCarrying(array $segments): string
{
    $path = tempnam(sys_get_temp_dir(), 'pic').'.jpg';
    imagejpeg(imagecreatetruecolor(40, 30), $path);
    $jpeg = (string) file_get_contents($path);
    $extra = implode('', array_map(fn (array $segment): string => "\xFF".chr($segment[0]).pack('n', strlen($segment[1]) + 2).$segment[1], $segments));
    file_put_contents($path, substr($jpeg, 0, 2).$extra.substr($jpeg, 2));

    return $path;
}

/**
 * @param  list<array{0: string, 1: string}>  $chunks  type and contents, placed straight after the header
 */
function pngCarrying(array $chunks): string
{
    $path = tempnam(sys_get_temp_dir(), 'pic').'.png';
    imagepng(imagecreatetruecolor(40, 30), $path);
    $png = (string) file_get_contents($path);
    $extra = implode('', array_map(fn (array $chunk): string => pack('N', strlen($chunk[1])).$chunk[0].$chunk[1].pack('N', crc32($chunk[0].$chunk[1])), $chunks));
    // Eight bytes of signature, then the 25-byte header chunk.
    file_put_contents($path, substr($png, 0, 33).$extra.substr($png, 33));

    return $path;
}

function webpCarryingExif(): string
{
    $path = tempnam(sys_get_temp_dir(), 'pic').'.webp';
    imagewebp(imagecreatetruecolor(40, 30), $path);
    $exif = gpsExifBlock();
    $webp = (string) file_get_contents($path).'EXIF'.pack('V', strlen($exif)).$exif;
    file_put_contents($path, substr($webp, 0, 4).pack('V', strlen($webp) - 8).substr($webp, 8));

    return $path;
}

it('VERIFY-2 R2-03 finds real GPS, XMP and IPTC data in a picture file, and none in a plain one', function (): void {
    $gps = jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock()]]);

    // The made-up fixture really is what a camera writes: PHP itself reads a position out of it.
    expect(exif_read_data($gps))->toHaveKeys(['GPSLatitude', 'GPSLongitude'])
        ->and(PictureInspector::inspect($gps, 'image/jpeg')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(jpegCarrying([[0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta/>"]]), 'image/jpeg')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(jpegCarrying([[0xED, "Photoshop 3.0\08BIM"]]), 'image/jpeg')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(pngCarrying([['eXIf', gpsExifBlock()]]), 'image/png')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(pngCarrying([['iTXt', "XML:com.adobe.xmp\0\0\0\0\0<x:xmpmeta/>"]]), 'image/png')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(webpCarryingExif(), 'image/webp')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(jpegCarrying([]), 'image/jpeg'))->toBe(['metadata' => false, 'animated' => false])
        ->and(PictureInspector::inspect(pngCarrying([]), 'image/png'))->toBe(['metadata' => false, 'animated' => false])
        // A file that is not what it says it is can never be passed as clean.
        ->and(PictureInspector::inspect(pngCarrying([]), 'image/jpeg')['metadata'])->toBeTrue();
})->skip(! function_exists('imagewebp') || ! function_exists('exif_read_data'), 'GD with WebP and EXIF needed');

it('VERIFY-2 R2-03 stores every kind of picture without its GPS, XMP or IPTC data', function (string $mime, Closure $picture): void {
    cleaningDisk();
    $type = AccommodationType::factory()->create();

    $media = $type->addMedia($picture())->toMediaCollection('gallery');

    $stored = tempnam(sys_get_temp_dir(), 'stored');
    file_put_contents($stored, Storage::disk('public')->get($media->getPathRelativeToRoot()));

    expect($media->mime_type)->toBe($mime)
        ->and(PictureInspector::inspect($stored, $mime))->toBe(['metadata' => false, 'animated' => false])
        ->and(getimagesize($stored)[0])->toBe(40)
        ->and($media->fresh()->size)->toBe(filesize($stored));

    if ($mime === 'image/jpeg') {
        expect(exif_read_data($stored))->not->toHaveKey('GPSLatitude');
    }
})->with([
    'JPEG with a GPS position' => ['image/jpeg', fn (): string => jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock()]])],
    'JPEG with XMP and IPTC' => ['image/jpeg', fn (): string => jpegCarrying([[0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta/>"], [0xED, "Photoshop 3.0\08BIM"]])],
    'PNG with a GPS position' => ['image/png', fn (): string => pngCarrying([['eXIf', gpsExifBlock()]])],
    'PNG with XMP' => ['image/png', fn (): string => pngCarrying([['iTXt', "XML:com.adobe.xmp\0\0\0\0\0<x:xmpmeta/>"]])],
    'WebP with a GPS position' => ['image/webp', fn (): string => webpCarryingExif()],
])->skip(! function_exists('imagewebp') || ! function_exists('exif_read_data'), 'GD with WebP and EXIF needed');

it('VERIFY-2 R2-04 has already cleaned a picture by the time it reaches storage', function (): void {
    cleaningDisk();
    $type = AccommodationType::factory()->create();
    $seenInStorage = null;

    // The first moment anything else can look at the stored file.
    Event::listen(MediaHasBeenAddedEvent::class, function (MediaHasBeenAddedEvent $event) use (&$seenInStorage): void {
        $seenInStorage = (string) Storage::disk('public')->get($event->media->getPathRelativeToRoot());
    });

    $type->addMedia(jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock().'GPS-SECRET-LOCATION']]))->toMediaCollection('gallery');

    expect($seenInStorage)->not->toBeNull()->not->toContain('GPS-SECRET-LOCATION')->not->toContain('Exif');
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-2 R2-04 keeps no record of a picture when storage refuses it', function (): void {
    config(['filesystems.disks.public' => ['driver' => 's3', 'key' => 'x', 'secret' => 'x', 'region' => 'auto', 'bucket' => 'public']]);
    $adapter = new class(sys_get_temp_dir().'/refusing-bucket') extends LocalFilesystemAdapter
    {
        public function writeStream(string $path, $contents, Config $config): void
        {
            throw UnableToWriteFile::atLocation($path, 'the bucket is unavailable');
        }
    };
    Storage::set('public', new FilesystemAdapter(new Flysystem($adapter), $adapter, ['driver' => 's3']));
    $type = AccommodationType::factory()->create();

    expect(fn () => $type->addMedia(jpegCarrying([]))->toMediaCollection('gallery'))->toThrow(Exception::class);

    expect($type->fresh()->getMedia('gallery'))->toBeEmpty();
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-2 R2-03 refuses moving pictures and picture types it cannot clean', function (): void {
    cleaningDisk();
    $type = AccommodationType::factory()->create();
    $moving = pngCarrying([['acTL', pack('NN', 2, 0)]]);

    expect(fn () => $type->addMedia($moving)->toMediaCollection('gallery'))->toThrow(PictureRefused::class, 'Moving pictures')
        ->and(Storage::disk('public')->allFiles())->toBeEmpty()
        ->and($type->fresh()->getMedia('gallery'))->toBeEmpty();

    $gif = tempnam(sys_get_temp_dir(), 'pic').'.gif';
    imagegif(imagecreatetruecolor(4, 4), $gif);
    PictureCleaner::clean($gif, 'image/gif');
    file_put_contents($gif, file_get_contents($gif)."!\xFF\x0BXMP DataXMP<x:xmpmeta/>");

    expect(fn () => PictureCleaner::clean($gif, 'image/gif'))->toThrow(PictureRefused::class, 'hidden details')
        ->and(fn () => PictureCleaner::clean($gif, 'image/bmp'))->toThrow(PictureRefused::class, 'not accepted');
})->skip(! function_exists('imagegif'), 'GD not available');

it('VERIFY-2 the picture size limits cannot be switched off by a setting of zero', function (): void {
    config(['operations.images.max_pixels' => 0, 'operations.images.refuse_pixels' => -1]);

    expect(PictureCleaner::overBudget(12_000_001))->toBeTrue()
        ->and(PictureCleaner::overBudget(12_000_000))->toBeFalse()
        ->and(PictureCleaner::refusal(80_000_001))->toContain('too large');
});

it('VERIFY-2 R2-08 keeps the profile photo already waiting when its replacement is refused', function (): void {
    Storage::fake('local');
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);
    $profiles = app(EmployeeProfiles::class);

    $profiles->submit($employee, [], jpegCarrying([]), $user);
    $waiting = $employee->fresh()->getFirstMedia('pending_photo');
    $submitted = $employee->fresh()->changes_submitted_at;

    expect(fn () => $profiles->submit($employee->fresh(), [], pngCarrying([['acTL', pack('NN', 2, 0)]]), $user))->toThrow(PictureRefused::class);

    $after = $employee->fresh();

    expect($after->getMedia('pending_photo'))->toHaveCount(1)
        ->and($after->getFirstMedia('pending_photo')->is($waiting))->toBeTrue()
        ->and(Storage::disk($waiting->disk)->exists($waiting->getPathRelativeToRoot()))->toBeTrue()
        ->and($after->changes_submitted_at->equalTo($submitted))->toBeTrue();

    // A good replacement does take its place.
    $profiles->submit($after, [], jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock()]]), $user);

    expect($employee->fresh()->getMedia('pending_photo'))->toHaveCount(1)
        ->and($employee->fresh()->getFirstMedia('pending_photo')->is($waiting))->toBeFalse();
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-2 cleans a photo that arrives from the staff app with no picture extension', function (): void {
    Storage::fake('local');
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);
    $nameless = tempnam(sys_get_temp_dir(), 'php');
    copy(jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock()]]), $nameless);

    app(EmployeeProfiles::class)->submit($employee, [], $nameless, $user);

    $photo = $employee->fresh()->getFirstMedia('pending_photo');
    $stored = tempnam(sys_get_temp_dir(), 'stored');
    file_put_contents($stored, Storage::disk($photo->disk)->get($photo->getPathRelativeToRoot()));

    expect(PictureInspector::inspect($stored, 'image/jpeg')['metadata'])->toBeFalse()
        ->and(exif_read_data($stored))->not->toHaveKey('GPSLatitude');
})->skip(! function_exists('exif_read_data'), 'EXIF not available');

it('VERIFY-2 cleans a Smart TV background photo before it is stored on the public disk', function (): void {
    Storage::fake('public');
    $upload = new UploadedFile(jpegCarrying([[0xE1, 'Exif  '.gpsExifBlock().'GPS-SECRET-LOCATION']]), 'lodge.jpg', 'image/jpeg', null, true);

    $stored = PictureCleaner::storeCleaned($upload, 'public', 'tv/backgrounds');

    expect($stored)->toStartWith('tv/backgrounds/')
        ->and((string) Storage::disk('public')->get($stored))->not->toContain('GPS-SECRET-LOCATION')->not->toContain('Exif');

    $moving = new UploadedFile(pngCarrying([['acTL', pack('NN', 2, 0)]]), 'moving.png', 'image/png', null, true);

    expect(fn () => PictureCleaner::storeCleaned($moving, 'public', 'tv/backgrounds'))->toThrow(PictureRefused::class)
        ->and(Storage::disk('public')->allFiles())->toHaveCount(1);
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('QA-02 with ImageMagick, shrinks a picture over the pixel budget and leaves no GPS, XMP or IPTC data in it', function (): void {
    config(['operations.images.max_pixels' => 1000]);
    $path = jpegCarrying([
        [0xE1, "Exif\0\0".gpsExifBlock().'GPS-SECRET-LOCATION'],
        [0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>XMP-SECRET-OWNER</x:xmpmeta>"],
        [0xED, "Photoshop 3.0\0".'IPTC-SECRET-CAPTION'],
    ]);

    expect(PictureInspector::inspect($path, 'image/jpeg')['metadata'])->toBeTrue()
        ->and(PictureCleaner::overBudget(PictureCleaner::pixels($path)))->toBeTrue();

    // 40 x 30 is over this budget, so this takes the ImageMagick route, not the GD one.
    PictureCleaner::clean($path, 'image/jpeg');

    expect(PictureInspector::inspect($path, 'image/jpeg'))->toBe(['metadata' => false, 'animated' => false])
        ->and((string) file_get_contents($path))
        ->not->toContain('GPS-SECRET-LOCATION')
        ->not->toContain('XMP-SECRET-OWNER')
        ->not->toContain('IPTC-SECRET-CAPTION')
        ->not->toContain('Exif')
        // It is resized to fit a 2,560-pixel side, whatever the budget, and is still a readable picture.
        ->and(max(array_slice((array) getimagesize($path), 0, 2)))->toBeGreaterThan(0)->toBeLessThanOrEqual(2560);
})->skip(! extension_loaded('imagick'), 'ImageMagick not available');

it('QA-02 makes the web sizes of a stored picture without any GPS, XMP or IPTC data, whichever picture tool the server has', function (): void {
    cleaningDisk();
    // Made straight away instead of by a queued job, so they exist to be read here.
    config(['media-library.queue_conversions_by_default' => false]);
    $type = AccommodationType::factory()->create();

    $media = $type->addMedia(jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock().'GPS-SECRET-LOCATION']]))->toMediaCollection('gallery');

    $files = collect(Storage::disk('public')->allFiles());

    // The original plus the sizes the media library generated from it (with ImageMagick where it is installed).
    expect($media->getGeneratedConversions()->filter()->isNotEmpty())->toBeTrue()
        ->and($files->count())->toBeGreaterThan(1)
        ->and($files->filter(function (string $file): bool {
            $contents = (string) Storage::disk('public')->get($file);

            return str_contains($contents, 'GPS-SECRET-LOCATION') || str_contains($contents, 'Exif');
        })->all())->toBe([]);
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');
