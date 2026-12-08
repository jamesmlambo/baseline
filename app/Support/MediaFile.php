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
            // OPS-MEM: copied as a stream both ways, so the file is never held whole in memory.
            $from = $disk->readStream($key);
            $to = fopen($local, 'wb');

            if (! is_resource($from) || ! is_resource($to)) {
                throw new RuntimeException("Could not copy the stored file {$key} for processing.");
            }

            try {
                stream_copy_to_stream($from, $to);
            } finally {
                fclose($from);
                fclose($to);
            }

            $fingerprint = $writeBack ? hash_file('xxh128', $local) : null;
            $result = $callback($local);

            // Only sent back when the callback really changed it.
            if ($writeBack && hash_file('xxh128', $local) !== $fingerprint) {
                $back = fopen($local, 'rb');

                try {
                    $disk->writeStream($key, $back);
                } finally {
                    if (is_resource($back)) {
                        fclose($back);
                    }
                }
            }

            return $result;
        } finally {
            @unlink($local);
            @unlink($placeholder);
        }
    }
}
