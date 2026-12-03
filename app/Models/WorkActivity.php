<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Something an employee recorded on "What I Am Doing" (WFM-15): what, where, when it started and finished,
 * pauses, notes and photos, and the assigned task it belongs to if any. Times come from the server.
 * It is a record of work, not attendance: it never creates or changes attendance or pay (WFM-17).
 */
#[Fillable(['employee_id', 'user_id', 'activity_type_id', 'room_id', 'location', 'description', 'task_id', 'is_break', 'status', 'started_at', 'notes'])]
class WorkActivity extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const ACTIVE = 'active';

    public const PAUSED = 'paused';

    public const FINISHED = 'finished';

    protected function casts(): array
    {
        return [
            'is_break' => 'boolean',
            'started_at' => 'immutable_datetime',
            'paused_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'flagged_at' => 'immutable_datetime',
            'paused_seconds' => 'integer',
            'duration_seconds' => 'integer',
        ];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('photos')->useDisk('local')->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    /**
     * @param  Builder<WorkActivity>  $query
     */
    public function scopeRunning(Builder $query): void
    {
        $query->whereIn('status', [self::ACTIVE, self::PAUSED]);
    }

    public function isRunning(): bool
    {
        return $this->status !== self::FINISHED;
    }

    /**
     * Working seconds so far (or in total), from server timestamps, without paused time.
     */
    public function elapsedSeconds(?CarbonImmutable $now = null): int
    {
        if ($this->duration_seconds !== null) {
            return $this->duration_seconds;
        }

        $end = $this->status === self::PAUSED && $this->paused_at !== null ? $this->paused_at : ($now ?? CarbonImmutable::now());

        return max(0, (int) $this->started_at->diffInSeconds($end) - $this->paused_seconds);
    }

    public function whereLabel(): ?string
    {
        return $this->room?->name ?? $this->location ?? $this->description;
    }

    public static function durationLabel(int $seconds): string
    {
        $minutes = intdiv($seconds, 60);

        return $minutes >= 60 ? intdiv($minutes, 60).' h '.($minutes % 60).' min' : $minutes.' min';
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<ActivityType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(ActivityType::class, 'activity_type_id');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return BelongsTo<Task, $this>
     */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }
}
