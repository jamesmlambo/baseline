<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Enums\StaffRole;
use App\Enums\TaskStatus;
use App\Models\ActivityType;
use App\Models\Employee;
use App\Models\Setting;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkActivity;
use App\Notifications\StaffAlert;
use App\Services\Housekeeping\TaskManager;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * WFM-15/17: "What I Am Doing". Staff record what they are working on themselves — no permission to
 * allocate work is needed or given. Everything is stored on the server with server times, so it survives
 * refreshes, closing the browser, logging out and switching phones.
 *
 * - One running activity per person (enforced by a database index, and checked in a locked transaction).
 * - Starting work that matches a task already assigned to the person (same type, same room or place)
 *   links to that task and starts it instead of creating duplicate work.
 * - Finishing an activity never skips a task's checklist, photo or verification: a linked task is only
 *   completed here when it has none of those; otherwise the person finishes it on the task itself.
 * - An activity is a record of work only. It never creates attendance or pay.
 */
class WorkActivities
{
    public function __construct(private readonly TaskManager $tasks) {}

    public function running(Employee $employee): ?WorkActivity
    {
        return WorkActivity::query()->running()->where('employee_id', $employee->id)->with(['type', 'room', 'task'])->first();
    }

    /**
     * @param  array{room_id?: ?int, location?: ?string, description?: ?string, task_id?: ?int}  $details
     */
    public function start(User $by, ActivityType $type, array $details = []): WorkActivity
    {
        $employee = $this->employeeFor($by);

        if (! $type->is_active) {
            throw new InvalidArgumentException('That activity is not available.');
        }

        $roomId = filled($details['room_id'] ?? null) ? (int) $details['room_id'] : null;
        $location = filled($details['location'] ?? null) ? trim((string) $details['location']) : null;
        $description = filled($details['description'] ?? null) ? mb_substr(trim((string) $details['description']), 0, 255) : null;

        match ($type->needs) {
            'room' => $roomId ?? throw new InvalidArgumentException('Choose the room.'),
            'location' => $location ?? throw new InvalidArgumentException('Choose where you are working.'),
            'description' => $description ?? throw new InvalidArgumentException('Say in a few words what you are doing.'),
            default => null,
        };

        $task = $this->matchingTask($by, $type, $roomId, $location, isset($details['task_id']) ? (int) $details['task_id'] : null);

        try {
            $activity = DB::transaction(function () use ($employee, $by, $type, $roomId, $location, $description, $task): WorkActivity {
                Employee::query()->whereKey($employee->id)->lockForUpdate()->first();

                if (WorkActivity::query()->running()->where('employee_id', $employee->id)->exists()) {
                    throw new InvalidArgumentException('Finish what you are doing first.');
                }

                return WorkActivity::query()->create([
                    'employee_id' => $employee->id,
                    'user_id' => $by->id,
                    'activity_type_id' => $type->id,
                    'room_id' => $roomId ?? $task?->room_id,
                    'location' => $location ?? $task?->location,
                    'description' => $description,
                    'task_id' => $task?->id,
                    'is_break' => $type->isBreak(),
                    'status' => WorkActivity::ACTIVE,
                    'started_at' => now(),
                ]);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() === '23505') {
                throw new InvalidArgumentException('Finish what you are doing first.');
            }

            throw $exception;
        }

        if ($task !== null && $task->status === TaskStatus::Open) {
            $this->tasks->start($task, $by);
        }

        return $activity->load(['type', 'room', 'task']);
    }

    /**
     * WFM-16: start work straight from one of the person's assigned tasks, under the activity type made for that kind
     * of task (or the "describe it" type), with the task's room, place or title filled in. Shared by the web and apps.
     */
    public function startFromTask(User $by, Task $task): WorkActivity
    {
        if ($task->assigned_to !== $by->id) {
            throw new InvalidArgumentException('That task is not one of your open tasks.');
        }

        $type = ActivityType::query()->active()->get()
            ->first(fn (ActivityType $type): bool => in_array($task->type->value, $type->task_types ?? [], true))
            ?? ActivityType::query()->active()->where('needs', 'description')->first()
            ?? throw new InvalidArgumentException('No activity type fits this task. Ask a manager to add one.');

        return $this->start($by, $type, [
            'task_id' => $task->id,
            'room_id' => $task->room_id,
            'location' => $task->location ?? ($type->needs === 'location' ? $task->title : null),
            'description' => $type->needs === 'description' ? $task->title : null,
        ]);
    }

    public function pause(User $by): WorkActivity
    {
        $activity = $this->mine($by);

        if ($activity->status !== WorkActivity::ACTIVE) {
            throw new InvalidArgumentException('This activity is already paused.');
        }

        $activity->forceFill(['status' => WorkActivity::PAUSED, 'paused_at' => now()])->save();

        return $activity;
    }

    public function resume(User $by): WorkActivity
    {
        $activity = $this->mine($by);

        if ($activity->status !== WorkActivity::PAUSED) {
            throw new InvalidArgumentException('This activity is not paused.');
        }

        $activity->forceFill([
            'status' => WorkActivity::ACTIVE,
            'paused_seconds' => $activity->paused_seconds + (int) $activity->paused_at->diffInSeconds(now()),
            'paused_at' => null,
        ])->save();

        return $activity;
    }

    /**
     * Finish the running activity. Returns a message when the linked task still needs its checklist,
     * photo or verification completed on the task itself.
     *
     * @return array{activity: WorkActivity, message: ?string}
     */
    public function finish(User $by, ?string $notes = null): array
    {
        $activity = $this->mine($by);
        $now = CarbonImmutable::now();

        if ($activity->status === WorkActivity::PAUSED) {
            $activity->paused_seconds += (int) $activity->paused_at->diffInSeconds($now);
            $activity->paused_at = null;
        }

        $activity->forceFill([
            'status' => WorkActivity::FINISHED,
            'finished_at' => $now,
            'duration_seconds' => max(0, (int) $activity->started_at->diffInSeconds($now) - $activity->paused_seconds),
            'notes' => filled($notes) ? trim((string) $notes) : null,
        ])->save();

        $message = null;
        $task = $activity->task;

        if ($task !== null && $task->status->isOpen()) {
            $needsMore = $task->checklistItems() !== []
                || ($task->definition?->requires_photo ?? false)
                || ($task->definition?->requires_verification ?? false)
                || $task->type->needsInspection();

            if ($needsMore) {
                $message = "Now finish \"{$task->title}\" in My tasks: tick its checklist".(($task->definition?->requires_photo ?? false) ? ' and add a photo' : '').'.';
            } else {
                $this->tasks->complete($task, $by, [], $activity->notes ?? 'Done (recorded on What I Am Doing).');
            }
        }

        return ['activity' => $activity, 'message' => $message];
    }

    /**
     * Activities left running longer than the setting are flagged once, and managers are told (WFM-15).
     */
    public function flagLongRunning(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $hours = (int) (Setting::get('activities.open_alert_hours') ?? 10);

        $long = WorkActivity::query()->running()->whereNull('flagged_at')
            ->where('started_at', '<', $now->subHours(max(1, $hours)))
            ->with(['employee', 'type'])
            ->get();

        foreach ($long as $activity) {
            $activity->forceFill(['flagged_at' => $now])->save();
        }

        if ($long->isNotEmpty()) {
            Notification::send(
                User::query()->role([StaffRole::Owner->value, StaffRole::Manager->value])->where('is_active', true)->get(),
                new StaffAlert(
                    'Activities still running',
                    $long->map(fn (WorkActivity $activity): string => "{$activity->employee->displayName()}: {$activity->type->name} since {$activity->started_at->setTimezone('Africa/Johannesburg')->format('D H:i')}")->implode('; ').'. Please check and correct.',
                    url('/admin/workforce-today'),
                ),
            );
        }

        return $long->count();
    }

    /**
     * An open task assigned to this person that matches the activity: the one they picked, or one of the
     * activity's task types in the same room or place (oldest due first).
     */
    private function matchingTask(User $by, ActivityType $type, ?int $roomId, ?string $location, ?int $taskId): ?Task
    {
        if ($taskId !== null) {
            $task = Task::query()->whereKey($taskId)->first();

            if ($task === null || $task->assigned_to !== $by->id || ! $task->status->isOpen()) {
                throw new InvalidArgumentException('That task is not one of your open tasks.');
            }

            return $task;
        }

        if ($type->isBreak() || ($type->task_types ?? []) === []) {
            return null;
        }

        return Task::query()
            ->where('assigned_to', $by->id)
            ->whereIn('status', TaskStatus::openCases())
            ->whereIn('type', $type->task_types)
            ->when($roomId !== null, fn ($query) => $query->where('room_id', $roomId))
            ->when($roomId === null && $location !== null, fn ($query) => $query->where('location', $location))
            ->when($roomId === null && $location === null, fn ($query) => $query->whereNull('room_id'))
            ->orderByRaw('due_at IS NULL, due_at')
            ->oldest('id')
            ->first();
    }

    private function mine(User $by): WorkActivity
    {
        return $this->running($this->employeeFor($by)) ?? throw new InvalidArgumentException('You are not recording anything at the moment.');
    }

    private function employeeFor(User $by): Employee
    {
        $employee = $by->employee()->first();

        if ($employee === null || ! $by->is_active) {
            throw new AuthorizationException('Only staff with an employee profile can record their work.');
        }

        return $employee;
    }
}
