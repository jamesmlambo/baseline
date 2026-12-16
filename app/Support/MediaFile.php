<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Gives code that needs a real file on disk (image cleaning, virus scanning) a local copy of an
 * uploaded file, wherever it is stored. On the local disk that is the file itself; on cloud
 * storage (Laravel Cloud buckets) it is downloaded to a temporary file and, if changed, uploaded back.
 */
final class MediaFile
{
    /**
     * @template T
     *
     * @param  callable(string): T  $callback  receives the local path
     * @param  bool  $writeBack  upload the local copy again afterwards (it was changed)
     * @return T
     */
    public static function withLocalCopy(Media $media, callable $callback, bool $writeBack = false): mixed
    {
        if (config("filesystems.disks.{$media->disk}.driver") === 'local') {
            return $callback($media->getPath());
        }

        $disk = Storage::disk($media->disk);
        $key = $media->getPathRelativeToRoot();
        // Keep the extension: image tools pick the format from it.
        $placeholder = (string) tempnam(sys_get_temp_dir(), 'media_');
        $extension = pathinfo($media->file_name, PATHINFO_EXTENSION);
        $local = $extension !== '' ? $placeholder.'.'.$extension : $placeholder;

        try {
            // Verify-5 N5-02: copied as a bounded stream; a copy that failed or was cut short stops here.
            if ($placeholder === '' || ! PictureCleaner::copyWithLimit($disk->readStream($key), $local)) {
                throw new RuntimeException('The stored file could not be read for processing.');
            }

            $result = $callback($local);

            if ($writeBack) {
                self::writeBack($media->disk, $key, $local);
            }

            return $result;
        } finally {
            @unlink($local);
            @unlink($placeholder);
        }
    }

    /**
     * Verify-5 N5-02: the changed copy replaces the stored file only if the storage says it was written and the
     * stored bytes are then exactly the local file. Otherwise this throws, so the caller removes the upload instead
     * of leaving the file as it arrived and reporting success. Cloud disks are set not to throw: a failed write
     * there only returns false.
     */
    private static function writeBack(string $disk, string $key, string $local): void
    {
        $stream = @fopen($local, 'rb');

        if (! is_resource($stream)) {
            throw new RuntimeException('The processed file could not be opened to be saved.');
        }

        try {
            $written = Storage::disk($disk)->writeStream($key, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if ($written === false || ! PictureCleaner::storedMatches($disk, $key, $local)) {
            throw new RuntimeException('The processed file could not be saved back to storage.');
        }
    }
}
