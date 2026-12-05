<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\StaffMessage;
use App\Services\Messaging\StaffMessageAttachments;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MSG-07: a private message attachment on the website (sender and recipient only; see StaffMessageAttachments).
 */
class StaffMessageAttachmentController extends Controller
{
    public function __invoke(StaffMessage $message, Media $media, StaffMessageAttachments $attachments): StreamedResponse
    {
        return $attachments->respond(auth()->user(), $message, $media, request()->boolean('download'));
    }
}
