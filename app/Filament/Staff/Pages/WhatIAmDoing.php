<?php

declare(strict_types=1);

namespace App\Filament\Staff\Pages;

use App\Enums\TaskStatus;
use App\Models\ActivityType;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Task;
use App\Models\WorkActivity;
use App\Services\Staff\Attendance\AttendanceSummary;
use App\Services\Staff\Roster;
use App\Services\Staff\RosterDay;
use App\Services\Workforce\DutyScheduler;
use App\Services\Workforce\RoomResponsibilities;
use App\Services\Workforce\WorkActivities;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Throwable;

/**
 * WFM-15/16: the staff home screen, made for a phone. Today's shift, lunch and attendance; the activity
 * running now (with Pause, Resume and Finish); big buttons to start the next one; today's tasks; and this
 * month's attendance. Everything is saved on the server as it happens, so a refresh, a closed browser or
 * another phone shows the same thing.
 */
class WhatIAmDoing extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPlayCircle;

    protected static ?string $navigationLabel = 'What I Am Doing';

    protected static ?string $title = 'What I Am Doing';

    protected static ?string $slug = 'what-i-am-doing';

    protected static ?int $navigationSort = -10;

    protected string $view = 'filament.staff.pages.what-i-am-doing';

    public ?int $typeId = null;

    public ?int $roomId = null;

    public ?string $location = null;

    public ?string $description = null;

    public ?int $taskId = null;

    public ?string $notes = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->employee()->exists() ?? false;
    }

    /**
     * WFM-21: make today's tasks for this person's recurring duties as soon as they open the screen.
     */
    public function mount(): void
    {
        try {
            app(DutyScheduler::class)->generateForEmployee($this->employee(), $this->today());
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public function employee(): Employee
    {
        return auth()->user()->employee()->firstOrFail();
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Africa/Johannesburg');
    }

    public function running(): ?WorkActivity
    {
        return app(WorkActivities::class)->running($this->employee());
    }

    /**
     * @return Collection<int, ActivityType>
     */
    public function activityTypes(): Collection
    {
        return ActivityType::query()->active()->get();
    }

    public function selectedType(): ?ActivityType
    {
        return $this->typeId !== null ? ActivityType::query()->active()->find($this->typeId) : null;
    }

    /**
     * Rooms the person looks after today (shown first), then every other room.
     *
     * @return array{mine: Collection<int, Room>, others: Collection<int, Room>}
     */
    public function rooms(): array
    {
        $mine = app(RoomResponsibilities::class)->roomsFor($this->employee(), $this->today());
        $others = Room::query()->where('is_active', true)->whereNotIn('id', $mine->pluck('id'))->orderBy('name')->get();

        return ['mine' => $mine->sortBy('name')->values(), 'others' => $others];
    }

    /**
     * Places used before for pressure washing and other location work, to pick without typing.
     *
     * @return list<string>
     */
    public function knownLocations(): array
    {
        return Task::query()->whereNotNull('location')->distinct()->orderBy('location')->limit(30)->pluck('location')
            ->merge(WorkActivity::query()->whereNotNull('location')->distinct()->limit(30)->pluck('location'))
            ->unique()->sort()->values()->all();
    }

    /**
     * @return Collection<int, Task>
     */
    public function todaysTasks(): Collection
    {
        $endOfToday = $this->today()->endOfDay();

        return Task::query()
            ->where('assigned_to', auth()->id())
            ->whereIn('status', TaskStatus::openCases())
            ->where(fn ($query) => $query->whereNull('due_at')->orWhere('due_at', '<=', $endOfToday))
            ->with('room')
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderByRaw('due_at is null, due_at')
            ->limit(30)
            ->get();
    }

    public function rosterDay(): RosterDay
    {
        return app(Roster::class)->dayFor($this->employee(), $this->today());
    }

    public function attendanceToday(): ?AttendanceDay
    {
        return AttendanceDay::query()->where('employee_id', $this->employee()->id)->whereDate('work_date', $this->today()->toDateString())->first();
    }

    /**
     * @return array<string, int|string>
     */
    public function monthSummary(): array
    {
        return app(AttendanceSummary::class)->forEmployee($this->employee(), $this->today()->startOfMonth(), $this->today()->endOfMonth()->startOfDay());
    }

    public function choose(int $typeId): void
    {
        $this->typeId = $typeId;
        $this->reset(['roomId', 'location', 'description', 'taskId']);
    }

    public function chooseRoom(int $roomId): void
    {
        $this->roomId = $roomId;
    }

    public function cancelChoice(): void
    {
        $this->reset(['typeId', 'roomId', 'location', 'description', 'taskId']);
    }

    public function start(): void
    {
        $type = $this->selectedType();

        if ($type === null) {
            return;
        }

        $this->attempt(fn () => app(WorkActivities::class)->start(auth()->user(), $type, [
            'room_id' => $this->roomId,
            'location' => $this->location,
            'description' => $this->description,
            'task_id' => $this->taskId,
        ]), 'Started');

        $this->cancelChoice();
    }

    /**
     * Start work straight from an assigned task.
     */
    public function startTask(int $taskId): void
    {
        $task = Task::query()->whereKey($taskId)->where('assigned_to', auth()->id())->first();

        if ($task === null) {
            return;
        }

        $type = ActivityType::query()->active()->get()
            ->first(fn (ActivityType $type): bool => in_array($task->type->value, $type->task_types ?? [], true))
            ?? ActivityType::query()->active()->where('needs', 'description')->first();

        if ($type === null) {
            Notification::make()->title('No activity type fits this task. Ask a manager to add one.')->warning()->send();

            return;
        }

        $this->attempt(fn () => app(WorkActivities::class)->start(auth()->user(), $type, [
            'task_id' => $task->id,
            'room_id' => $task->room_id,
            'location' => $task->location ?? ($type->needs === 'location' ? $task->title : null),
            'description' => $type->needs === 'description' ? $task->title : null,
        ]), 'Started');
    }

    public function pause(): void
    {
        $this->attempt(fn () => app(WorkActivities::class)->pause(auth()->user()), 'Paused');
    }

    public function resume(): void
    {
        $this->attempt(fn () => app(WorkActivities::class)->resume(auth()->user()), 'Carrying on');
    }

    public function finish(): void
    {
        try {
            $result = app(WorkActivities::class)->finish(auth()->user(), $this->notes);
        } catch (Throwable $exception) {
            Notification::make()->title($exception->getMessage())->danger()->send();

            return;
        }

        $this->notes = null;
        $notification = Notification::make()->title('Finished: '.WorkActivity::durationLabel($result['activity']->duration_seconds))->success();

        if ($result['message'] !== null) {
            $notification->body($result['message'])->warning();
        }

        $notification->send();
    }

    private function attempt(callable $callback, string $success): void
    {
        try {
            $callback();
            Notification::make()->title($success)->success()->send();
        } catch (Throwable $exception) {
            if (! $exception instanceof \InvalidArgumentException && ! $exception instanceof AuthorizationException) {
                throw $exception;
            }

            Notification::make()->title($exception->getMessage())->danger()->send();
        }
    }
}
