<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAIL-01: one run of the mailbox sync (scheduled, "Check now" or instant), with how many new messages it saved
 * or why it failed. Never holds message contents.
 */
#[Fillable(['mailbox_id', 'trigger', 'status', 'new_messages', 'error', 'started_at', 'finished_at'])]
class MailSyncRun extends Model
{
    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'new_messages' => 'integer',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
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
