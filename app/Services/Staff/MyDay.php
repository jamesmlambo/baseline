<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkActivity;
use App\Services\Housekeeping\MyTasks;
use App\Services\Messaging\StaffMessages;
use App\Services\Workforce\WorkActivities;
use Carbon\CarbonImmutable;

/**
 * DASH-01, MP-02: a staff member's day at a glance: shift, verified clock-in, what they are doing, today's tasks
 * and unread messages. Used by the staff home card and the staff API.
 */
final class MyDay
{
    public function __construct(
        private readonly Roster $roster,
        private readonly WorkActivities $activities,
        private readonly MyTasks $tasks,
        private readonly StaffMessages $messages,
    ) {}

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Africa/Johannesburg');
    }

    public function employee(User $user): ?Employee
    {
        return $user->employee()->first();
    }

    public function rosterDay(User $user): ?RosterDay
    {
        $employee = $this->employee($user);

        return $employee !== null ? $this->roster->dayFor($employee, $this->today()) : null;
    }

    public function attendance(User $user): ?AttendanceDay
    {
        $employee = $this->employee($user);

        return $employee !== null
            ? AttendanceDay::query()->where('employee_id', $employee->id)->whereDate('work_date', $this->today()->toDateString())->first()
            : null;
    }

    public function activity(User $user): ?WorkActivity
    {
        $employee = $this->employee($user);

        return $employee !== null ? $this->activities->running($employee) : null;
    }

    /**
     * @return array{open: int, in_progress: int, done: int}
     */
    public function taskCounts(User $user): array
    {
        return $this->tasks->todayCounts($user);
    }

    public function unreadMessages(User $user): int
    {
        return $this->messages->unreadCount($user);
    }

    /**
     * The whole card as plain data, for the apps.
     *
     * @return array<string, mixed>
     */
    public function summary(User $user): array
    {
        $day = $this->rosterDay($user);
        $attendance = $this->attendance($user);
        $activity = $this->activity($user);

        return [
            'date' => $this->today()->toDateString(),
            'name' => $this->employee($user)?->displayName() ?? $user->name,
            'shift' => $day === null ? null : [
                'working' => $day->isWorking(),
                'label' => $day->isWorking() ? $day->shift->timesLabel() : $day->label(),
                'break' => $day->breakLabel(),
            ],
            'attendance' => $attendance === null ? null : [
                'status' => $attendance->status->label(),
                'first_in' => $attendance->first_in?->toIso8601String(),
            ],
            'doing_now' => $activity === null ? null : [
                'activity' => $activity->type->name,
                'paused' => $activity->status === 'paused',
            ],
            'tasks' => $this->taskCounts($user),
            'unread_messages' => $this->unreadMessages($user),
        ];
    }
}
