<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MailFolderRole;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAIL-01: a server folder of a mailbox (Inbox, Sent, Drafts, Spam, Trash) and how far the sync has read it:
 * the highest UID saved, valid while the folder's UIDVALIDITY stays the same.
 */
#[Fillable(['mailbox_id', 'role', 'path', 'chosen_by_hand', 'uid_validity', 'last_uid', 'last_synced_at'])]
class MailFolder extends Model
{
    protected function casts(): array
    {
        return [
            'role' => MailFolderRole::class,
            'chosen_by_hand' => 'boolean',
            'uid_validity' => 'integer',
            'last_uid' => 'integer',
            'last_synced_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }
}
