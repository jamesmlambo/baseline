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
 * size and saved smaller.
 *
 * A picture that cannot be cleaned safely is never kept: it is removed and the upload fails with a plain
 * reason, so nothing reaches the public website with its location data still inside. This runs before the
 * website sizes are made, so those are always made from the cleaned picture.
 */
class StripImageMetadata
{
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    /** Longest side of a picture that had to be shrunk to stay inside the budget. */
    private const SHRUNK_SIDE = 2560;

    public function handle(MediaHasBeenAddedEvent $event): void
    {
        $media = $event->media;

        // Already removed by an earlier check (an infected file): nothing is left to clean.
        if (! in_array($media->mime_type, self::IMAGE_TYPES, true) || ! $media->exists) {
            return;
        }

        try {
            // Named by what the file is, not by its name: a photo sent from the app can arrive without an extension.
            $format = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$media->mime_type];

            $size = MediaFile::withLocalCopy($media, function (string $path) use ($format): int {
                $pixels = self::pixels($path);
                $refusal = self::refusal($pixels);

                if ($refusal !== null) {
                    throw new PictureRefused($refusal);
                }

                if (! self::overBudget($pixels)) {
                    Image::load($path)->orientation()->format($format)->save($path);
                } elseif (! $this->shrinkWithoutOpeningInFull($path)) {
                    throw new PictureRefused('This picture could not be made smaller safely. Please resize it and upload it again.');
                }

                clearstatcache(true, $path);

                return (int) filesize($path);
            }, writeBack: true);
        } catch (Throwable $exception) {
            // Never keep a picture that was not cleaned.
            Log::warning('Picture removed: it could not be cleaned safely', ['media_id' => $media->id, 'reason' => $exception->getMessage()]);
            $media->delete();

            throw $exception instanceof PictureRefused
                ? $exception
                : new PictureRefused('This picture could not be processed. Please try again or use another picture.', previous: $exception);
        }

        $media->forceFill(['size' => $size])->saveQuietly();
    }

    /**
     * Why a picture of this many pixels cannot be accepted, or null when it can. Used where a picture is
     * chosen (so the person is told at once) and again here, for every other way a picture can arrive.
     */
    public static function refusal(int $pixels): ?string
    {
        if ($pixels <= 0) {
            return 'This file could not be read as a picture.';
        }

        $megapixels = number_format($pixels / 1_000_000, 0);
        $ceiling = (int) config('operations.images.refuse_pixels');

        if ($ceiling > 0 && $pixels > $ceiling) {
            return "This picture is too large ({$megapixels} megapixels). Please resize it to under ".number_format($ceiling / 1_000_000, 0).' megapixels.';
        }

        if (self::overBudget($pixels) && ! extension_loaded('imagick')) {
            return "This picture is too large ({$megapixels} megapixels). Please resize it to under ".number_format((int) config('operations.images.max_pixels') / 1_000_000, 0).' megapixels.';
        }

        return null;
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

        $megabyte = 1024 * 1024;
        $limits = [
            Imagick::RESOURCETYPE_MEMORY => 48 * $megabyte,
            Imagick::RESOURCETYPE_MAP => 96 * $megabyte,
            Imagick::RESOURCETYPE_DISK => 1024 * $megabyte,
        ];
        $before = [];

        foreach ($limits as $type => $limit) {
            $before[$type] = Imagick::getResourceLimit($type);
            Imagick::setResourceLimit($type, $limit);
        }

        try {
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
        } finally {
            // The limits are for this one picture only; other picture work in the same process keeps its own.
            foreach ($before as $type => $limit) {
                Imagick::setResourceLimit($type, (int) $limit);
            }
        }
    }
}
