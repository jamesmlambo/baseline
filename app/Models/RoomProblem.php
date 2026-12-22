<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\RoomProblemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Something an inspection found wrong in a room, open until it is fixed (client, 22 Dec 2026). One open problem per
 * room and checklist item: finding it again keeps the date it was first found.
 */
#[Fillable(['room_id', 'found_in_id', 'last_seen_in_id', 'item_key', 'section', 'label', 'note', 'is_urgent', 'found_at', 'warned_at', 'fixed_at', 'fixed_by', 'fix_note'])]
class RoomProblem extends Model
{
    /** @use HasFactory<RoomProblemFactory> */
    use HasFactory;

    use LogsActivity;

    protected function casts(): array
    {
        return [
            'is_urgent' => 'boolean',
            'found_at' => 'immutable_datetime',
            'warned_at' => 'immutable_datetime',
            'fixed_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('housekeeping')->logOnly(['label', 'note', 'is_urgent', 'fixed_at', 'fixed_by', 'fix_note'])->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * Fixing it later than this many days after it was found is too late.
     */
    public static function daysAllowed(): int
    {
        return max(1, (int) Setting::get('inspections.unfixed_days', 3));
    }

    /**
     * @param  Builder<RoomProblem>  $query
     */
    public function scopeOpen(Builder $query): void
    {
        $query->whereNull('fixed_at');
    }

    /**
     * Not fixed in time: urgent ones straight away, the rest after the days in Settings.
     *
     * @param  Builder<RoomProblem>  $query
     */
    public function scopeOverdue(Builder $query): void
    {
        $query->whereNull('fixed_at')->where(fn (Builder $late): Builder => $late
            ->where('is_urgent', true)
            ->orWhere('found_at', '<=', CarbonImmutable::now()->subDays(self::daysAllowed())));
    }

    public function isOverdue(): bool
    {
        return $this->fixed_at === null
            && ($this->is_urgent || $this->found_at->lessThanOrEqualTo(CarbonImmutable::now()->subDays(self::daysAllowed())));
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<RoomInspection, $this>
     */
    public function foundIn(): BelongsTo
    {
        return $this->belongsTo(RoomInspection::class, 'found_in_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function fixer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fixed_by');
    }
}
