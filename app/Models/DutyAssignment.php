<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TaskPriority;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A recurring responsibility (WFM-11): this task definition, for this employee, in this room or place,
 * on these days. It is not ownership: it can be handed over for a period or for good (duty transfers),
 * and its tasks are generated day by day (DutyScheduler) — never twice for the same day.
 *
 * frequency: once (that one day only), working_days (the employee's rostered days), daily, weekdays (the ticked weekdays),
 * weekly / fortnightly (on the start date's weekday), monthly (on the start date's day of the month),
 * interval (every N days from the start date), dates (only the listed dates).
 *
 * when_off: what happens if the person is off, absent or on leave that day — skip, leave the task
 * unassigned for management, give it to the named replacement, or move it to their next working day.
 */
#[Fillable([
    'task_definition_id', 'employee_id', 'room_id', 'location', 'frequency', 'weekdays', 'interval_days', 'dates',
    'starts_on', 'ends_on', 'time_of_day', 'when_off', 'replacement_employee_id', 'priority', 'notes', 'is_active', 'created_by',
])]
class DutyAssignment extends Model
{
    use LogsActivity;

    public const FREQUENCIES = [
        'once' => 'This day only',
        'working_days' => 'Every working day',
        'daily' => 'Every day',
        'weekdays' => 'On selected weekdays',
        'weekly' => 'Weekly',
        'fortnightly' => 'Every two weeks',
        'monthly' => 'Monthly',
        'interval' => 'Every few days',
        'dates' => 'On specific dates',
    ];

    public const WHEN_OFF = [
        'unassigned' => 'Leave it unassigned for management',
        'skip' => 'Skip it that day',
        'replacement' => 'Give it to a named replacement',
        'next_working_day' => 'Move it to their next working day',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['frequency' => 'working_days', 'when_off' => 'unassigned', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'weekdays' => 'array',
            'dates' => 'array',
            'interval_days' => 'integer',
            'starts_on' => 'immutable_date',
            'ends_on' => 'immutable_date',
            'priority' => TaskPriority::class,
            'is_active' => 'boolean',
        ];
    }

    /**
     * A one-day duty starts and ends on its day.
     */
    protected static function booted(): void
    {
        static::saving(function (DutyAssignment $duty): void {
            if ($duty->frequency === 'once') {
                $duty->ends_on = $duty->starts_on;
            }
        });
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('operations')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @param  Builder<DutyAssignment>  $query
     */
    public function scopeActiveOn(Builder $query, CarbonImmutable $date): void
    {
        $query->where('is_active', true)
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->where(fn (Builder $inner) => $inner->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date->toDateString()));
    }

    /**
     * Whether the duty's calendar falls on this date (before looking at who is working). "Every working
     * day" always says yes here; the scheduler checks the person's roster.
     */
    public function fallsOn(CarbonImmutable $date): bool
    {
        if ($date->lessThan($this->starts_on) || ($this->ends_on !== null && $date->greaterThan($this->ends_on))) {
            return false;
        }

        $daysSinceStart = (int) $this->starts_on->diffInDays($date);

        return match ($this->frequency) {
            'once', 'working_days', 'daily' => true,
            'weekdays' => in_array($date->isoWeekday(), array_map('intval', $this->weekdays ?? []), true),
            'weekly' => $date->isoWeekday() === $this->starts_on->isoWeekday(),
            'fortnightly' => $date->isoWeekday() === $this->starts_on->isoWeekday() && intdiv($daysSinceStart, 7) % 2 === 0,
            'monthly' => $date->day === min($this->starts_on->day, $date->daysInMonth),
            'interval' => $this->interval_days > 0 && $daysSinceStart % $this->interval_days === 0,
            'dates' => in_array($date->toDateString(), $this->dates ?? [], true),
            default => false,
        };
    }

    /**
     * Who holds the duty on a date: a hand-over covering the date (the newest wins), else the assigned employee.
     */
    public function holderOn(CarbonImmutable $date): ?Employee
    {
        $transfer = $this->transfers()
            ->with('employee')
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date->toDateString()))
            ->latest('starts_on')
            ->latest('id')
            ->first();

        return $transfer?->employee ?? $this->employee;
    }

    /**
     * How often, in words: "Every working day at 07:30", "Thu, Fri, Sat", "This day only: Thu 3 Dec".
     */
    public function scheduleLabel(): string
    {
        $days = ['', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $when = match ($this->frequency) {
            'once' => 'This day only: '.$this->starts_on->format('D j M'),
            'weekdays' => collect($this->weekdays ?? [])->map(fn (mixed $day): string => $days[(int) $day] ?? '')->filter()->implode(', '),
            'weekly' => 'Every '.$this->starts_on->format('l'),
            'fortnightly' => 'Every second '.$this->starts_on->format('l'),
            'monthly' => 'Monthly on day '.$this->starts_on->day,
            'interval' => "Every {$this->interval_days} days",
            default => self::FREQUENCIES[$this->frequency] ?? $this->frequency,
        };

        return $when.($this->time_of_day !== null ? ' at '.substr((string) $this->time_of_day, 0, 5) : '');
    }

    public function label(): string
    {
        $where = $this->room?->name ?? $this->location;

        return $this->definition->name.($where !== null ? " — {$where}" : '');
    }

    /**
     * @return BelongsTo<TaskDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(TaskDefinition::class, 'task_definition_id');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function replacement(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'replacement_employee_id');
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    /**
     * @return HasMany<DutyTransfer, $this>
     */
    public function transfers(): HasMany
    {
        return $this->hasMany(DutyTransfer::class);
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class);
    }
}
