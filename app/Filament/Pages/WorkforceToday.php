<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\RoomCleaningStatus;
use App\Enums\StaffRole;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Models\AttendanceDay;
use App\Models\Department;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Task;
use App\Models\WorkActivity;
use App\Services\Staff\Roster;
use App\Services\Staff\RosterDay;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * WFM-17: who is scheduled today, who has actually clocked in (verified attendance), what each person says
 * they are doing (recorded activity — shown separately, never treated as attendance), their open tasks,
 * rooms waiting for cleaning and unresolved maintenance. Someone with nothing recorded shows "No activity
 * recorded", never "idle". Refreshes every minute.
 */
class WorkforceToday extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Workforce today';

    protected static ?string $title = 'Workforce today';

    protected static ?string $slug = 'workforce-today';

    protected static ?int $navigationSort = 1;

    protected string $view = 'filament.pages.workforce-today';

    #[Url]
    public ?string $department = null;

    #[Url]
    public ?string $show = null;

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Administrator->value]) ?? false;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Africa/Johannesburg');
    }

    /**
     * @return array<int, string>
     */
    public function departments(): array
    {
        return Department::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return Collection<int, array{employee: Employee, roster: RosterDay, attendance: ?AttendanceDay, activity: ?WorkActivity, open_tasks: int, status: string}>
     */
    public function rows(): Collection
    {
        $today = $this->today();
        $roster = app(Roster::class);
        $employees = Employee::query()->active()->with('department')
            ->when($this->department, fn ($query) => $query->where('department_id', $this->department))
            ->orderBy('full_name')->get();
        $attendance = AttendanceDay::query()->whereIn('employee_id', $employees->pluck('id'))->whereDate('work_date', $today->toDateString())->get()->keyBy('employee_id');
        $activities = WorkActivity::query()->running()->whereIn('employee_id', $employees->pluck('id'))->with(['type', 'room', 'task'])->get()->keyBy('employee_id');
        $endOfToday = $today->endOfDay();
        $todaysTasks = Task::query()
            ->whereIn('assigned_to', $employees->pluck('user_id')->filter())
            ->where(fn ($query) => $query->where(fn ($open) => $open->open()->where(fn ($due) => $due->whereNull('due_at')->orWhere('due_at', '<=', $endOfToday)))
                ->orWhere('completed_at', '>=', $today->startOfDay()))
            ->orderByRaw('completed_at is not null, due_at is null, due_at')
            ->get(['id', 'title', 'status', 'assigned_to', 'already_done', 'due_at', 'completed_at'])
            ->groupBy('assigned_to');
        $openTasks = Task::query()->open()->whereIn('assigned_to', $employees->pluck('user_id')->filter())->selectRaw('assigned_to, count(*) as total')->groupBy('assigned_to')->pluck('total', 'assigned_to');

        return $employees->map(function (Employee $employee) use ($today, $roster, $attendance, $activities, $openTasks, $todaysTasks): array {
            $day = $roster->dayFor($employee, $today);
            $record = $attendance->get($employee->id);

            $status = match (true) {
                $record?->status->countsAsAttended() => 'present',
                $day->kind === 'leave' => 'leave',
                ! $day->isWorking() => 'off',
                $record?->status->value === 'absent' => 'absent',
                default => 'not_in_yet',
            };

            return [
                'employee' => $employee,
                'roster' => $day,
                'attendance' => $record,
                'activity' => $activities->get($employee->id),
                'open_tasks' => (int) ($employee->user_id !== null ? ($openTasks[$employee->user_id] ?? 0) : 0),
                'status' => $status,
                'today_tasks' => $employee->user_id !== null ? ($todaysTasks[$employee->user_id] ?? collect()) : collect(),
            ];
        })->when($this->show, fn (Collection $rows) => $rows->where('status', $this->show))->values();
    }

    /**
     * @return Collection<int, Room>
     */
    public function roomsAwaitingCleaning(): Collection
    {
        return Room::query()->where('is_active', true)->where('cleaning_status', RoomCleaningStatus::Dirty)->orderBy('name')->get();
    }

    /**
     * @return Collection<int, Task>
     */
    public function openMaintenance(): Collection
    {
        return Task::query()->open()
            ->whereIn('type', [TaskType::Maintenance, TaskType::Repairs, TaskType::MaintenanceInspection])
            ->whereIn('status', [TaskStatus::Open, TaskStatus::InProgress, TaskStatus::Blocked, TaskStatus::AwaitingMaterials])
            ->with(['room', 'assignee'])->orderByRaw('due_at is null, due_at')->limit(15)->get();
    }

    /**
     * @return array{open: int, done_today: int}
     */
    public function taskCounts(): array
    {
        return [
            'open' => Task::query()->open()->count(),
            'done_today' => Task::query()->where('status', TaskStatus::Done)->where('completed_at', '>=', $this->today()->startOfDay())->count(),
        ];
    }
}
