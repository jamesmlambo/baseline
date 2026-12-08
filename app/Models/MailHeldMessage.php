<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAIL-01: an email the Email Centre could not bring in, kept by where it sits on the mail server (folder, the
 * folder's numbering and the email's number in it). Never holds message contents.
 */
#[Fillable(['mailbox_id', 'mail_folder_id', 'uid_validity', 'uid', 'reason', 'size_bytes', 'attempts', 'last_tried_at', 'resolved_at'])]
class MailHeldMessage extends Model
{
    public const TOO_LARGE = 'too_large';

    public const NOT_HANDED_OVER = 'not_handed_over';

    protected function casts(): array
    {
        return [
            'uid_validity' => 'integer',
            'uid' => 'integer',
            'size_bytes' => 'integer',
            'attempts' => 'integer',
            'last_tried_at' => 'immutable_datetime',
            'resolved_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWaiting(Builder $query): void
    {
        $query->whereNull('resolved_at');
    }

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return BelongsTo<MailFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MailFolder::class, 'mail_folder_id');
    }
}
