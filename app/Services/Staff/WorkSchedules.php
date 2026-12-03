<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\ScheduleRecurrence;
use App\Enums\StaffRole;
use App\Models\Employee;
use App\Models\RosterPattern;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Notifications\StaffAlert;
use App\Services\Staff\Attendance\AttendanceCalculator;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * WFM-04: drafting, previewing and publishing employee timetables. Publishing writes one roster pattern
 * per weekday (a shift, or a day off) for the schedule's dates, so the roster engine stays the only place
 * that decides who works when. Nothing in the past is ever changed:
 *
 * - Permanent: replaces the employee's permanent timetable from its start date. Earlier patterns end the
 *   day before; patterns that had not started yet are removed. Temporary timetables are left alone.
 * - Temporary: applies only for its period (it must end) and wins over the permanent timetable on those
 *   dates; afterwards the permanent timetable carries on by itself. Temporary periods cannot overlap.
 *
 * Patterns are dated rules, not generated shift rows, so "repeat until changed" needs no rolling horizon
 * and publishing twice can never create duplicate shifts.
 */
class WorkSchedules
{
    /**
     * @param  array<int, array{starts_at: string, ends_at: string, break_starts_at?: ?string, break_minutes?: ?int}>  $days  keyed by weekday 1–7, working days only
     */
    public function draft(Employee $employee, string $name, array $days, ?User $by = null, ?string $notes = null): WorkSchedule
    {
        return WorkSchedule::query()->create([
            'employee_id' => $employee->id,
            'name' => $name,
            'days' => $this->normaliseDays($days),
            'notes' => $notes,
            'created_by' => $by?->id,
        ]);
    }

    /**
     * The last day a schedule would apply, from its start date and recurrence (null = until changed).
     */
    public function lastDay(WorkSchedule $schedule): ?CarbonImmutable
    {
        if ($schedule->effective_from === null) {
            return null;
        }

        return $schedule->recurrence->lastDay($schedule->effective_from, $schedule->recurrence_count, $schedule->effective_until);
    }

    /**
     * What the schedule would look like day by day (WFM-04 preview), e.g. for the first two weeks.
     *
     * @return list<array{date: CarbonImmutable, label: string}>
     */
    public function preview(WorkSchedule $schedule, int $days = 14): array
    {
        $from = $schedule->effective_from ?? CarbonImmutable::today('Africa/Johannesburg')->startOfWeek();
        $last = $this->lastDay($schedule);
        $working = $schedule->workingDays();
        $rows = [];

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $from->addDays($offset);

            if ($last !== null && $date->greaterThan($last)) {
                break;
            }

            $day = $working[$date->isoWeekday()] ?? null;
            $label = $day === null
                ? 'Off'
                : $day['starts_at'].'–'.$day['ends_at'].($day['break_starts_at'] !== null ? ' · lunch from '.$day['break_starts_at'].($day['break_minutes'] !== null ? " ({$day['break_minutes']} min)" : '') : '');

            $rows[] = ['date' => $date, 'label' => $label];
        }

        return $rows;
    }

    public function publish(WorkSchedule $schedule, User $by, ?CarbonImmutable $today = null): WorkSchedule
    {
        $this->authorize($by);
        $today ??= CarbonImmutable::today('Africa/Johannesburg');

        if ($schedule->isPublished()) {
            throw new InvalidArgumentException('This timetable is already published. Edit it to make a change.');
        }

        if ($schedule->effective_from === null) {
            throw new InvalidArgumentException('Choose the date the timetable starts.');
        }

        if ($schedule->effective_from->lessThan($today)) {
            throw new InvalidArgumentException('A timetable cannot start in the past: past days keep the timetable they had.');
        }

        $last = $this->validated($schedule);

        return DB::transaction(function () use ($schedule, $by, $last): WorkSchedule {
            $employee = Employee::query()->lockForUpdate()->findOrFail($schedule->employee_id);
            $from = $schedule->effective_from;

            $this->writePatterns($schedule, $employee, $from, $last);

            $schedule->forceFill([
                'status' => WorkSchedule::PUBLISHED,
                'effective_until' => $last?->toDateString(),
                'published_by' => $by->id,
                'published_at' => now(),
            ])->save();

            activity('people')->performedOn($schedule)->causedBy($by)->event('schedule_published')
                ->log("Timetable \"{$schedule->name}\" published for {$employee->full_name} from {$from->format('j M Y')}");

            DB::afterCommit(fn () => $employee->user?->notify(new StaffAlert(
                'Your timetable has changed',
                "A new timetable starts on {$from->format('l j F')}".($last !== null ? " and runs until {$last->format('j F Y')}." : '.'),
                url('/staff/my-shifts'),
            )));

            return $schedule;
        });
    }

    /**
     * WFM-22: change a published timetable — working days, times, lunch, start date, how long it repeats,
     * name and notes — from a chosen date. Days before that date keep exactly what they had; from that date
     * the roster follows the changed timetable. A date in the past is allowed (e.g. a timetable that should
     * have started earlier): attendance for those days is worked out again, except days a manager corrected.
     * A permanent timetable that a later permanent one has already replaced cannot be changed (change the
     * later one). The person and the type (permanent or temporary) stay as they are.
     *
     * @param  array<string, mixed>  $changes  name, notes, days, effective_from, recurrence, recurrence_count, effective_until
     */
    public function revise(WorkSchedule $schedule, array $changes, CarbonImmutable $applyFrom, User $by, ?CarbonImmutable $today = null): WorkSchedule
    {
        $this->authorize($by);
        $today ??= CarbonImmutable::today('Africa/Johannesburg');

        if (! $schedule->isPublished()) {
            throw new InvalidArgumentException('This timetable is a draft: edit it and publish it.');
        }

        if ($schedule->kind === WorkSchedule::PERMANENT && $this->replacedBy($schedule) !== null) {
            throw new InvalidArgumentException("A later timetable (\"{$this->replacedBy($schedule)->name}\") replaces this one. Change that one instead.");
        }

        $before = $schedule->only(['name', 'days', 'effective_from', 'effective_until', 'recurrence', 'recurrence_count', 'notes']);
        $schedule->fill(array_intersect_key($changes, array_flip(['name', 'notes', 'days', 'effective_from', 'recurrence', 'recurrence_count', 'effective_until'])));

        if ($schedule->effective_from === null) {
            throw new InvalidArgumentException('Choose the date the timetable starts.');
        }

        if ($schedule->effective_from->greaterThan($before['effective_from'])) {
            throw new InvalidArgumentException('A published timetable cannot start later than it already does. Keep the start date and choose the date the changes apply from.');
        }

        $last = $this->validated($schedule);
        $applyFrom = CarbonImmutable::parse($applyFrom->toDateString(), 'Africa/Johannesburg');
        $from = $applyFrom->greaterThan($schedule->effective_from) ? $applyFrom : $schedule->effective_from;

        if ($last !== null && $from->greaterThan($last)) {
            throw new InvalidArgumentException('The changes would start after the timetable ends. Choose an earlier date or a later end.');
        }

        $schedule = DB::transaction(function () use ($schedule, $by, $last, $from, $before): WorkSchedule {
            $employee = Employee::query()->lockForUpdate()->findOrFail($schedule->employee_id);

            $this->writePatterns($schedule, $employee, $from, $last, revising: true);

            $schedule->forceFill(['effective_until' => $last?->toDateString()])->save();

            activity('people')->performedOn($schedule)->causedBy($by)->event('schedule_revised')
                ->withProperties(['from' => $from->toDateString(), 'before' => $before, 'after' => $schedule->only(array_keys($before))])
                ->log("Timetable \"{$schedule->name}\" for {$employee->full_name} changed from {$from->format('j M Y')}");

            DB::afterCommit(fn () => $employee->user?->notify(new StaffAlert(
                'Your timetable has changed',
                "Your timetable changes from {$from->format('l j F')}".($last !== null ? " and runs until {$last->format('j F Y')}." : '.'),
                url('/staff/my-shifts'),
            )));

            return $schedule;
        });

        // Past days now under the changed timetable: work their attendance out again (corrected days are kept).
        $calculator = app(AttendanceCalculator::class);

        for ($date = $from; $date->lessThanOrEqualTo($today) && ($last === null || $date->lessThanOrEqualTo($last)); $date = $date->addDay()) {
            $calculator->derive($schedule->employee, $date);
        }

        return $schedule;
    }

    /**
     * The later published permanent timetable that replaces this one, if any.
     */
    public function replacedBy(WorkSchedule $schedule): ?WorkSchedule
    {
        if ($schedule->kind !== WorkSchedule::PERMANENT || $schedule->effective_from === null) {
            return null;
        }

        return WorkSchedule::query()
            ->where('employee_id', $schedule->employee_id)
            ->where('status', WorkSchedule::PUBLISHED)
            ->where('kind', WorkSchedule::PERMANENT)
            ->whereKeyNot($schedule->id)
            ->whereDate('effective_from', '>', $schedule->effective_from->toDateString())
            ->oldest('effective_from')
            ->first();
    }

    /**
     * Checks shared by publishing and changing; returns the last day (null = until changed).
     */
    private function validated(WorkSchedule $schedule): ?CarbonImmutable
    {
        if ($schedule->workingDays() === []) {
            throw new InvalidArgumentException('Tick at least one working day.');
        }

        if ($schedule->recurrence->needsCount() && ($schedule->recurrence_count ?? 0) < 1) {
            throw new InvalidArgumentException('Say for how many weeks or months the timetable repeats.');
        }

        $last = $this->lastDay($schedule);

        if ($schedule->recurrence === ScheduleRecurrence::UntilDate && $last === null) {
            throw new InvalidArgumentException('Choose the last date of the timetable.');
        }

        if ($last !== null && $last->lessThan($schedule->effective_from)) {
            throw new InvalidArgumentException('The last date must be on or after the start date.');
        }

        if ($schedule->kind === WorkSchedule::TEMPORARY && $last === null) {
            throw new InvalidArgumentException('A temporary timetable needs an end: choose how long it lasts.');
        }

        return $last;
    }

    /**
     * One roster pattern per weekday from $from to $last, replacing what applied on those dates. For a
     * permanent timetable, earlier permanent lines end the day before and lines starting later are removed;
     * for a temporary one, only its own lines are replaced. Days before $from are never changed.
     */
    private function writePatterns(WorkSchedule $schedule, Employee $employee, CarbonImmutable $from, ?CarbonImmutable $last, bool $revising = false): void
    {
        if ($schedule->kind === WorkSchedule::TEMPORARY) {
            $overlap = WorkSchedule::query()
                ->where('employee_id', $employee->id)
                ->whereKeyNot($schedule->id)
                ->where('status', WorkSchedule::PUBLISHED)
                ->where('kind', WorkSchedule::TEMPORARY)
                ->whereDate('effective_from', '<=', $last->toDateString())
                ->whereDate('effective_until', '>=', $from->toDateString())
                ->exists();

            if ($overlap) {
                throw new InvalidArgumentException('Another temporary timetable already covers some of these dates.');
            }

            if ($revising) {
                $schedule->rosterPatterns()->whereDate('effective_from', '>=', $from->toDateString())->delete();
                $schedule->rosterPatterns()
                    ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $from->toDateString()))
                    ->update(['effective_until' => $from->subDay()->toDateString()]);
            }
        } else {
            $permanent = RosterPattern::query()
                ->where('employee_id', $employee->id)
                ->where(fn ($query) => $query->whereNull('work_schedule_id')
                    ->orWhereIn('work_schedule_id', WorkSchedule::query()->where('kind', WorkSchedule::PERMANENT)->select('id')));

            (clone $permanent)->whereDate('effective_from', '>=', $from->toDateString())->delete();
            (clone $permanent)
                ->where(fn ($query) => $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $from->toDateString()))
                ->update(['effective_until' => $from->subDay()->toDateString()]);
        }

        $working = $schedule->workingDays();

        foreach (array_keys(RosterPattern::WEEKDAYS) as $weekday) {
            $day = $working[$weekday] ?? null;

            RosterPattern::query()->create([
                'employee_id' => $employee->id,
                'work_schedule_id' => $schedule->id,
                'weekday' => $weekday,
                'shift_id' => $day !== null ? $this->shiftFor($day['starts_at'], $day['ends_at'])->id : null,
                'effective_from' => $from->toDateString(),
                'effective_until' => $last?->toDateString(),
                'works_public_holidays' => true,
                'break_starts_at' => $day['break_starts_at'] ?? null,
                'break_minutes' => $day['break_minutes'] ?? null,
            ]);
        }
    }

    /**
     * A new draft with the same days, to change a timetable from a date or reuse it for someone else.
     */
    public function copy(WorkSchedule $schedule, User $by, ?Employee $for = null): WorkSchedule
    {
        $this->authorize($by);

        return WorkSchedule::query()->create([
            'employee_id' => ($for ?? $schedule->employee)->id,
            'name' => 'Copy of '.$schedule->name,
            'kind' => $schedule->kind,
            'recurrence' => $schedule->recurrence,
            'recurrence_count' => $schedule->recurrence_count,
            'days' => $schedule->days,
            'notes' => $schedule->notes,
            'created_by' => $by->id,
        ]);
    }

    /**
     * The shift with these exact times, created the first time it is needed.
     */
    public function shiftFor(string $startsAt, string $endsAt): Shift
    {
        $start = substr($startsAt, 0, 5);
        $end = substr($endsAt, 0, 5);

        return Shift::query()->firstOrCreate(
            ['starts_at' => $start.':00', 'ends_at' => $end.':00', 'department_id' => null],
            ['name' => "{$start}–{$end}", 'is_active' => true],
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $days
     * @return list<array{weekday: int, starts_at: string, ends_at: string, break_starts_at: ?string, break_minutes: ?int}>
     */
    public function normaliseDays(array $days): array
    {
        $normalised = [];

        foreach ($days as $weekday => $day) {
            $weekday = (int) ($day['weekday'] ?? $weekday);

            if ($weekday < 1 || $weekday > 7 || blank($day['starts_at'] ?? null) || blank($day['ends_at'] ?? null)) {
                continue;
            }

            $start = substr((string) $day['starts_at'], 0, 5);
            $end = substr((string) $day['ends_at'], 0, 5);

            if ($start === $end) {
                throw new InvalidArgumentException('A working day must have different start and finish times.');
            }

            $normalised[] = [
                'weekday' => $weekday,
                'starts_at' => $start,
                'ends_at' => $end,
                'break_starts_at' => filled($day['break_starts_at'] ?? null) ? substr((string) $day['break_starts_at'], 0, 5) : null,
                'break_minutes' => filled($day['break_minutes'] ?? null) ? (int) $day['break_minutes'] : null,
            ];
        }

        usort($normalised, fn (array $a, array $b): int => $a['weekday'] <=> $b['weekday']);

        return $normalised;
    }

    private function authorize(User $by): void
    {
        if (! $by->is_active || ! $by->hasAnyRole([StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Administrator->value])) {
            throw new AuthorizationException('Only the owner, a manager or an administrator can publish timetables.');
        }
    }
}
