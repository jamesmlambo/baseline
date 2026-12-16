<?php

declare(strict_types=1);

use App\Listeners\PictureRefused;
use App\Models\AccommodationType;
use App\Models\MailAttachment;
use App\Models\MailConversation;
use App\Models\MailMessage;
use App\Models\Setting;
use App\Services\SmartTv\TvSettings;
use App\Support\PictureCleaner;
use App\Support\PictureInspector;
use App\Support\StoredPicture;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/*
 * N-1 (fourth verification): on a server with ImageMagick, the live code re-encoded an uploaded photo with a tool
 * that keeps camera and location data. These tests run with whatever picture software the machine has; on GitHub's
 * Linux runner that includes ImageMagick, which is where the fault showed.
 */

/** A JPEG segment: marker byte, two-byte length, payload. */
function hotfixSegment(int $marker, string $payload): string
{
    return "\xFF".chr($marker).pack('n', strlen($payload) + 2).$payload;
}

/**
 * A small JPEG carrying real-shaped camera data: an EXIF block with a GPS directory, an XMP packet, an IPTC
 * (Photoshop) block and a comment. Each holds its own marker text so a survivor can be named.
 */
function hotfixJpegWithCameraData(int $width = 40, int $height = 30): string
{
    $path = tempnam(sys_get_temp_dir(), 'hotfix').'.jpg';
    imagejpeg(imagecreatetruecolor($width, $height), $path);
    $jpeg = (string) file_get_contents($path);

    // TIFF header, one IFD0 entry pointing at a GPS directory (tag 0x8825), then one GPS entry and its text.
    $tiff = 'II'.pack('v', 42).pack('V', 8)
        .pack('v', 1).pack('vvVV', 0x8825, 4, 1, 26).pack('V', 0)
        .pack('v', 1).pack('vvVV', 0x0001, 2, 2, 0x0053).pack('V', 0)
        .'HOTFIX-GPS-LOCATION';

    $carried = hotfixSegment(0xE1, "Exif\0\0".$tiff)
        .hotfixSegment(0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>HOTFIX-XMP-OWNER</x:xmpmeta>")
        .hotfixSegment(0xED, "Photoshop 3.0\0008BIM\x04\x04\0\0\0\0\0\x12HOTFIX-IPTC-BYLINE")
        .hotfixSegment(0xFE, 'HOTFIX-COMMENT-TEXT');

    file_put_contents($path, substr($jpeg, 0, 2).$carried.substr($jpeg, 2));

    return $path;
}

function hotfixPngWithText(): string
{
    $path = tempnam(sys_get_temp_dir(), 'hotfix').'.png';
    imagepng(imagecreatetruecolor(40, 30), $path);
    $png = (string) file_get_contents($path);
    $body = "Comment\0HOTFIX-PNG-TEXT";
    $chunk = pack('N', strlen($body)).'tEXt'.$body.pack('N', crc32('tEXt'.$body));
    // Straight after the header block (8-byte signature + 25-byte IHDR).
    file_put_contents($path, substr($png, 0, 33).$chunk.substr($png, 33));

    return $path;
}

function hotfixUseCloudStyleDisk(string $name): void
{
    config(["filesystems.disks.{$name}" => ['driver' => 's3', 'key' => 'x', 'secret' => 'x', 'region' => 'auto', 'bucket' => $name]]);
    Storage::fake($name);
}

const HOTFIX_MARKERS = ['HOTFIX-GPS-LOCATION', 'HOTFIX-XMP-OWNER', 'HOTFIX-IPTC-BYLINE', 'HOTFIX-COMMENT-TEXT', 'HOTFIX-PNG-TEXT', 'Exif', 'xmpmeta', '8BIM'];

function expectNoCameraData(string $bytes): void
{
    foreach (HOTFIX_MARKERS as $marker) {
        expect(str_contains($bytes, $marker))->toBeFalse("the stored file still holds {$marker}");
    }
}

it('N-1 removes GPS, XMP, IPTC and comment data from a photo and from every size made from it', function (string $disk): void {
    $disk === 'cloud' ? hotfixUseCloudStyleDisk('public') : Storage::fake('public');
    $path = hotfixJpegWithCameraData();

    expect((string) file_get_contents($path))->toContain('HOTFIX-GPS-LOCATION')->toContain('HOTFIX-XMP-OWNER')->toContain('HOTFIX-IPTC-BYLINE');

    $media = AccommodationType::factory()->create()->addMedia($path)->toMediaCollection('gallery');
    $stored = (string) Storage::disk('public')->get($media->getPathRelativeToRoot());

    expectNoCameraData($stored);

    $check = tempnam(sys_get_temp_dir(), 'check');
    file_put_contents($check, $stored);

    expect(PictureInspector::inspect($check, 'image/jpeg'))->toBe(['metadata' => false, 'animated' => false])
        ->and($media->fresh()->size)->toBe(strlen($stored));

    // Every file kept for this photo: the original and each web size.
    $files = Storage::disk('public')->allFiles((string) $media->id);

    expect(count($files))->toBeGreaterThan(1);

    foreach ($files as $file) {
        expectNoCameraData((string) Storage::disk('public')->get($file));
    }
})->with(['a disk on the server' => ['local'], 'a cloud bucket' => ['cloud']]);

it('N-1 removes text carried in a PNG', function (): void {
    Storage::fake('public');

    $media = AccommodationType::factory()->create()->addMedia(hotfixPngWithText())->toMediaCollection('gallery');

    expectNoCameraData((string) Storage::disk('public')->get($media->getPathRelativeToRoot()));
});

it('N-1 refuses a photo that cannot be cleaned and leaves nothing of it in storage', function (): void {
    Storage::fake('public');
    $type = AccommodationType::factory()->create();

    // A file named and typed as a JPEG whose picture data is cut short: it cannot be re-encoded.
    $path = hotfixJpegWithCameraData();
    file_put_contents($path, substr((string) file_get_contents($path), 0, 420));

    expect(fn () => $type->addMedia($path)->toMediaCollection('gallery'))->toThrow(PictureRefused::class);

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
});

it('N-1 refuses a photo over the outright limit without opening it, and tells the person its size', function (): void {
    Storage::fake('public');
    config(['operations.images.refuse_pixels' => 1000]);
    $type = AccommodationType::factory()->create();

    expect(fn () => $type->addMedia(hotfixJpegWithCameraData())->toMediaCollection('gallery'))->toThrow(PictureRefused::class, 'too large');

    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('N-1 without ImageMagick refuses a photo over the pixel budget; with it, saves the photo smaller and clean', function (): void {
    Storage::fake('public');
    config(['operations.images.max_pixels' => 1000]);
    $type = AccommodationType::factory()->create();
    $path = hotfixJpegWithCameraData();

    if (! extension_loaded('imagick')) {
        expect(fn () => $type->addMedia($path)->toMediaCollection('gallery'))->toThrow(PictureRefused::class);
        expect(Storage::disk('public')->allFiles())->toBe([]);

        return;
    }

    $media = $type->addMedia($path)->toMediaCollection('gallery');
    $stored = (string) Storage::disk('public')->get($media->getPathRelativeToRoot());
    $size = getimagesizefromstring($stored);

    expectNoCameraData($stored);
    expect($size[0] * $size[1])->toBeGreaterThan(0)->toBeLessThanOrEqual(1000);
});

it('N-1 keeps a picture attached to an email that arrived, even when it cannot be cleaned', function (): void {
    Storage::fake(config('filesystems.default'));
    $conversation = MailConversation::factory()->create();
    $attachment = MailAttachment::query()->create([
        'mail_message_id' => MailMessage::factory()->create(['mail_conversation_id' => $conversation->id])->id, 'part_index' => 1, 'filename' => 'photo.jpg',
        'mime_type' => 'image/jpeg', 'size' => 420, 'is_inline' => false,
    ]);
    $path = hotfixJpegWithCameraData();
    file_put_contents($path, substr((string) file_get_contents($path), 0, 420));

    $media = $attachment->addMedia($path)->toMediaCollection('file');

    expect(Storage::disk($media->disk)->exists($media->getPathRelativeToRoot()))->toBeTrue();
});

it('N-1 cleans a photo for the TV home screen where it is stored, and removes one that cannot be cleaned', function (): void {
    Storage::fake('public');
    Storage::disk('public')->put('tv/backgrounds/good.jpg', (string) file_get_contents(hotfixJpegWithCameraData()));
    Storage::disk('public')->put('tv/backgrounds/broken.jpg', substr((string) file_get_contents(hotfixJpegWithCameraData()), 0, 420));

    StoredPicture::clean('public', 'tv/backgrounds/good.jpg');

    expectNoCameraData((string) Storage::disk('public')->get('tv/backgrounds/good.jpg'));

    expect(fn () => StoredPicture::clean('public', 'tv/backgrounds/broken.jpg'))->toThrow(PictureRefused::class)
        ->and(Storage::disk('public')->exists('tv/backgrounds/broken.jpg'))->toBeFalse()
        ->and(fn () => StoredPicture::clean('public', 'tv/backgrounds/missing.jpg'))->toThrow(PictureRefused::class);
});

it('N-1 cleans only the TV photos added in this save, so photos already there are not re-encoded again', function (): void {
    Storage::fake('public');
    $settings = app(TvSettings::class);
    Storage::disk('public')->put('tv/backgrounds/old.jpg', $old = (string) file_get_contents(hotfixJpegWithCameraData()));
    Storage::disk('public')->put('tv/backgrounds/new.jpg', (string) file_get_contents(hotfixJpegWithCameraData()));
    Setting::query()->updateOrCreate(['key' => TvSettings::BACKGROUND_PHOTOS], ['group' => 'tv', 'label' => 'TV background photos', 'value' => ['tv/backgrounds/old.jpg'], 'type' => 'list']);

    $added = array_diff(['tv/backgrounds/old.jpg', 'tv/backgrounds/new.jpg'], $settings->backgroundPhotos());

    expect(array_values($added))->toBe(['tv/backgrounds/new.jpg']);

    foreach ($added as $path) {
        StoredPicture::clean('public', $path);
    }

    expectNoCameraData((string) Storage::disk('public')->get('tv/backgrounds/new.jpg'));
    expect(Storage::disk('public')->get('tv/backgrounds/old.jpg'))->toBe($old);
});

it('N-1 always writes with the tool that keeps only the pixels, whatever picture software is installed', function (): void {
    $path = hotfixJpegWithCameraData();

    PictureCleaner::clean($path, 'image/jpeg');

    expectNoCameraData((string) file_get_contents($path));
    expect(PictureInspector::inspect($path, 'image/jpeg'))->toBe(['metadata' => false, 'animated' => false]);
});

/**
 * Verify-5 N5-02: a cloud-style disk whose write over an existing file (the cleaned copy going back) fails in the
 * given way. The first write of the upload is left alone. With $keepFiles, deleting does nothing.
 */
function hotfixDiskThatFailsWriteBack(string $name, string $failure, bool $keepFiles = false): void
{
    hotfixUseCloudStyleDisk($name);
    $fake = Storage::disk($name);

    $broken = new class($fake->getDriver(), $fake->getAdapter(), $fake->getConfig()) extends FilesystemAdapter
    {
        public string $failure = '';

        public bool $keepFiles = false;

        public function writeStream($path, $resource, array $options = [])
        {
            if (! $this->exists($path)) {
                return parent::writeStream($path, $resource, $options);
            }

            return match ($this->failure) {
                'returns false' => false,
                'throws' => throw new RuntimeException('storage refused the write'),
                // Reports success but stores only part of the cleaned picture.
                default => parent::put($path, substr((string) stream_get_contents($resource), 0, 10)),
            };
        }

        public function delete($paths)
        {
            return $this->keepFiles ? false : parent::delete($paths);
        }

        public function deleteDirectory($directory)
        {
            return $this->keepFiles ? false : parent::deleteDirectory($directory);
        }
    };

    $broken->failure = $failure;
    $broken->keepFiles = $keepFiles;
    Storage::set($name, $broken);
}

it('N5-02 refuses the photo and leaves nothing of it stored when the cleaned copy cannot be saved back', function (string $failure): void {
    hotfixDiskThatFailsWriteBack('public', $failure);
    $type = AccommodationType::factory()->create();

    expect(fn () => $type->addMedia(hotfixJpegWithCameraData())->toMediaCollection('gallery'))->toThrow(PictureRefused::class);

    expect(Media::query()->count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([]);
})->with(['the write returns false' => ['returns false'], 'the write throws' => ['throws'], 'only part is written' => ['partial']]);

it('N5-03 logs, without the file name, a refused photo whose original cannot be removed', function (): void {
    Log::spy();
    hotfixDiskThatFailsWriteBack('public', 'returns false', keepFiles: true);
    $type = AccommodationType::factory()->create();

    expect(fn () => $type->addMedia(hotfixJpegWithCameraData())->toMediaCollection('gallery'))->toThrow(PictureRefused::class);

    Log::shouldHaveReceived('error')->withArgs(fn (string $message, array $context = []): bool => str_contains($message, 'removing by hand') && ! str_contains(json_encode($context), '.jpg'));
});
