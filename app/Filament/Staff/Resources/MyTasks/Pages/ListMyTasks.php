<?php

declare(strict_types=1);

namespace App\Filament\Staff\Resources\MyTasks\Pages;

use App\Enums\TaskStatus;
use App\Filament\Actions\HousekeepingActions;
use App\Filament\Actions\PaymentActions;
use App\Filament\Staff\Resources\MyTasks\MyTaskResource;
use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Task;
use App\Services\Housekeeping\TaskManager;
use App\Services\Staff\Roster;
use App\Services\Workforce\DutyScheduler;
use App\Services\Workforce\RoomResponsibilities;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use Throwable;

/**
 * WFM-21: a worker's tasks in three tabs (Today, Coming up, Done) with their recurring duties listed
 * above. Opening the page makes today's tasks for their duties at once, so the work is there even if the
 * 05:00 run has not happened yet.
 */
class ListMyTasks extends ListRecords
{
    protected static string $resource = MyTaskResource::class;

    /** @var Collection<int, array{duty: DutyAssignment, schedule: string, next: list<string>, room_responsibility: bool, task: ?Task}>|null */
    private ?Collection $duties = null;

    public function mount(): void
    {
        $this->makeTodaysDutyTasks();

        parent::mount();
    }

    protected function getHeaderActions(): array
    {
        return [HousekeepingActions::reportFault()];
    }

    public function getDefaultActiveTab(): string|int|null
    {
        return 'today';
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $endOfToday = CarbonImmutable::today('Africa/Johannesburg')->endOfDay();
        $open = array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::openCases());
        $mine = fn (): Builder => Task::query()->where('assigned_to', auth()->id());

        $today = fn (Builder $query): Builder => $query->whereIn('status', $open)
            ->where(fn (Builder $due) => $due->whereNull('due_at')->orWhere('due_at', '<=', $endOfToday));
        $comingUp = fn (Builder $query): Builder => $query->whereIn('status', $open)->where('due_at', '>', $endOfToday);
        $finished = fn (Builder $query): Builder => $query->whereIn('status', [TaskStatus::Done->value, TaskStatus::Cancelled->value])
            ->latest('updated_at');

        return [
            'today' => Tab::make('Today')->icon('heroicon-o-sun')
                ->badge(fn (): int => $today($mine())->count())
                ->modifyQueryUsing($today),
            'upcoming' => Tab::make('Coming up')->icon('heroicon-o-calendar-days')
                ->badge(fn (): int => $comingUp($mine())->count())
                ->modifyQueryUsing($comingUp),
            'done' => Tab::make('Done')->icon('heroicon-o-check-circle')
                ->modifyQueryUsing($finished),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('filament.staff.my-tasks.recurring-duties')
                ->visible(fn (): bool => $this->recurringDuties()->isNotEmpty()),
            ...parent::content($schema)->getComponents(),
        ]);
    }

    /**
     * The duties this worker holds today or later, with the next few days each one falls on.
     *
     * @return Collection<int, array{duty: DutyAssignment, schedule: string, next: list<string>, room_responsibility: bool, task: ?Task}>
     */
    public function recurringDuties(): Collection
    {
        if ($this->duties !== null) {
            return $this->duties;
        }

        $employee = $this->employee();

        if ($employee === null) {
            return $this->duties = collect();
        }

        $today = CarbonImmutable::today('Africa/Johannesburg');
        $working = [];

        return $this->duties = DutyAssignment::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today->toDateString()))
            ->where(fn (Builder $query) => $query->where('employee_id', $employee->id)
                ->orWhereHas('transfers', fn (Builder $transfer) => $transfer->where('employee_id', $employee->id)
                    ->where(fn (Builder $open) => $open->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today->toDateString()))))
            ->with(['definition', 'room', 'employee'])
            ->orderBy('time_of_day')
            ->get()
            ->map(function (DutyAssignment $duty) use ($employee, $today, &$working): ?array {
                $next = [];

                for ($day = 0; $day < 14 && count($next) < 3; $day++) {
                    $date = $today->addDays($day);

                    if (! $duty->fallsOn($date) || ! ($duty->holderOn($date)?->is($employee) ?? false)) {
                        continue;
                    }

                    $working[$date->toDateString()] ??= app(Roster::class)->dayFor($employee, $date)->isWorking();

                    if ($duty->frequency === 'once' || $working[$date->toDateString()]) {
                        $next[] = $day === 0 ? 'Today' : ($day === 1 ? 'Tomorrow' : $date->format('D j M'));
                    }
                }

                $roomResponsibility = $duty->room_id !== null && in_array($duty->definition->task_type->value, RoomResponsibilities::cleaningTypes(), true);
                $task = $this->todaysTaskFor($duty, $roomResponsibility, $today);

                return $next === [] && $task === null ? null : [
                    'duty' => $duty,
                    'schedule' => $duty->scheduleLabel(),
                    'next' => $next,
                    'room_responsibility' => $roomResponsibility,
                    'task' => $task,
                ];
            })
            ->filter()
            ->values();
    }

    /**
     * WFM-23: today's task for a duty, if this worker has one: the task the duty made today, or for a room
     * they look after, today's cleaning task for that room.
     */
    private function todaysTaskFor(DutyAssignment $duty, bool $roomResponsibility, CarbonImmutable $today): ?Task
    {
        $mine = Task::query()->where('assigned_to', auth()->id());

        if (! $roomResponsibility) {
            return $mine->where('idempotency_key', "duty:{$duty->id}:{$today->toDateString()}")->first();
        }

        return $mine->where('room_id', $duty->room_id)
            ->whereIn('type', RoomResponsibilities::cleaningTypes())
            ->where(fn (Builder $query) => $query->whereIn('status', array_map(fn (TaskStatus $status): string => $status->value, TaskStatus::openCases()))
                ->orWhere('completed_at', '>=', $today->startOfDay()))
            ->latest('id')
            ->first();
    }

    /**
     * WFM-23: one-tap buttons on today's task of each recurring duty, in the "My recurring duties" panel.
     */
    public function dutyStartAction(): Action
    {
        return HousekeepingActions::start()->name('dutyStart')->record(fn (array $arguments): Task => $this->dutyTask($arguments))->after(fn () => $this->duties = null);
    }

    public function dutyFinishAction(): Action
    {
        return HousekeepingActions::complete()->name('dutyFinish')->label('Finished')->record(fn (array $arguments): Task => $this->dutyTask($arguments))->after(fn () => $this->duties = null);
    }

    public function dutyAlreadyDoneAction(): Action
    {
        return MyTaskResource::alreadyDoneAction('dutyAlreadyDone')->record(fn (array $arguments): Task => $this->dutyTask($arguments))->after(fn () => $this->duties = null);
    }

    public function dutyStatusAction(): Action
    {
        return MyTaskResource::progressAction('dutyStatus')->record(fn (array $arguments): Task => $this->dutyTask($arguments))->after(fn () => $this->duties = null);
    }

    /**
     * WFM-23: for a room the worker looks after with no cleaning task yet today — start cleaning it now, or
     * say it is already clean. Either makes today's cleaning task for the room first.
     */
    public function roomStartAction(): Action
    {
        return Action::make('roomStart')
            ->label('Start cleaning')
            ->icon('heroicon-o-play')
            ->color('info')
            ->action(fn (array $arguments) => PaymentActions::run(function () use ($arguments): void {
                $task = $this->roomTask($arguments);
                app(TaskManager::class)->start($task, auth()->user());
            }, 'Started'))
            ->after(fn () => $this->duties = null);
    }

    public function roomAlreadyCleanAction(): Action
    {
        return Action::make('roomAlreadyClean')
            ->label('Room already clean')
            ->icon('heroicon-o-check-badge')
            ->color('gray')
            ->modalHeading('Room already clean?')
            ->modalDescription('Marks today\'s cleaning finished without the checklist. Your manager sees it was already clean, and the room still goes to inspection.')
            ->modalSubmitActionLabel('Yes, it was already clean')
            ->schema([Textarea::make('note')->label('Note (optional)')->rows(2)->maxLength(1000)])
            ->action(fn (array $arguments, array $data) => PaymentActions::run(function () use ($arguments, $data): void {
                $task = $this->roomTask($arguments);
                app(TaskManager::class)->markAlreadyDone($task, auth()->user(), $data['note'] ?? null);
            }, 'Marked as already clean'))
            ->after(fn () => $this->duties = null);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function roomTask(array $arguments): Task
    {
        $employee = $this->employee() ?? throw new InvalidArgumentException('Your login has no employee profile.');

        return app(DutyScheduler::class)->roomTaskNow(
            DutyAssignment::query()->findOrFail($arguments['duty'] ?? null),
            $employee,
            CarbonImmutable::today('Africa/Johannesburg'),
        );
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function dutyTask(array $arguments): Task
    {
        return Task::query()->where('assigned_to', auth()->id())->findOrFail($arguments['task'] ?? null);
    }

    private function employee(): ?Employee
    {
        return auth()->user()?->employee()->first();
    }

    private function makeTodaysDutyTasks(): void
    {
        $employee = $this->employee();

        if ($employee === null) {
            return;
        }

        try {
            app(DutyScheduler::class)->generateForEmployee($employee, CarbonImmutable::today('Africa/Johannesburg'));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
