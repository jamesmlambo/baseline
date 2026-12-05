<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\StaffMessage;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MSG-07: a message attachment (PDF or picture) is private. Only the sender and the recipient of its message may
 * open it, nobody else, management included. Served from private storage, never a public folder; PDFs open
 * sandboxed so nothing in them can run as the site. The website and the staff app both serve attachments here.
 */
final class StaffMessageAttachments
{
    public function respond(?User $user, StaffMessage $message, Media $media, bool $download = false): StreamedResponse
    {
        abort_if($user === null || ! $user->is_active, 403);
        abort_unless($user->can('view', $message), 403);
        abort_unless(self::belongsTo($media, $message), 404);

        return Storage::disk($media->disk)->response($media->getPathRelativeToRoot(), self::fileName($media), [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], $download ? 'attachment' : 'inline');
    }

    /** The file is one of this message's attachments, of a type messages may carry. */
    public static function belongsTo(Media $media, StaffMessage $message): bool
    {
        return $media->model_type === $message->getMorphClass()
            && (int) $media->model_id === $message->id
            && $media->collection_name === 'attachments'
            && in_array($media->mime_type, StaffMessage::ATTACHMENT_TYPES, true);
    }

    public static function fileName(Media $media): string
    {
        return $media->name.'.'.strtolower(pathinfo($media->file_name, PATHINFO_EXTENSION));
    }
}
