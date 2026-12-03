<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ComposeMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * MAIL-02: an email someone started and saved for later. Kept in the app (not on the mail server), only for the
 * person who wrote it. Addresses, body and attachment list are encrypted.
 */
#[Fillable(['mailbox_id', 'user_id', 'mail_conversation_id', 'reply_to_message_id', 'mode', 'to_addresses', 'cc_addresses', 'bcc_addresses', 'subject', 'body', 'attachments', 'forwarded_attachment_ids'])]
#[Hidden(['body'])]
class MailDraft extends Model
{
    protected function casts(): array
    {
        return [
            'mode' => ComposeMode::class,
            'to_addresses' => 'encrypted:array',
            'cc_addresses' => 'encrypted:array',
            'bcc_addresses' => 'encrypted:array',
            'body' => 'encrypted',
            'attachments' => 'encrypted:array',
            'forwarded_attachment_ids' => 'encrypted:array',
        ];
    }

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<MailConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MailConversation::class, 'mail_conversation_id');
    }

    /**
     * @return BelongsTo<MailMessage, $this>
     */
    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(MailMessage::class, 'reply_to_message_id');
    }
}
