<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Support\MediaFile;
use Illuminate\Support\Facades\Log;
use Imagick;
use Spatie\Image\Image;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Throwable;

/**
 * Re-encodes uploaded images so EXIF data (GPS location, camera serials) never reaches the
 * public website (SEC-08). The image is turned upright first so phone photos don't end up sideways.
 *
 * OPS-MEM: opening a picture costs about five bytes for every pixel, whatever the file's size. A picture over
 * the pixel budget is therefore never opened in full: where ImageMagick is installed it is read at a reduced
 * size and saved smaller; otherwise it is left as uploaded and the fact is logged.
 */
class StripImageMetadata
{
    private const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Longest side of a picture that had to be shrunk to stay inside the budget. */
    private const SHRUNK_SIDE = 2560;

    public function handle(MediaHasBeenAddedEvent $event): void
    {
        $media = $event->media;

        if (! in_array($media->mime_type, self::IMAGE_TYPES, true)) {
            return;
        }

        try {
            $size = MediaFile::withLocalCopy($media, function (string $path) use ($media): ?int {
                $pixels = self::pixels($path);

                if (self::overBudget($pixels)) {
                    if (! $this->shrinkWithoutOpeningInFull($path)) {
                        Log::warning('Memory: picture too large to process, left as uploaded', ['media_id' => $media->id, 'megapixels' => round($pixels / 1_000_000, 1)]);

                        return null;
                    }
                } else {
                    Image::load($path)->orientation()->save($path);
                }

                clearstatcache(true, $path);

                return (int) filesize($path);
            }, writeBack: true);
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        if ($size !== null) {
            $media->forceFill(['size' => $size])->saveQuietly();
        }
    }

    /** Width times height, read from the file's header without opening the picture. */
    public static function pixels(string $path): int
    {
        $size = @getimagesize($path);

        return is_array($size) ? (int) $size[0] * (int) $size[1] : 0;
    }

    public static function overBudget(int $pixels): bool
    {
        $budget = (int) config('operations.images.max_pixels');

        return $budget > 0 && $pixels > $budget;
    }

    /**
     * ImageMagick can read a JPEG at a fraction of its size and keeps its working memory within a set limit
     * (the rest goes to disk), so even a very large photo stays small in memory.
     */
    private function shrinkWithoutOpeningInFull(string $path): bool
    {
        if (! extension_loaded('imagick')) {
            return false;
        }

        try {
            $megabyte = 1024 * 1024;
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, 48 * $megabyte);
            Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, 96 * $megabyte);

            $image = new Imagick;
            $image->setOption('jpeg:size', (self::SHRUNK_SIDE * 2).'x'.(self::SHRUNK_SIDE * 2));
            $image->readImage($path);
            $image->autoOrient();
            $image->thumbnailImage(self::SHRUNK_SIDE, self::SHRUNK_SIDE, true);
            $image->stripImage();
            $written = $image->writeImage($path);
            $image->clear();

            return $written;
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
    }
}
