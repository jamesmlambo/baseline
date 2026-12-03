<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Task;
use App\Services\Housekeeping\TaskManager;
use App\Services\Staff\Roster;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * WFM-11: turns recurring duties into the day's tasks. Run daily (and safe to run again: each duty makes
 * at most one task per date, keyed "duty:{id}:{date}"). Changing a duty never touches tasks already made.
 *
 * - "Every working day" duties only fall on the holder's rostered working days.
 * - "This day only" duties go to the named person on that day, scheduled or not, and their task is made
 *   as soon as the duty is saved (generateForDuty with the duty's day), so it shows in My tasks at once.
 * - When the holder is off, on leave or on a public holiday for another frequency, the duty's
 *   "when off" choice applies: skip, leave unassigned for management, give to the named replacement,
 *   or move to the holder's next working day (within two weeks). Nobody is ever picked as a replacement
 *   unless management named them.
 * - Room-cleaning responsibilities (a room-cleaning definition on a room) make no daily tasks: they decide
 *   who gets the room's cleans when those are needed (RoomResponsibilities).
 */
class DutyScheduler
{
    public function __construct(
        private readonly Roster $roster,
        private readonly TaskManager $tasks,
    ) {}

    /**
     * @return list<Task> tasks created for the date (existing ones are not repeated)
     */
    public function generateFor(CarbonImmutable $date): array
    {
        $date = CarbonImmutable::parse($date->toDateString(), 'Africa/Johannesburg');
        $created = [];

        $duties = DutyAssignment::query()
            ->where('is_active', true)
            ->whereDate('starts_on', '<=', $date->toDateString())
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date->subDays(14)->toDateString()))
            ->with(['definition', 'room.accommodationType', 'employee', 'replacement'])
            ->get();

        foreach ($duties as $duty) {
            array_push($created, ...$this->generateForDuty($duty, $date));
        }

        return $created;
    }

    /**
     * The duties this person holds on a date (their own, and ones handed over to them).
     *
     * @return Collection<int, DutyAssignment>
     */
    public function dutiesHeldBy(Employee $employee, CarbonImmutable $date): Collection
    {
        return DutyAssignment::query()
            ->activeOn($date)
            ->where(fn ($query) => $query->where('employee_id', $employee->id)
                ->orWhereHas('transfers', fn ($transfer) => $transfer->where('employee_id', $employee->id)))
            ->with(['definition', 'room.accommodationType', 'employee', 'replacement'])
            ->orderBy('time_of_day')
            ->get()
            ->filter(fn (DutyAssignment $duty): bool => $duty->holderOn($date)?->is($employee) ?? false)
            ->values();
    }

    /**
     * Make today's tasks for one person's duties if the morning run has not (yet) made them. Used when the
     * person opens My tasks or What I Am Doing, so their recurring work is always there. Never makes a task
     * twice and never touches other people's duties.
     *
     * @return list<Task>
     */
    public function generateForEmployee(Employee $employee, CarbonImmutable $date): array
    {
        $created = [];

        foreach ($this->dutiesHeldBy($employee, $date) as $duty) {
            array_push($created, ...$this->generateForDuty($duty, $date));
        }

        return $created;
    }

    /**
     * Today's task(s) for one duty: used by the daily run, and straight after a duty is added or changed
     * so a duty for today (e.g. "This day only") does not wait for tomorrow's run. Never makes a task twice.
     *
     * @return list<Task>
     */
    public function generateForDuty(DutyAssignment $duty, CarbonImmutable $date): array
    {
        $date = CarbonImmutable::parse($date->toDateString(), 'Africa/Johannesburg');
        $created = [];
        $duty->loadMissing(['definition', 'room.accommodationType', 'employee', 'replacement']);

        if (! $duty->is_active || ! $duty->definition->is_active || $this->isRoomResponsibility($duty)) {
            return [];
        }

        foreach ($this->occurrencesLandingOn($duty, $date) as [$dueDate, $assignee, $note]) {
            $task = $this->tasks->createOnce("duty:{$duty->id}:{$dueDate->toDateString()}", $duty->definition->task_type, Task::SOURCE_DUTY, array_filter([
                'title' => $duty->label(),
                'room_id' => $duty->room_id,
                'location' => $duty->location,
                'assigned_to' => $assignee?->user_id,
                'priority' => $duty->priority ?? $duty->definition->default_priority,
                'due_at' => $duty->time_of_day !== null ? CarbonImmutable::parse($date->toDateString().' '.$duty->time_of_day, 'Africa/Johannesburg') : ($duty->frequency === 'once' ? $date->endOfDay()->startOfMinute() : null),
                'checklist' => $duty->definition->checklistItems($duty->room),
                'estimated_minutes' => $duty->definition->estimated_minutes,
                'notes' => trim(implode("\n", array_filter([$duty->definition->instructions, $duty->notes, $note]))) ?: null,
                'task_definition_id' => $duty->definition->id,
                'duty_assignment_id' => $duty->id,
            ], fn (mixed $value): bool => $value !== null && $value !== []) + ['assigned_to' => $assignee?->user_id]);

            if ($task->wasRecentlyCreated) {
                $created[] = $task;
            }
        }

        return $created;
    }

    /**
     * The occurrences of a duty whose task lands on this date: its own occurrence today, and any earlier
     * occurrence moved forward to today because the holder was off ("next working day").
     *
     * @return list<array{0: CarbonImmutable, 1: ?Employee, 2: ?string}> [occurrence date, assignee, note]
     */
    public function occurrencesLandingOn(DutyAssignment $duty, CarbonImmutable $date): array
    {
        $landing = [];

        for ($back = 0; $back <= 14; $back++) {
            $occurrence = $date->subDays($back);

            if (! $duty->fallsOn($occurrence)) {
                continue;
            }

            $holder = $duty->holderOn($occurrence);
            $working = $holder !== null && $this->roster->dayFor($holder, $occurrence)->isWorking();

            // A one-day duty is a direct allocation by management: it goes to the named person even on a day
            // they are not scheduled (the form warned when it was given, WFM-09), with a note on the task.
            if ($duty->frequency === 'once') {
                if ($back === 0) {
                    $landing[] = [$occurrence, $holder, $working || $holder === null ? null : "{$holder->displayName()} is not scheduled on {$occurrence->format('D j M')}; given as allocated."];
                }

                continue;
            }

            if ($duty->frequency === 'working_days') {
                if ($back === 0 && $working) {
                    $landing[] = [$occurrence, $holder, null];
                }

                continue;
            }

            if ($working) {
                if ($back === 0) {
                    $landing[] = [$occurrence, $holder, null];
                }

                continue;
            }

            $offNote = ($holder?->displayName() ?? 'The usual person')." is off on {$occurrence->format('D j M')}.";

            match ($duty->when_off) {
                'skip' => null,
                'unassigned' => $back === 0 ? $landing[] = [$occurrence, null, $offNote.' Please assign someone.'] : null,
                'replacement' => $back === 0 ? $landing[] = [$occurrence, $duty->replacement, $offNote.' Given to the named replacement.'] : null,
                'next_working_day' => $holder !== null && $this->nextWorkingDay($holder, $occurrence)?->isSameDay($date)
                    ? $landing[] = [$occurrence, $holder, "Moved from {$occurrence->format('D j M')} (day off)."]
                    : null,
                default => null,
            };
        }

        return $landing;
    }

    private function nextWorkingDay(Employee $employee, CarbonImmutable $after): ?CarbonImmutable
    {
        for ($offset = 1; $offset <= 14; $offset++) {
            $day = $after->addDays($offset);

            if ($this->roster->dayFor($employee, $day)->isWorking()) {
                return $day;
            }
        }

        return null;
    }

    /**
     * WFM-23: today's cleaning task for a room this person looks after, made when they tap Start cleaning or
     * Room already clean and no cleaning task for the room exists yet. Only the holder can make it, only on a
     * day the duty falls on, and only once a day.
     */
    public function roomTaskNow(DutyAssignment $duty, Employee $employee, CarbonImmutable $date): Task
    {
        $date = CarbonImmutable::parse($date->toDateString(), 'Africa/Johannesburg');
        $duty->loadMissing(['definition', 'room.accommodationType', 'employee', 'replacement']);

        if (! $this->isRoomResponsibility($duty) || ! $duty->is_active || ! ($duty->holderOn($date)?->is($employee) ?? false)) {
            throw new InvalidArgumentException('This room is not yours to look after today.');
        }

        if (! $duty->fallsOn($date)) {
            throw new InvalidArgumentException('This room is not on your list today.');
        }

        return $this->tasks->createOnce("duty:{$duty->id}:{$date->toDateString()}", $duty->definition->task_type, Task::SOURCE_DUTY, array_filter([
            'title' => $duty->label(),
            'room_id' => $duty->room_id,
            'assigned_to' => $employee->user_id,
            'priority' => $duty->priority ?? $duty->definition->default_priority,
            'checklist' => $duty->definition->checklistItems($duty->room),
            'estimated_minutes' => $duty->definition->estimated_minutes,
            'notes' => trim(implode("\n", array_filter([$duty->definition->instructions, $duty->notes]))) ?: null,
            'task_definition_id' => $duty->definition->id,
            'duty_assignment_id' => $duty->id,
        ], fn (mixed $value): bool => $value !== null && $value !== []));
    }

    private function isRoomResponsibility(DutyAssignment $duty): bool
    {
        return $duty->room_id !== null && in_array($duty->definition->task_type->value, RoomResponsibilities::cleaningTypes(), true);
    }
}
