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
        // It is saved inside the pixel budget itself, never larger than it was, and is still a readable picture.
        ->and(PictureCleaner::pixels($path))->toBeGreaterThan(0)->toBeLessThanOrEqual(1000);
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

/**
 * A disk that looks like the given driver but whose writes go through the given closure.
 *
 * @param  Closure(string, string): void  $write  receives the path and the contents, and the folder as its scope
 */
function misbehavingDisk(string $disk, string $driver, Closure $write): string
{
    $root = sys_get_temp_dir().'/misbehaving-'.bin2hex(random_bytes(4));
    config(["filesystems.disks.{$disk}" => $driver === 's3'
        ? ['driver' => 's3', 'key' => 'x', 'secret' => 'x', 'region' => 'auto', 'bucket' => $disk]
        : ['driver' => 'local', 'root' => $root]]);
    $adapter = new class($root, $write) extends LocalFilesystemAdapter
    {
        public function __construct(string $root, private Closure $write)
        {
            parent::__construct($root);
        }

        public function writeStream(string $path, $contents, Config $config): void
        {
            $this->write($path, ($this->write)($path, (string) stream_get_contents($contents)), $config);
        }

        public function write(string $path, string $contents, Config $config): void
        {
            parent::write($path, $contents, $config);
        }
    };
    Storage::set($disk, new FilesystemAdapter(new Flysystem($adapter), $adapter, ['driver' => $driver, 'root' => $root, 'throw' => false]));

    return $root;
}

it('VERIFY-3 R3-02 refuses a picture, and keeps no record of it, when a local disk answers false instead of failing loudly', function (): void {
    misbehavingDisk('public', 'local', fn (string $path, string $contents): string => throw UnableToWriteFile::atLocation($path, 'the disk is full'));
    $type = AccommodationType::factory()->create();

    expect(fn () => $type->addMedia(jpegCarrying([]))->toMediaCollection('gallery'))->toThrow(PictureRefused::class);

    expect($type->fresh()->getMedia('gallery'))->toBeEmpty()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-3 R3-02 refuses a picture whose stored copy is not the cleaned copy, and removes the part-written file', function (string $driver, Closure $spoil): void {
    misbehavingDisk('public', $driver, $spoil);
    $type = AccommodationType::factory()->create();
    $announced = false;
    Event::listen(MediaHasBeenAddedEvent::class, function () use (&$announced): void {
        $announced = true;
    });

    expect(fn () => $type->addMedia(jpegCarrying([]))->toMediaCollection('gallery'))->toThrow(PictureRefused::class);

    // Nothing was told the picture exists, and neither a record nor a file is left.
    expect($announced)->toBeFalse()
        ->and($type->fresh()->getMedia('gallery'))->toBeEmpty()
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with([
    'a bucket that stored only part of it' => ['s3', fn (string $path, string $contents): string => substr($contents, 0, 100)],
    'a bucket that stored different bytes of the same length' => ['s3', fn (string $path, string $contents): string => strrev($contents)],
    'a local disk that stored only part of it' => ['local', fn (string $path, string $contents): string => substr($contents, 0, 100)],
])->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-3 R3-02 keeps the profile photo already waiting when storage does not take its replacement', function (): void {
    Storage::fake('local');
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);
    $profiles = app(EmployeeProfiles::class);

    $profiles->submit($employee, [], jpegCarrying([]), $user);
    $waiting = $employee->fresh()->getFirstMedia('pending_photo');
    $kept = (string) Storage::disk($waiting->disk)->get($waiting->getPathRelativeToRoot());
    $root = Storage::disk($waiting->disk)->path('');

    // From now on the disk takes nothing new, and says so only by answering false.
    $adapter = new class($root) extends LocalFilesystemAdapter
    {
        public function writeStream(string $path, $contents, Config $config): void
        {
            throw UnableToWriteFile::atLocation($path, 'the disk is full');
        }
    };
    Storage::set($waiting->disk, new FilesystemAdapter(new Flysystem($adapter), $adapter, ['driver' => 'local', 'root' => $root, 'throw' => false]));

    expect(fn () => $profiles->submit($employee->fresh(), [], jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock()]]), $user))->toThrow(PictureRefused::class);

    $after = $employee->fresh();

    expect($after->getMedia('pending_photo'))->toHaveCount(1)
        ->and($after->getFirstMedia('pending_photo')->is($waiting))->toBeTrue()
        ->and((string) Storage::disk($waiting->disk)->get($waiting->getPathRelativeToRoot()))->toBe($kept);
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-3 R3-02 removes a Smart TV background whose stored copy is not the cleaned copy', function (): void {
    misbehavingDisk('public', 'local', fn (string $path, string $contents): string => substr($contents, 0, 50));
    $upload = new UploadedFile(jpegCarrying([]), 'lodge.jpg', 'image/jpeg', null, true);

    expect(fn () => PictureCleaner::storeCleaned($upload, 'public', 'tv/backgrounds'))->toThrow(PictureRefused::class)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

it('VERIFY-3 R3-03 works out a saved size that fits the pixel budget and the longest side, keeps the shape and never enlarges', function (int $budget, int $width, int $height): void {
    config(['operations.images.max_pixels' => $budget]);

    [$savedWidth, $savedHeight] = PictureCleaner::sizeWithinBudget($width, $height);

    expect($savedWidth * $savedHeight)->toBeLessThanOrEqual($budget)
        ->and(max($savedWidth, $savedHeight))->toBeLessThanOrEqual(2560)
        ->and($savedWidth)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual($width)
        ->and($savedHeight)->toBeGreaterThanOrEqual(1)->toBeLessThanOrEqual($height);

    // The shape is kept to within the one pixel that rounding costs.
    if (min($savedWidth, $savedHeight) > 20) {
        expect(abs($savedWidth / $savedHeight - $width / $height))->toBeLessThan(0.05 * $width / $height);
    }
})->with([
    'a 24-megapixel camera photo, default budget' => [12_000_000, 6000, 4000],
    'a 50-megapixel phone photo, default budget' => [12_000_000, 8160, 6120],
    'a tall panorama' => [12_000_000, 3000, 20000],
    'a budget below the longest-side size' => [2_000_000, 6000, 4000],
    'a very small budget' => [1000, 40, 30],
    'a budget of one pixel' => [1, 40, 30],
    'a one-pixel-high strip' => [1000, 9000, 1],
]);

it('VERIFY-3 R3-03 leaves the size alone when a picture is already inside both limits', function (): void {
    config(['operations.images.max_pixels' => 12_000_000]);

    expect(PictureCleaner::sizeWithinBudget(1600, 1200))->toBe([1600, 1200])
        ->and(PictureCleaner::sizeWithinBudget(0, 1200))->toBe([0, 0]);
});

it('VERIFY-3 R3-03 with ImageMagick, saves an over-budget picture inside the budget, of every type, and never larger', function (string $mime, Closure $picture): void {
    config(['operations.images.max_pixels' => 1000]);
    $path = $picture();

    // 40 x 30 is 1,200 pixels: over this budget, so this takes the ImageMagick route.
    try {
        PictureCleaner::clean($path, $mime);
    } catch (PictureRefused $refused) {
        // The file is left as ImageMagick wrote it: say what is in it, so a refusal on another machine can be read.
        test()->fail($refused->getMessage().' Saved file: '.pictureStructure($path, $mime));
    }

    [$width, $height] = array_slice((array) getimagesize($path), 0, 2);

    expect($width * $height)->toBeGreaterThan(0)->toBeLessThanOrEqual(1000)
        ->and($width)->toBeLessThanOrEqual(40)
        ->and($height)->toBeLessThanOrEqual(30)
        ->and(PictureInspector::inspect($path, $mime))->toBe(['metadata' => false, 'animated' => false])
        ->and((string) file_get_contents($path))->not->toContain('SECRET');
})->with([
    'JPEG' => ['image/jpeg', fn (): string => jpegCarrying([[0xE1, "Exif\0\0".gpsExifBlock().'GPS-SECRET-LOCATION']])],
    'PNG' => ['image/png', fn (): string => pngCarrying([['tEXt', "Comment\0OWNER-SECRET-NAME"], ['eXIf', gpsExifBlock()]])],
    'WebP' => ['image/webp', fn (): string => webpCarryingExif()],
])->skip(! extension_loaded('imagick') || ! function_exists('imagewebp'), 'ImageMagick not available');

it('VERIFY-3 R3-03 treats everything besides the picture as carried data: comments, unknown blocks, text and bytes after the end', function (): void {
    $jpeg = (string) file_get_contents(jpegCarrying([]));
    $png = (string) file_get_contents(pngCarrying([]));
    $webpPath = tempnam(sys_get_temp_dir(), 'pic').'.webp';
    imagewebp(imagecreatetruecolor(40, 30), $webpPath);
    $webp = (string) file_get_contents($webpPath);
    $gifPath = tempnam(sys_get_temp_dir(), 'pic').'.gif';
    imagegif(imagecreatetruecolor(40, 30), $gifPath);
    $gif = (string) file_get_contents($gifPath);

    $verdict = function (string $bytes, string $mime): array {
        $path = tempnam(sys_get_temp_dir(), 'inspect');
        file_put_contents($path, $bytes);

        return PictureInspector::inspect($path, $mime);
    };
    $clean = ['metadata' => false, 'animated' => false];

    // What the picture library itself writes is clean, for every type.
    expect($verdict($jpeg, 'image/jpeg'))->toBe($clean)
        ->and($verdict($png, 'image/png'))->toBe($clean)
        ->and($verdict($webp, 'image/webp'))->toBe($clean)
        // VERIFY-4 R4-03: a GIF that passes also says how many frames it has.
        ->and($verdict($gif, 'image/gif'))->toBe($clean + ['frames' => 1]);

    // JPEG: a comment, an application block of an unknown kind, bytes after the end, and a file cut short.
    expect(PictureInspector::inspect(jpegCarrying([[0xFE, 'Taken at 12 Hidden Street']]), 'image/jpeg')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(jpegCarrying([[0xE5, 'PRIVATE-MAKER-NOTE']]), 'image/jpeg')['metadata'])->toBeTrue()
        ->and($verdict($jpeg.'HIDDEN-AFTER-THE-END', 'image/jpeg')['metadata'])->toBeTrue()
        ->and($verdict(substr($jpeg, 0, -2), 'image/jpeg')['metadata'])->toBeTrue();

    // PNG: plain text under any name, a date, an unknown block, bytes after the end, and a file cut short.
    expect(PictureInspector::inspect(pngCarrying([['tEXt', "Author\0A Real Person"]]), 'image/png')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(pngCarrying([['tIME', pack('nCCCCC', 2026, 12, 8, 10, 0, 0)]]), 'image/png')['metadata'])->toBeTrue()
        ->and(PictureInspector::inspect(pngCarrying([['prVt', 'something']]), 'image/png')['metadata'])->toBeTrue()
        ->and($verdict($png.'HIDDEN-AFTER-THE-END', 'image/png')['metadata'])->toBeTrue()
        ->and($verdict(substr($png, 0, -6), 'image/png')['metadata'])->toBeTrue();

    // WebP: a stated size that is not the real size (a hidden tail, or a missing end), and an unknown block.
    $unknown = $webp.'JUNK'.pack('V', 4).'DATA';
    expect($verdict($webp.'HIDDEN-AFTER-THE-END', 'image/webp')['metadata'])->toBeTrue()
        ->and($verdict(substr($webp, 0, -10), 'image/webp')['metadata'])->toBeTrue()
        ->and($verdict(substr($unknown, 0, 4).pack('V', strlen($unknown) - 8).substr($unknown, 8), 'image/webp')['metadata'])->toBeTrue();

    // GIF (never re-encoded): a comment, an application block that is not the repeat count, XMP, bytes after the
    // end, and a file cut short. The repeat count alone is allowed.
    $body = substr($gif, 0, -1);
    expect($verdict($body."!\xFE\x0CHIDDEN-OWNER\0;", 'image/gif')['metadata'])->toBeTrue()
        ->and($verdict($body."!\xFF\x0BXMP DataXMP\x03abc\0;", 'image/gif')['metadata'])->toBeTrue()
        ->and($verdict($body."!\xFF\x0BPRIVATEAPP1\x03abc\0;", 'image/gif')['metadata'])->toBeTrue()
        ->and($verdict($gif.'HIDDEN-AFTER-THE-END', 'image/gif')['metadata'])->toBeTrue()
        ->and($verdict($body, 'image/gif')['metadata'])->toBeTrue()
        ->and($verdict($body."!\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0;", 'image/gif')['metadata'])->toBeFalse();
})->skip(! function_exists('imagewebp') || ! function_exists('imagegif'), 'GD with WebP and GIF needed');

it('VERIFY-3 R3-03 refuses a chat GIF that carries a comment, and one over the size limit', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'pic').'.gif';
    imagegif(imagecreatetruecolor(40, 30), $path);
    $gif = (string) file_get_contents($path);

    PictureCleaner::clean($path, 'image/gif');

    file_put_contents($path, substr($gif, 0, -1)."!\xFE\x0CHIDDEN-OWNER\0;");
    expect(fn () => PictureCleaner::clean($path, 'image/gif'))->toThrow(PictureRefused::class);

    file_put_contents($path, $gif);
    config(['operations.images.refuse_pixels' => 1000]);
    expect(fn () => PictureCleaner::clean($path, 'image/gif'))->toThrow(PictureRefused::class);
})->skip(! function_exists('imagegif'), 'GD with GIF needed');

it('VERIFY-3 R3-03 makes the web sizes of a stored picture with no EXIF, XMP, IPTC or comment in any of them', function (): void {
    cleaningDisk();
    config(['media-library.queue_conversions_by_default' => false]);
    $type = AccommodationType::factory()->create();

    $media = $type->addMedia(jpegCarrying([
        [0xE1, "Exif\0\0".gpsExifBlock().'GPS-SECRET-LOCATION'],
        [0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>XMP-SECRET-OWNER</x:xmpmeta>"],
        [0xED, "Photoshop 3.0\0".'IPTC-SECRET-CAPTION'],
        [0xFE, 'COMMENT-SECRET-NOTE'],
    ]))->toMediaCollection('gallery');

    $files = collect(Storage::disk('public')->allFiles());

    expect($media->getGeneratedConversions()->filter()->isNotEmpty())->toBeTrue()
        ->and($files->count())->toBeGreaterThan(1);

    // Every stored file, the original and each generated size, is read with the structural check and searched.
    foreach ($files as $file) {
        $local = tempnam(sys_get_temp_dir(), 'stored');
        file_put_contents($local, Storage::disk('public')->get($file));
        $mime = (string) mime_content_type($local);

        expect(PictureInspector::inspect($local, $mime))->toBe(['metadata' => false, 'animated' => false], $file)
            ->and((string) file_get_contents($local))->not->toContain('SECRET', $file);
    }
})->skip(! function_exists('imagecreatetruecolor'), 'GD not available');

/**
 * A one-line description of a picture file's parts (never its contents), for a failure message.
 */
function pictureStructure(string $path, string $mime): string
{
    clearstatcache(true, $path);
    $bytes = (string) file_get_contents($path);
    $size = @getimagesize($path);
    $parts = [];

    if ($mime === 'image/png') {
        for ($at = 8; $at + 8 <= strlen($bytes);) {
            $length = unpack('N', substr($bytes, $at, 4))[1];
            $parts[] = preg_replace('/[^A-Za-z]/', '?', substr($bytes, $at + 4, 4)).':'.$length;
            $at += 12 + $length;
        }
    } elseif ($mime === 'image/webp') {
        $parts[] = 'riff:'.unpack('V', substr($bytes, 4, 4))[1];
        for ($at = 12; $at + 8 <= strlen($bytes);) {
            $length = unpack('V', substr($bytes, $at + 4, 4))[1];
            $parts[] = '['.preg_replace('/[^A-Za-z0-9 ]/', '?', substr($bytes, $at, 4)).']:'.$length;
            $at += 8 + $length + ($length % 2);
        }
    } else {
        for ($at = 2; $at + 4 <= strlen($bytes) && ord($bytes[$at]) === 0xFF;) {
            $marker = ord($bytes[$at + 1]);
            $length = unpack('n', substr($bytes, $at + 2, 2))[1];
            $parts[] = sprintf('%02X:%d:%s', $marker, $length, preg_replace('/[^A-Za-z0-9 :_-]/', '.', substr($bytes, $at + 4, 12)));

            if ($marker === 0xDA) {
                break;
            }

            $at += 2 + $length;
        }

        $parts[] = 'ends:'.bin2hex(substr($bytes, -2));
    }

    return sprintf(
        '%d bytes, %s, checked as %s, parts %s',
        strlen($bytes),
        is_array($size) ? $size[0].'x'.$size[1].' '.$size['mime'] : 'not readable as a picture',
        json_encode(PictureInspector::inspect($path, $mime)),
        implode(' ', $parts),
    );
}
