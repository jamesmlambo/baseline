<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\StaffMessageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * MSG-07: a private message from one staff login to another, with optional PDF or image attachments.
 * Read only by the two of them; attachments are private files served through StaffMessageAttachmentController.
 */
#[Fillable(['sender_id', 'recipient_id', 'body'])]
class StaffMessage extends Model implements HasMedia
{
    /** @use HasFactory<StaffMessageFactory> */
    use HasFactory, InteractsWithMedia;

    /** PDF and pictures only. */
    public const ATTACHMENT_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];

    public const ATTACHMENT_EXTENSIONS = ['pdf', 'jpg', 'jpeg', 'png', 'webp', 'gif'];

    public const MAX_ATTACHMENTS = 5;

    public const MAX_ATTACHMENT_KB = 10240;

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')->useDisk(config('filesystems.default'))->acceptsMimeTypes(self::ATTACHMENT_TYPES);
    }

    protected function casts(): array
    {
        return [
            'body' => 'encrypted',
            'read_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    public function isRemoved(): bool
    {
        return $this->removed_at !== null;
    }

    /**
     * Messages between two people, either way.
     *
     * @param  Builder<StaffMessage>  $query
     */
    public function scopeBetween(Builder $query, int $oneUserId, int $otherUserId): void
    {
        $query->where(fn (Builder $pair) => $pair
            ->where(fn (Builder $way) => $way->where('sender_id', $oneUserId)->where('recipient_id', $otherUserId))
            ->orWhere(fn (Builder $way) => $way->where('sender_id', $otherUserId)->where('recipient_id', $oneUserId)));
    }

    /**
     * @param  Builder<StaffMessage>  $query
     */
    public function scopeInvolving(Builder $query, int $userId): void
    {
        $query->where(fn (Builder $either) => $either->where('sender_id', $userId)->orWhere('recipient_id', $userId));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_id');
    }
}
