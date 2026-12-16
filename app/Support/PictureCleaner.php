<?php

declare(strict_types=1);

namespace App\Support;

use App\Listeners\PictureRefused;
use Illuminate\Http\File;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Imagick;
use Spatie\Image\Enums\ImageDriver;
use Spatie\Image\Image;
use Throwable;

/**
 * SEC-08: re-encodes a picture so EXIF, XMP and IPTC data (GPS location, camera serials) never reaches storage.
 * It works on a local copy, and then reads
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

    /** Longest side of a picture that had to be shrunk; it is also kept inside the pixel budget. */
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
            $pixels = self::pixels($path);

            // R4-03: a GIF is never made smaller here, so it must already be inside the size other pictures are
            // brought down to.
            if ($pixels <= 0 || self::overBudget($pixels)) {
                throw new PictureRefused(self::refusal($pixels) ?? 'This picture is too large. Please send a smaller one.');
            }

            // Only accepted as a private chat attachment. It is not re-encoded, so every block in it is read and
            // one carrying anything besides the picture is refused.
            $found = PictureInspector::inspect($path, $mime);

            if ($found['metadata']) {
                throw new PictureRefused('This picture carries hidden details that cannot be removed. Please send it as a JPEG or PNG.');
            }

            // All its frames together stay under the largest picture the site will open at all.
            if ($pixels * max(1, $found['frames'] ?? 1) > self::ceiling()) {
                throw new PictureRefused('This moving picture is too long or too large. Please send a shorter or smaller one.');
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

        $saved = self::pixels($path);

        // Confirmed from the saved file itself, whichever tool wrote it: it is a picture, it is inside the pixel
        // budget, and nothing besides the picture is in it.
        if ($saved <= 0 || self::overBudget($saved) || $result['metadata'] || $result['animated']) {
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
        $target = trim($directory, '/').'/'.$file->hashName();

        try {
            // Copied as a stream with a limit, so the upload is never held in memory whole.
            if ($working === '' || ! self::copyWithLimit((string) $file->getRealPath(), $working)) {
                throw new PictureRefused('This picture could not be processed. Please try again or use another picture.');
            }

            self::clean($working, (string) $file->getMimeType());

            $stored = Storage::disk($disk)->putFileAs($directory, new File($working), basename($target));

            // A write that answered false may still have left part of the file where it was going.
            if (! is_string($stored)) {
                self::removeStored($disk, $target);

                throw new PictureRefused('This picture could not be saved. Please try again.');
            }

            // What is in storage must be the cleaned copy, byte for byte.
            if (! self::storedMatches($disk, $stored, $working)) {
                self::removeStored($disk, $stored);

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

    /**
     * The size a picture over the budget is saved at: the same shape, no side longer than the longest allowed, no
     * more pixels than the budget, and never larger than it already is.
     *
     * @return array{0: int, 1: int} width and height
     */
    public static function sizeWithinBudget(int $width, int $height): array
    {
        if ($width <= 0 || $height <= 0) {
            return [0, 0];
        }

        $scale = min(1.0, self::SHRUNK_SIDE / max($width, $height), sqrt(self::budget() / ($width * $height)));
        $target = [max(1, (int) floor($width * $scale)), max(1, (int) floor($height * $scale))];

        // Rounding can only make it smaller, except for a sliver one pixel wide: step down until it fits.
        while (self::budget() < $target[0] * $target[1] && max($target) > 1) {
            $target[$target[0] >= $target[1] ? 0 : 1]--;
        }

        return $target;
    }

    /**
     * Whether the file at this path on the disk is exactly the local file: same length, same contents.
     */
    public static function storedMatches(string $disk, string $storedPath, string $localPath): bool
    {
        try {
            $storage = Storage::disk($disk);
            clearstatcache(true, $localPath);

            if (! $storage->exists($storedPath) || $storage->size($storedPath) !== filesize($localPath)) {
                return false;
            }

            $stream = $storage->readStream($storedPath);

            if (! is_resource($stream)) {
                return false;
            }

            try {
                $stored = hash_init('sha256');
                hash_update_stream($stored, $stream);

                return hash_equals((string) hash_file('sha256', $localPath), hash_final($stored));
            } finally {
                fclose($stream);
            }
        } catch (Throwable $exception) {
            report($exception);

            return false;
        }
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

    /** The most bytes of an upload that are copied for cleaning; pictures are limited to less where they are chosen. */
    private const MAX_UPLOAD_BYTES = 40 * 1024 * 1024;

    /**
     * R4-02: the one way an upload is copied for cleaning, wherever it comes from: as a stream, never more than the
     * limit, and with both ends closed whatever happens. False when it could not be read, is empty or is over the limit.
     *
     * @param  string|resource  $from  a local path, or an open stream (closed here)
     */
    public static function copyWithLimit(mixed $from, string $to, ?int $limit = null): bool
    {
        $limit ??= self::MAX_UPLOAD_BYTES;
        $source = is_resource($from) ? $from : (is_string($from) && $from !== '' ? @fopen($from, 'rb') : false);
        $target = $to !== '' ? @fopen($to, 'wb') : false;

        try {
            if (! is_resource($source) || ! is_resource($target)) {
                return false;
            }

            $copied = stream_copy_to_stream($source, $target, $limit + 1);

            return $copied !== false && $copied > 0 && $copied <= $limit;
        } finally {
            is_resource($source) && fclose($source);
            is_resource($target) && fclose($target);
        }
    }

    /**
     * R4-02: removes a stored file and says whether it is really gone. A file that could not be removed is written
     * to the log (never its name or contents), so it can be found and cleared by hand.
     */
    public static function removeStored(string $disk, string $path): bool
    {
        // Verify-5 N5-03: each attempt stands on its own, so a first attempt that throws still leaves the second.
        $gone = false;

        foreach ([1, 2] as $attempt) {
            $gone = rescue(function () use ($disk, $path): bool {
                $storage = Storage::disk($disk);
                $storage->delete($path);

                return ! $storage->exists($path);
            }, false, report: false);

            if ($gone) {
                break;
            }
        }

        if (! $gone) {
            Log::error('A picture that was refused could not be removed from storage; it needs removing by hand.', ['disk' => $disk]);
        }

        return $gone;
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
            [$width, $height] = self::sizeWithinBudget($image->getImageWidth(), $image->getImageHeight());

            if ($width < 1 || $height < 1) {
                return false;
            }

            // Only ever made smaller: a picture already inside both limits keeps its size.
            if ($width < $image->getImageWidth() || $height < $image->getImageHeight()) {
                $image->thumbnailImage($width, $height, false);
            }

            $image->stripImage();
            // The picture is already turned the right way up; with no orientation left, ImageMagick adds no
            // orientation block of its own to a PNG.
            $image->setImageOrientation(Imagick::ORIENTATION_UNDEFINED);
            // A PNG is written with no date, text or other side blocks.
            $image->setOption('png:exclude-chunk', 'all');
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
