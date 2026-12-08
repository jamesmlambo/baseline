<?php

declare(strict_types=1);

namespace App\Support;

use App\Listeners\PictureRefused;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Imagick;
use Spatie\Image\Enums\ImageDriver;
use Spatie\Image\Image;
use Throwable;

/**
 * SEC-08: re-encodes a picture so EXIF, XMP and IPTC data (GPS location, camera serials) never reaches storage.
 * It works on a local copy, before the picture is stored anywhere (see {@see CleaningFilesystem}), and then reads
 * the result back to confirm nothing was left inside. A picture that cannot be cleaned and confirmed is refused.
 *
 * OPS-MEM: opening a picture costs about five bytes for every pixel, whatever the file's size. A picture over the
 * pixel budget is therefore never opened in full: where ImageMagick is installed it is read at a reduced size and
 * saved smaller; elsewhere it is refused.
 */
final class PictureCleaner
{
    /** The picture types that are re-encoded. Every other picture type is refused or checked, never trusted. */
    public const IMAGE_TYPES = ['image/jpeg', 'image/png', 'image/webp'];

    private const FORMATS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** Longest side of a picture that had to be shrunk to stay inside the budget. */
    private const SHRUNK_SIDE = 2560;

    private const DEFAULT_BUDGET = 12_000_000;

    private const DEFAULT_CEILING = 80_000_000;

    /** Whether a file of this type must pass through {@see clean()} before it is stored. */
    public static function handles(?string $mime): bool
    {
        return is_string($mime) && str_starts_with($mime, 'image/');
    }

    /**
     * Cleans the picture at this local path in place.
     *
     * @throws PictureRefused with a reason written for the person uploading
     */
    public static function clean(string $path, string $mime): void
    {
        if ($mime === 'image/gif') {
            // Only accepted as a private chat attachment. It is not re-encoded, so one carrying extra data is refused.
            if (PictureInspector::inspect($path, $mime)['metadata']) {
                throw new PictureRefused('This picture carries hidden details that cannot be removed. Please send it as a JPEG or PNG.');
            }

            return;
        }

        if (! in_array($mime, self::IMAGE_TYPES, true)) {
            throw new PictureRefused('This kind of picture is not accepted. Please use a JPEG, PNG or WebP picture.');
        }

        if (PictureInspector::inspect($path, $mime)['animated']) {
            throw new PictureRefused('Moving pictures are not accepted. Please use a still picture.');
        }

        $pixels = self::pixels($path);
        $refusal = self::refusal($pixels);

        if ($refusal !== null) {
            throw new PictureRefused($refusal);
        }

        try {
            if (! self::overBudget($pixels)) {
                // Always the GD driver: it writes only the pixels, so nothing else in the file can be carried over.
                Image::useImageDriver(ImageDriver::Gd)->loadFile($path)->orientation()->format(self::FORMATS[$mime])->save($path);
            } elseif (! self::shrinkWithoutOpeningInFull($path, self::FORMATS[$mime])) {
                throw new PictureRefused('This picture could not be made smaller safely. Please resize it and upload it again.');
            }
        } catch (PictureRefused $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            throw new PictureRefused('This picture could not be processed. Please try again or use another picture.', previous: $exception);
        }

        clearstatcache(true, $path);
        $result = PictureInspector::inspect($path, $mime);

        // Confirmed from the saved file itself, whichever tool wrote it.
        if (self::pixels($path) <= 0 || $result['metadata'] || $result['animated']) {
            throw new PictureRefused('This picture could not be cleaned safely. Please try another picture.');
        }
    }

    /**
     * For a picture that is stored straight on a disk, not through the media library: cleans it on a local
     * working copy and only then stores it. Returns the stored path.
     *
     * @throws PictureRefused
     */
    public static function storeCleaned(UploadedFile $file, string $disk, string $directory): string
    {
        $working = (string) tempnam(sys_get_temp_dir(), 'picture_');

        try {
            if (file_put_contents($working, $file->get()) === false) {
                throw new PictureRefused('This picture could not be processed. Please try again or use another picture.');
            }

            self::clean($working, (string) $file->getMimeType());

            $stored = Storage::disk($disk)->putFileAs($directory, new File($working), $file->hashName());

            if (! is_string($stored)) {
                throw new PictureRefused('This picture could not be saved. Please try again.');
            }

            return $stored;
        } finally {
            @unlink($working);
        }
    }

    /**
     * Why a picture of this many pixels cannot be accepted, or null when it can. Used where a picture is
     * chosen (so the person is told at once) and again in {@see clean()}, for every other way a picture can arrive.
     */
    public static function refusal(int $pixels): ?string
    {
        if ($pixels <= 0) {
            return 'This file could not be read as a picture.';
        }

        $megapixels = number_format($pixels / 1_000_000, 0);

        if ($pixels > self::ceiling()) {
            return "This picture is too large ({$megapixels} megapixels). Please resize it to under ".number_format(self::ceiling() / 1_000_000, 0).' megapixels.';
        }

        if (self::overBudget($pixels) && ! extension_loaded('imagick')) {
            return "This picture is too large ({$megapixels} megapixels). Please resize it to under ".number_format(self::budget() / 1_000_000, 0).' megapixels.';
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
        return $pixels > self::budget();
    }

    /** The limits cannot be switched off: a setting of zero or less falls back to the built-in value. */
    private static function budget(): int
    {
        $budget = (int) config('operations.images.max_pixels');

        return $budget > 0 ? $budget : self::DEFAULT_BUDGET;
    }

    private static function ceiling(): int
    {
        $ceiling = (int) config('operations.images.refuse_pixels');

        return $ceiling > 0 ? $ceiling : self::DEFAULT_CEILING;
    }

    /**
     * ImageMagick can read a JPEG at a fraction of its size and keeps its working memory within a set limit
     * (the rest goes to disk), so even a very large photo stays small in memory.
     */
    private static function shrinkWithoutOpeningInFull(string $path, string $format): bool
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

        try {
            foreach ($limits as $type => $limit) {
                $before[$type] = Imagick::getResourceLimit($type);

                if (Imagick::setResourceLimit($type, $limit) === false) {
                    return false;
                }
            }

            $image = new Imagick;
            $image->setOption('jpeg:size', (self::SHRUNK_SIDE * 2).'x'.(self::SHRUNK_SIDE * 2));
            $image->readImage($path);

            if ($image->getNumberImages() !== 1) {
                return false;
            }

            $image->autoOrient();
            $image->thumbnailImage(self::SHRUNK_SIDE, self::SHRUNK_SIDE, true);
            $image->stripImage();
            $written = $image->writeImage($format.':'.$path);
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
