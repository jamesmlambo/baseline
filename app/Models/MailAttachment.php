<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * MAIL-01: a file attached to an email. Listed at sync; the file itself is taken out of the stored .eml,
 * scanned and saved privately only when someone first opens it.
 */
#[Fillable(['mail_message_id', 'part_index', 'filename', 'mime_type', 'size', 'content_id', 'is_inline', 'scan_status'])]
class MailAttachment extends Model implements HasMedia
{
    use InteractsWithMedia;

    /** Types opened in the browser; everything else downloads. Pictures and PDFs only, as staff messages. */
    public const INLINE_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('file')->useDisk(config('filesystems.default'))->singleFile();
    }

    protected function casts(): array
    {
        return [
            'filename' => 'encrypted',
            'size' => 'integer',
            'is_inline' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<MailMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(MailMessage::class, 'mail_message_id');
    }
}
