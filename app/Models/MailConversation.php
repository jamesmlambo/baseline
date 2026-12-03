<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConversationChannel;
use App\Enums\ConversationStatus;
use App\Enums\EmailCategory;
use Database\Factories\MailConversationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * MAIL-01: messages that belong together (Message-ID, In-Reply-To, References), linked to a guest only on
 * one exact sender match. The channel column lets WhatsApp or SMS join the same inbox later.
 */
#[Fillable(['mailbox_id', 'channel', 'subject', 'guest_id', 'booking_id', 'quotation_id', 'last_message_at', 'assigned_to', 'status', 'status_changed_at', 'ai_summary', 'ai_category', 'ai_urgent', 'ai_template', 'ai_details', 'ai_updated_at'])]
class MailConversation extends Model
{
    /** @use HasFactory<MailConversationFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'channel' => ConversationChannel::class,
            'last_message_at' => 'immutable_datetime',
            'status' => ConversationStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'ai_summary' => 'encrypted',
            'ai_category' => EmailCategory::class,
            'ai_urgent' => 'boolean',
            'ai_details' => 'encrypted:array',
            'ai_updated_at' => 'immutable_datetime',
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
     * @return HasMany<MailMessage, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(MailMessage::class);
    }

    /**
     * @return HasOne<MailMessage, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(MailMessage::class)->ofMany(['sent_at' => 'max', 'id' => 'max']);
    }

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        return $this->belongsTo(Guest::class);
    }

    /**
     * @return BelongsTo<Booking, $this>
     */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * @return HasMany<MailNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(MailNote::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }

    /**
     * @return BelongsTo<Quotation, $this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }
}
