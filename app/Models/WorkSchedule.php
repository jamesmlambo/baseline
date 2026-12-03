<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ScheduleRecurrence;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * An employee's weekly timetable as management prepares it (WFM-04): which days they work, each day's
 * start and finish and optional lunch break, from which date and for how long. A draft until published;
 * publishing writes roster patterns (the roster engine stays the single source of who works when).
 *
 * days: list of {weekday: 1–7, starts_at: "HH:MM", ends_at: "HH:MM", break_starts_at: ?"HH:MM", break_minutes: ?int}
 * — only working days are listed.
 */
#[Fillable(['employee_id', 'name', 'status', 'kind', 'effective_from', 'recurrence', 'recurrence_count', 'effective_until', 'days', 'notes', 'created_by'])]
class WorkSchedule extends Model
{
    use LogsActivity;

    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    public const PERMANENT = 'permanent';

    public const TEMPORARY = 'temporary';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['status' => self::DRAFT, 'kind' => self::PERMANENT, 'recurrence' => 'indefinite'];

    protected function casts(): array
    {
        return [
            'effective_from' => 'immutable_date',
            'effective_until' => 'immutable_date',
            'recurrence' => ScheduleRecurrence::class,
            'recurrence_count' => 'integer',
            'days' => 'array',
            'published_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('people')
            ->logOnly(['employee_id', 'name', 'status', 'kind', 'effective_from', 'effective_until', 'recurrence', 'days'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /**
     * Working days keyed by weekday number.
     *
     * @return array<int, array{weekday: int, starts_at: string, ends_at: string, break_starts_at: ?string, break_minutes: ?int}>
     */
    public function workingDays(): array
    {
        $days = [];

        foreach ($this->days ?? [] as $day) {
            $days[(int) $day['weekday']] = [
                'weekday' => (int) $day['weekday'],
                'starts_at' => substr((string) $day['starts_at'], 0, 5),
                'ends_at' => substr((string) $day['ends_at'], 0, 5),
                'break_starts_at' => filled($day['break_starts_at'] ?? null) ? substr((string) $day['break_starts_at'], 0, 5) : null,
                'break_minutes' => filled($day['break_minutes'] ?? null) ? (int) $day['break_minutes'] : null,
            ];
        }

        ksort($days);

        return $days;
    }

    /**
     * Scheduled minutes a week before breaks (WFM-03: e.g. 42.5 hours for Lehlohonolo). Overnight shifts count to the next morning.
     */
    public function weeklyMinutes(): int
    {
        return array_sum(array_map(function (array $day): int {
            [$startHour, $startMinute] = array_map('intval', explode(':', $day['starts_at']));
            [$endHour, $endMinute] = array_map('intval', explode(':', $day['ends_at']));
            $minutes = ($endHour * 60 + $endMinute) - ($startHour * 60 + $startMinute);

            return $minutes <= 0 ? $minutes + 1440 : $minutes;
        }, $this->workingDays()));
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<RosterPattern, $this>
     */
    public function rosterPatterns(): HasMany
    {
        return $this->hasMany(RosterPattern::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function publishedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
