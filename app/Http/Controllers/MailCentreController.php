<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\MailAttachment;
use App\Models\MailMessage;
use App\Services\MailCentre\AttachmentFiles;
use App\Services\MailCentre\EmailHtml;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MAIL-01: the only way to see an email's HTML or open its attachments. Both check, on the server, that the
 * user may open the mailbox. HTML is cleaned and shown in a sandbox with no scripts; pictures from the internet
 * load only when "Show images" was pressed. Attachments are served privately; only PDFs and pictures open
 * in the browser, everything else downloads.
 */
class MailCentreController extends Controller
{
    public function body(Request $request, MailMessage $message, EmailHtml $html, AttachmentFiles $files): Response
    {
        $this->authorizeOpen($request, 'view', $message);

        $showImages = $request->boolean('images');
        $message->loadMissing('attachments');
        $clean = $html->clean($message->html_body, $showImages, $files->inlinePictures($message));

        $imageSources = $showImages ? 'data: https: http:' : 'data:';

        return response($html->page($clean), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'none'; img-src {$imageSources}; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'; sandbox allow-popups allow-popups-to-escape-sandbox",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function attachment(Request $request, MailAttachment $attachment, AttachmentFiles $files): StreamedResponse
    {
        $this->authorizeOpen($request, 'view', $attachment);

        try {
            $media = $files->open($attachment);
        } catch (RuntimeException $exception) {
            abort(403, $exception->getMessage());
        }

        $opensInBrowser = in_array($attachment->mime_type, MailAttachment::INLINE_TYPES, true) && ! $request->boolean('download');
        $name = (string) $attachment->filename;

        activity('email_centre')->performedOn($attachment->message)->causedBy($request->user())
            ->event('attachment_opened')->log('Email attachment opened');

        return Storage::disk($media->disk)->response($media->getPathRelativeToRoot(), $name, [
            'Content-Type' => $opensInBrowser ? $attachment->mime_type : 'application/octet-stream',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => 'sandbox',
        ], $opensInBrowser ? 'inline' : 'attachment');
    }

    private function authorizeOpen(Request $request, string $ability, MailMessage|MailAttachment $record): void
    {
        $user = $request->user();

        abort_if($user === null || ! $user->is_active, 403);
        abort_unless($user->can($ability, $record), 403);
    }
}
