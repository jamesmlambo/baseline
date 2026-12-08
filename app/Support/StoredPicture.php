<?php

declare(strict_types=1);

namespace App\Support;

use App\Listeners\PictureRefused;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * SEC-08: cleans a picture that a form has stored straight on a disk (not through the media library), such as the
 * photos behind the TV home screen. A picture that cannot be cleaned and confirmed is removed from the disk.
 */
final class StoredPicture
{
    /** The largest stored picture fetched for cleaning. The forms that use this accept less. */
    private const MAX_BYTES = 12 * 1024 * 1024;

    /**
     * @throws PictureRefused with a reason written for the person uploading
     */
    public static function clean(string $disk, string $path): void
    {
        $storage = Storage::disk($disk);
        $working = (string) tempnam(sys_get_temp_dir(), 'stored_picture_');

        try {
            if ($working === '' || ! $storage->exists($path) || $storage->size($path) > self::MAX_BYTES) {
                throw new PictureRefused('This picture could not be processed. Please try again or use a smaller picture.');
            }

            $from = $storage->readStream($path);
            $to = fopen($working, 'wb');

            try {
                if (! is_resource($from) || ! is_resource($to) || stream_copy_to_stream($from, $to, self::MAX_BYTES + 1) === false) {
                    throw new PictureRefused('This picture could not be processed. Please try again or use another picture.');
                }
            } finally {
                is_resource($from) && fclose($from);
                is_resource($to) && fclose($to);
            }

            // The type is read from the file itself, never taken from its name.
            PictureCleaner::clean($working, (string) mime_content_type($working));

            $cleaned = fopen($working, 'rb');

            try {
                if (! is_resource($cleaned) || $storage->put($path, $cleaned) === false || ! PictureCleaner::storedMatches($disk, $path, $working)) {
                    throw new PictureRefused('This picture could not be saved. Please try again.');
                }
            } finally {
                is_resource($cleaned) && fclose($cleaned);
            }
        } catch (Throwable $exception) {
            if (rescue(fn (): bool => $storage->delete($path) && ! $storage->exists($path), false) === false) {
                Log::error('A picture that could not be cleaned could not be removed from storage either.', ['disk' => $disk]);
            }

            if ($exception instanceof PictureRefused) {
                throw $exception;
            }

            report($exception);

            throw new PictureRefused('This picture could not be processed. Please try again or use another picture.', previous: $exception);
        } finally {
            @unlink($working);
        }
    }
}
