<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * Gives code that needs a real file on disk (virus scanning) a local copy of a stored file, wherever it is
 * stored. On the local disk that is the file itself; on cloud storage (Laravel Cloud buckets) it is downloaded
 * to a temporary file. The copy is for reading only: nothing is written back to storage.
 */
final class MediaFile
{
    /**
     * @template T
     *
     * @param  callable(string): T  $callback  receives the local path
     * @return T
     */
    public static function withLocalCopy(Media $media, callable $callback): mixed
    {
        if (config("filesystems.disks.{$media->disk}.driver") === 'local') {
            return $callback($media->getPath());
        }

        $key = $media->getPathRelativeToRoot();
        $local = (string) tempnam(sys_get_temp_dir(), 'media_');

        try {
            // OPS-MEM: copied as a stream, so the file is never held whole in memory.
            $from = Storage::disk($media->disk)->readStream($key);
            $to = fopen($local, 'wb');

            if (! is_resource($from) || ! is_resource($to)) {
                throw new RuntimeException("Could not copy the stored file {$key} for processing.");
            }

            try {
                $copied = stream_copy_to_stream($from, $to);
            } finally {
                fclose($from);
                fclose($to);
            }

            if ($copied === false) {
                throw new RuntimeException("Could not copy the stored file {$key} for processing.");
            }

            return $callback($local);
        } finally {
            @unlink($local);
        }
    }
}
