<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\StaffMessage;
use Illuminate\Support\Facades\Storage;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MSG-07: a message attachment (PDF or picture) is private. Only the sender and the recipient of its message
 * may open it — nobody else, management included. Served from private storage, never a public folder; PDFs
 * open sandboxed so nothing in them can run as the site.
 */
class StaffMessageAttachmentController extends Controller
{
    public function __invoke(StaffMessage $message, Media $media): StreamedResponse
    {
        $user = auth()->user();

        abort_if($user === null || ! $user->is_active, 403);
        abort_unless($user->can('view', $message), 403);
        abort_unless($media->model_type === $message->getMorphClass() && (int) $media->model_id === $message->id && $media->collection_name === 'attachments', 404);
        abort_unless(in_array($media->mime_type, StaffMessage::ATTACHMENT_TYPES, true), 404);

        $download = request()->boolean('download');
        $name = $media->name.'.'.strtolower(pathinfo($media->file_name, PATHINFO_EXTENSION));

        return Storage::disk($media->disk)->response($media->getPathRelativeToRoot(), $name, [
            'Content-Type' => $media->mime_type,
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], $download ? 'attachment' : 'inline');
    }
}
