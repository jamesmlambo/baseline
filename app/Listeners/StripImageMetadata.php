<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Models\MailAttachment;
use App\Support\MediaFile;
use App\Support\PictureCleaner;
use Illuminate\Support\Facades\Log;
use Spatie\MediaLibrary\MediaCollections\Events\MediaHasBeenAddedEvent;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Throwable;

/**
 * SEC-08: re-encodes an uploaded picture so EXIF, XMP and IPTC data (GPS location, camera serials) is not kept.
 *
 * The picture is cleaned by {@see PictureCleaner}, which always writes with a tool that keeps only the pixels and
 * then reads the result back. A picture that cannot be cleaned and confirmed is removed again and the upload is
 * refused with a plain message: it is never left in storage as it arrived.
 *
 * Limit of this release: the picture is cleaned straight after it is stored, in the same request, not before. For
 * that moment the file in storage is the one that was uploaded.
 */
class StripImageMetadata
{
    /** JPEG, PNG and WebP are re-encoded; a GIF is checked and refused if it carries anything besides the picture. */
    private const CLEANED_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function handle(MediaHasBeenAddedEvent $event): void
    {
        $media = $event->media;

        if (! in_array($media->mime_type, self::CLEANED_TYPES, true)) {
            return;
        }

        // Another step (the virus scan) may already have removed the upload: there is nothing left to clean.
        if (Media::query()->whereKey($media->getKey())->doesntExist()) {
            return;
        }

        try {
            $size = MediaFile::withLocalCopy($media, function (string $path) use ($media): int {
                PictureCleaner::clean($path, (string) $media->mime_type);
                clearstatcache(true, $path);

                return (int) filesize($path);
            }, writeBack: true);
        } catch (Throwable $exception) {
            $this->refuse($media, $exception);

            return;
        }

        $media->forceFill(['size' => $size])->saveQuietly();
    }

    /**
     * @throws PictureRefused
     */
    private function refuse(Media $media, Throwable $exception): void
    {
        // An attachment of an email that arrived is the sender's own file, kept privately for staff as it came:
        // it is not a lodge upload and removing it would lose part of the email.
        if ($media->model instanceof MailAttachment) {
            Log::warning('A picture attached to an email could not be cleaned and is kept as received.', ['media' => $media->id, 'type' => $media->mime_type]);

            return;
        }

        if (! $exception instanceof PictureRefused) {
            report($exception);
        }

        $disk = $media->disk;
        $key = $media->getPathRelativeToRoot();

        $removed = rescue(function () use ($media): bool {
            $media->delete();

            return true;
        }, false);

        // Verify-5 N5-03: the record going is not proof the file went too. Check that the file as it arrived is
        // gone from storage, and try again if not.
        $removed = PictureCleaner::removeStored($disk, $key) && $removed;

        if (! $removed) {
            Log::error('A picture that could not be cleaned could not be removed from storage either.', ['media' => $media->id, 'disk' => $media->disk]);
        }

        throw $exception instanceof PictureRefused
            ? $exception
            : new PictureRefused('This picture could not be processed. Please try again or use another picture.', previous: $exception);
    }
}
