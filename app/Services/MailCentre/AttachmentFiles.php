<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Models\MailAttachment;
use App\Models\MailMessage;
use App\Services\Security\FileScanner;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * MAIL-01: an attachment is taken out of the stored original the first time someone opens it, scanned
 * (FileScanner) and kept privately with a random file name. Infected files are never handed out.
 */
final class AttachmentFiles
{
    public function __construct(
        private readonly MessageStore $store,
        private readonly EmailParser $parser,
        private readonly FileScanner $scanner,
    ) {}

    public function open(MailAttachment $attachment): Media
    {
        $media = $attachment->getFirstMedia('file');

        if ($media !== null) {
            return $media;
        }

        if ($attachment->scan_status === FileScanner::INFECTED) {
            throw new RuntimeException('This attachment was found to be unsafe and cannot be opened.');
        }

        $part = $this->part($attachment);
        $temporary = tempnam(sys_get_temp_dir(), 'mail-att-');
        file_put_contents($temporary, $part['content']);

        try {
            $status = $this->scanner->scan($temporary);
            $attachment->forceFill(['scan_status' => $status])->save();

            if ($status === FileScanner::INFECTED) {
                throw new RuntimeException('This attachment was found to be unsafe and cannot be opened.');
            }

            $extension = strtolower(pathinfo($part['filename'], PATHINFO_EXTENSION));

            return $attachment->addMedia($temporary)
                ->usingName(pathinfo($part['filename'], PATHINFO_FILENAME) ?: 'attachment')
                ->usingFileName(Str::random(40).($extension !== '' && preg_match('/^[a-z0-9]{1,8}$/', $extension) === 1 ? '.'.$extension : ''))
                ->toMediaCollection('file');
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }

    /**
     * Inline pictures of a message by Content-ID, for showing its HTML.
     *
     * @return array<string, array{mime_type: string, content: string}>
     */
    public function inlinePictures(MailMessage $message): array
    {
        $inline = $message->attachments->filter(fn (MailAttachment $attachment): bool => $attachment->content_id !== null && str_starts_with($attachment->mime_type, 'image/'));

        if ($inline->isEmpty()) {
            return [];
        }

        $raw = $this->store->original($message);

        if ($raw === null) {
            return [];
        }

        $pictures = [];

        foreach ($inline as $attachment) {
            $part = $this->parser->attachment($raw, $attachment->part_index);

            if ($part !== null) {
                $pictures[strtolower((string) $attachment->content_id)] = ['mime_type' => $attachment->mime_type, 'content' => $part['content']];
            }
        }

        return $pictures;
    }

    /**
     * @return array{content: string, filename: string, mime_type: string}
     */
    private function part(MailAttachment $attachment): array
    {
        $raw = $this->store->original($attachment->message);
        $part = $raw !== null ? $this->parser->attachment($raw, $attachment->part_index) : null;

        if ($part === null) {
            throw new RuntimeException('The attachment could not be found in the original email.');
        }

        return $part;
    }
}
