<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MailFolderRole;
use Database\Factories\MailMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * MAIL-01: one email in a conversation. Addresses, names and bodies are encrypted (personal data); the sender
 * is found through a keyed hash of the address. The original .eml is kept, encrypted, in private storage.
 */
#[Fillable(['mailbox_id', 'mail_conversation_id', 'mail_folder_id', 'location', 'uid', 'message_id', 'in_reply_to', 'references', 'from_address', 'from_name', 'from_hash', 'to_addresses', 'cc_addresses', 'bcc_addresses', 'reply_to', 'subject', 'snippet', 'text_body', 'html_body', 'has_remote_images', 'is_outgoing', 'is_read', 'is_starred', 'size', 'eml_path', 'sent_at', 'pending_flags', 'pending_move', 'sent_by'])]
#[Hidden(['text_body', 'html_body', 'eml_path'])]
class MailMessage extends Model
{
    /** @use HasFactory<MailMessageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'location' => MailFolderRole::class,
            'uid' => 'integer',
            'from_address' => 'encrypted',
            'from_name' => 'encrypted',
            'to_addresses' => 'encrypted:array',
            'cc_addresses' => 'encrypted:array',
            'bcc_addresses' => 'encrypted:array',
            'reply_to' => 'encrypted:array',
            'snippet' => 'encrypted',
            'text_body' => 'encrypted',
            'html_body' => 'encrypted',
            'has_remote_images' => 'boolean',
            'is_outgoing' => 'boolean',
            'is_read' => 'boolean',
            'is_starred' => 'boolean',
            'size' => 'integer',
            'sent_at' => 'immutable_datetime',
            'pending_flags' => 'array',
            'pending_move' => MailFolderRole::class,
        ];
    }

    /**
     * Keyed hash of an email address, the same way guests are looked up (SEC-07).
     */
    public static function addressHash(?string $address): ?string
    {
        $address = strtolower(trim((string) $address));

        return $address === '' ? null : hash_hmac('sha256', 'mail:'.$address, (string) config('app.key'));
    }

    /**
     * @return BelongsTo<Mailbox, $this>
     */
    public function mailbox(): BelongsTo
    {
        return $this->belongsTo(Mailbox::class);
    }

    /**
     * @return BelongsTo<MailConversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MailConversation::class, 'mail_conversation_id');
    }

    /**
     * @return BelongsTo<MailFolder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(MailFolder::class, 'mail_folder_id');
    }

    /**
     * @return HasMany<MailAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(MailAttachment::class)->orderBy('part_index');
    }

    public function senderLabel(): string
    {
        return filled($this->from_name) ? (string) $this->from_name : (string) ($this->from_address ?? 'Unknown sender');
    }

    /**
     * @return list<string>
     */
    public function referenceIds(): array
    {
        return array_values(array_filter(preg_split('/\s+/', trim($this->in_reply_to.' '.$this->references)) ?: []));
    }
}
