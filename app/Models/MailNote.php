<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAIL-04: an internal note on a conversation, seen only by staff who may open the mailbox (never emailed).
 */
#[Fillable(['mail_conversation_id', 'user_id', 'body'])]
class MailNote extends Model
{
    protected function casts(): array
    {
        return ['body' => 'encrypted'];
    }

    /**
     * @return BelongsTo<MailConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MailConversation::class, 'mail_conversation_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
