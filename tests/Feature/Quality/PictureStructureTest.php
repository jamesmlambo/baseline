<?php

declare(strict_types=1);

use App\Listeners\PictureRefused;
use App\Support\PictureCleaner;
use App\Support\PictureInspector;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * VERIFY-4 R4-03 and R4-02. Every picture here is drawn by the test itself; none is a real photograph.
 */
function structurePicture(string $kind, int $width = 40, int $height = 30): string
{
    $image = imagecreatetruecolor($width, $height);
    imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 40, 120, 200));

    ob_start();
    match ($kind) {
        'jpeg' => imagejpeg($image, null, 90),
        'png' => imagepng($image),
        'webp' => imagewebp($image, null, 80),
        'gif' => imagegif($image),
    };

    return (string) ob_get_clean();
}

function structureCarriesData(string $bytes, string $mime): bool
{
    $path = (string) tempnam(sys_get_temp_dir(), 'structure_');
    file_put_contents($path, $bytes);

    try {
        return PictureInspector::inspect($path, $mime)['metadata'];
    } finally {
        @unlink($path);
    }
}

function jpegBlock(int $marker, string $payload): string
{
    return "\xFF".chr($marker).pack('n', strlen($payload) + 2).$payload;
}

function jpegWith(string $block): string
{
    $jpeg = structurePicture('jpeg');

    return substr($jpeg, 0, 2).$block.substr($jpeg, 2);
}

function pngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
}

function webpWith(string $chunk): string
{
    $webp = structurePicture('webp').$chunk;

    return substr($webp, 0, 4).pack('V', strlen($webp) - 8).substr($webp, 8);
}

/** The place in a GIF straight after its header and its colour table, where extension blocks go. */
function gifWith(string $block): string
{
    $gif = structurePicture('gif');
    $flags = ord($gif[10]);
    $start = 13 + (($flags & 0x80) !== 0 ? 3 * (2 ** (($flags & 0x07) + 1)) : 0);

    return substr($gif, 0, $start).$block.substr($gif, $start);
}

it('VERIFY-4 R4-03 passes the plain pictures the site itself writes', function (string $kind, string $mime): void {
    expect(structureCarriesData(structurePicture($kind), $mime))->toBeFalse();
})->with([
    'JPEG' => ['jpeg', 'image/jpeg'],
    'PNG' => ['png', 'image/png'],
    'WebP' => ['webp', 'image/webp'],
    'GIF' => ['gif', 'image/gif'],
]);

it('VERIFY-4 R4-03 refuses a JPEG block that only looks like an allowed one, or has room for more than it should hold', function (string $block): void {
    expect(structureCarriesData(jpegWith($block), 'image/jpeg'))->toBeTrue();
})->with([
    'a colour profile, which can hold a description' => [jpegBlock(0xE2, "ICC_PROFILE\0\x01\x01".str_repeat('d', 200))],
    'a JFIF header with a thumbnail inside it' => [jpegBlock(0xE0, "JFIF\0\x01\x01\0\0\x01\0\x01\x02\x02".str_repeat("\x10", 12))],
    'a JFIF header with spare room after it' => [jpegBlock(0xE0, "JFIF\0\x01\x01\0\0\x01\0\x01\0\0".'taken at 25.7S 28.2E')],
    'a JFIF extension block' => [jpegBlock(0xE0, "JFXX\0\x10".str_repeat('t', 40))],
    'an Adobe note with something after it' => [jpegBlock(0xEE, "Adobe\0\x64\0\0\0\0\0".'owner: someone')],
    'a comment that starts like the picture library\'s own line' => [jpegBlock(0xFE, "CREATOR: gd-jpeg v1.0 (using IJG JPEG v80), quality = 90\nGPS 25.7S 28.2E")],
    'a comment of any other kind' => [jpegBlock(0xFE, 'Taken at home')],
    'a block of a kind that is not part of a picture' => [jpegBlock(0xC8, 'reserved')],
]);

it('VERIFY-4 R4-03 refuses a PNG with a colour profile, a wrong check value or blocks out of order', function (Closure $change): void {
    expect(structureCarriesData($change(structurePicture('png')), 'image/png'))->toBeTrue();
})->with([
    'a colour profile' => [fn (string $png): string => substr($png, 0, 33).pngChunk('iCCP', "name\0\0".gzcompress('profile')).substr($png, 33)],
    'a text block' => [fn (string $png): string => substr($png, 0, 33).pngChunk('tEXt', "Comment\0taken at home").substr($png, 33)],
    'a picture block whose check value is wrong' => [fn (string $png): string => substr($png, 0, 29).strrev(substr($png, 29, 4)).substr($png, 33)],
    'a block before the header' => [fn (string $png): string => substr($png, 0, 8).pngChunk('gAMA', pack('N', 45455)).substr($png, 8)],
    'a second header' => [fn (string $png): string => substr($png, 0, 33).substr($png, 8, 25).substr($png, 33)],
    'something after the end' => [fn (string $png): string => $png.'hidden'],
]);

it('VERIFY-4 R4-03 refuses a WebP whose size, padding or blocks are not exactly right', function (Closure $build): void {
    expect(structureCarriesData($build(), 'image/webp'))->toBeTrue();
})->with([
    'one byte more than it says' => [fn (): string => structurePicture('webp')."\0"],
    'a colour profile' => [fn (): string => webpWith('ICCP'.pack('V', 8).'profile!')],
    'a block padded with something other than nothing' => [fn (): string => webpWith('ALPH'.pack('V', 3).'abc'.'X')],
    'an EXIF block' => [fn (): string => webpWith('EXIF'.pack('V', 4).'gps!')],
]);

it('VERIFY-4 R4-03 passes a WebP block padded the proper way', function (): void {
    expect(structureCarriesData(webpWith('ALPH'.pack('V', 3).'abc'."\0"), 'image/webp'))->toBeFalse();
});

it('VERIFY-4 R4-03 passes a GIF repeat count only in its exact shape', function (string $block, bool $carries): void {
    expect(structureCarriesData(gifWith($block), 'image/gif'))->toBe($carries);
})->with([
    'the plain repeat count' => ["!\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0", false],
    'a repeat count with a second block of data after it' => ["!\xFF\x0BNETSCAPE2.0\x03\x01\0\0\x14taken at 25.7S 28.2E\0", true],
    'a repeat block that is longer than a count' => ["!\xFF\x0BNETSCAPE2.0\x10\x01\0\0owner someone\0", true],
    'another program\'s block' => ["!\xFF\x0BXMP DataXMP\x03abc\0", true],
    'a comment' => ["!\xFE\x0Ctaken at home\0", true],
]);

it('VERIFY-4 R4-03 refuses a GIF larger than other pictures are brought down to, or too long in all', function (array $limits, string $message): void {
    config(['operations.images' => $limits]);
    $path = (string) tempnam(sys_get_temp_dir(), 'structure_');
    // Two frames of 40 by 30: the picture's own frame, once more.
    $gif = structurePicture('gif');
    $flags = ord($gif[10]);
    $start = 13 + (($flags & 0x80) !== 0 ? 3 * (2 ** (($flags & 0x07) + 1)) : 0);
    $frame = substr($gif, $start, -1);
    file_put_contents($path, substr($gif, 0, $start).$frame.$frame.';');

    try {
        expect(fn () => PictureCleaner::clean($path, 'image/gif'))->toThrow(PictureRefused::class, $message);
    } finally {
        @unlink($path);
    }
})->with([
    'over the size budget' => [['max_pixels' => 1_000, 'refuse_pixels' => 80_000_000], 'too large'],
    'all frames together over the ceiling' => [['max_pixels' => 1_500, 'refuse_pixels' => 2_000], 'too long or too large'],
]);

it('VERIFY-4 R4-03 still accepts a small moving GIF', function (): void {
    $path = (string) tempnam(sys_get_temp_dir(), 'structure_');
    file_put_contents($path, gifWith("!\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0"));

    try {
        PictureCleaner::clean($path, 'image/gif');
        expect(PictureInspector::inspect($path, 'image/gif')['metadata'])->toBeFalse();
    } finally {
        @unlink($path);
    }
});

it('VERIFY-4 R4-02 copies an upload only up to the limit, from a file or an open stream', function (int $bytes, bool $copied): void {
    $target = (string) tempnam(sys_get_temp_dir(), 'structure_');
    $stream = fopen('php://temp', 'w+b');
    fwrite($stream, str_repeat('x', $bytes));
    rewind($stream);

    try {
        expect(PictureCleaner::copyWithLimit($stream, $target, 1_000))->toBe($copied)
            // Closed here, whatever the answer.
            ->and(is_resource($stream))->toBeFalse()
            // Never more than one byte past the limit is written, however long the stream is.
            ->and(filesize($target))->toBeLessThanOrEqual(1_001);
    } finally {
        @unlink($target);
    }
})->with([
    'exactly the limit' => [1_000, true],
    'one byte over' => [1_001, false],
    'far over' => [50_000, false],
    'nothing at all' => [0, false],
]);

it('VERIFY-4 R4-02 refuses when the upload or the working file cannot be opened', function (): void {
    expect(PictureCleaner::copyWithLimit(sys_get_temp_dir().'/no-such-upload-'.uniqid(), (string) tempnam(sys_get_temp_dir(), 'structure_')))->toBeFalse()
        ->and(PictureCleaner::copyWithLimit(__FILE__, ''))->toBeFalse();
});

it('VERIFY-4 R4-02 removes what a failed write left behind, and refuses the picture', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFileAs')->once()->andReturn(false);
    $disk->shouldReceive('delete')->once()->andReturn(true);
    $disk->shouldReceive('exists')->once()->andReturn(false);
    Storage::set('failing', $disk);
    $upload = UploadedFile::fake()->createWithContent('photo.jpg', structurePicture('jpeg'));

    expect(fn () => PictureCleaner::storeCleaned($upload, 'failing', 'tv'))->toThrow(PictureRefused::class, 'could not be saved');
});

it('VERIFY-4 R4-02 removes a stored copy that differs from the cleaned picture', function (): void {
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('putFileAs')->once()->andReturn('tv/stored.jpg');
    // Storage hands back something other than what was written: a part-written file.
    $disk->shouldReceive('readStream')->andReturnUsing(function () {
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, 'half a picture');
        rewind($stream);

        return $stream;
    });
    $disk->shouldReceive('exists')->andReturn(true, false);
    $disk->shouldReceive('size')->andReturn(14);
    $disk->shouldReceive('delete')->once()->with('tv/stored.jpg')->andReturn(true);
    Storage::set('partial', $disk);
    $upload = UploadedFile::fake()->createWithContent('photo.jpg', structurePicture('jpeg'));

    expect(fn () => PictureCleaner::storeCleaned($upload, 'partial', 'tv'))->toThrow(PictureRefused::class, 'could not be saved');
});

it('VERIFY-4 R4-02 says in the log, without the file\'s name, when a refused picture cannot be removed', function (): void {
    Log::spy();
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('delete')->twice()->andReturn(false);
    $disk->shouldReceive('exists')->twice()->andReturn(true);
    Storage::set('stubborn', $disk);

    expect(PictureCleaner::removeStored('stubborn', 'guests/thandi-passport.jpg'))->toBeFalse();
    Log::shouldHaveReceived('error')->once()->withArgs(
        fn (string $message, array $context): bool => str_contains($message, 'could not be removed') && ! str_contains(json_encode([$message, $context]), 'thandi'),
    );
});

it('VERIFY-4 R4-02 reports a stored file as gone only once storage says so', function (): void {
    Storage::fake('kept');
    Storage::disk('kept')->put('tv/a.jpg', 'x');

    expect(PictureCleaner::removeStored('kept', 'tv/a.jpg'))->toBeTrue()
        ->and(Storage::disk('kept')->exists('tv/a.jpg'))->toBeFalse();
});
