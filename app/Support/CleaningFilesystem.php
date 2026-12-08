<?php

declare(strict_types=1);

namespace App\Support;

use App\Listeners\PictureRefused;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Filesystem;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Spatie\MediaLibrary\Support\RemoteFile;
use Throwable;

/**
 * SEC-08: every picture added to the media library is cleaned on a local working copy *before* it is stored, so an
 * uncleaned picture is never in a bucket, not even for a moment. Whatever is uploaded is the cleaned copy; a picture
 * that cannot be cleaned is refused and nothing of it is stored.
 */
final class CleaningFilesystem extends Filesystem
{
    public function add(string $file, Media $media, ?string $targetFileName = null): bool
    {
        if (! PictureCleaner::handles($media->mime_type)) {
            return parent::add($file, $media, $targetFileName);
        }

        return $this->addCleaned(
            fn (string $working): bool => copy($file, $working),
            $media,
            $targetFileName ?: pathinfo($file, PATHINFO_BASENAME),
        );
    }

    public function addRemote(RemoteFile $file, Media $media, ?string $targetFileName = null): bool
    {
        if (! PictureCleaner::handles($media->mime_type)) {
            return parent::addRemote($file, $media, $targetFileName);
        }

        return $this->addCleaned(function (string $working) use ($file): bool {
            $from = Storage::disk($file->getDisk())->readStream($file->getKey());
            $to = fopen($working, 'wb');

            if (! is_resource($from) || ! is_resource($to)) {
                return false;
            }

            try {
                return stream_copy_to_stream($from, $to) !== false;
            } finally {
                fclose($from);
                fclose($to);
            }
        }, $media, $targetFileName ?: $file->getFilename());
    }

    /**
     * @param  callable(string): bool  $fetch  puts the uploaded picture at the given local path
     */
    private function addCleaned(callable $fetch, Media $media, string $storedName): bool
    {
        $working = (string) tempnam(sys_get_temp_dir(), 'picture_');

        try {
            if (! $fetch($working)) {
                throw new RuntimeException('The uploaded picture could not be read for cleaning.');
            }

            PictureCleaner::clean($working, (string) $media->mime_type);

            clearstatcache(true, $working);
            $media->forceFill(['size' => (int) filesize($working)])->saveQuietly();

            return parent::add($working, $media, $storedName);
        } catch (Throwable $exception) {
            Log::warning('Picture refused: it could not be cleaned safely', ['media_id' => $media->id, 'reason' => $exception->getMessage()]);

            // Nothing was stored, or storing failed part-way: either way no record is left pointing at it.
            if ($media->exists) {
                rescue(fn () => $media->forceDelete());
            }

            throw $exception instanceof PictureRefused
                ? $exception
                : new PictureRefused('This picture could not be processed. Please try again or use another picture.', previous: $exception);
        } finally {
            @unlink($working);
        }
    }
}
