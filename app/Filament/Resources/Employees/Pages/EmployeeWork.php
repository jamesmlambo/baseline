<?php

declare(strict_types=1);

namespace App\Filament\Resources\Employees\Pages;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Actions\HousekeepingActions;
use App\Filament\Actions\PaymentActions;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Tasks\TaskResource;
use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Task;
use App\Models\User;
use App\Models\WorkActivity;
use App\Services\Housekeeping\TaskManager;
use App\Services\Staff\Roster;
use App\Services\Staff\RosterDay;
use App\Services\Workforce\RoomResponsibilities;
use App\Services\Workforce\WorkActivities;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * WFM-20 (client request, 2 Dec 2026): everything about one person's work in one place, for management.
 * What they are doing now (recorded activity, today's shift, tasks under way), what is coming up (tasks
 * due later and their recurring duties for the next two weeks) and what they have done (finished and
 * cancelled tasks, recorded activities). Open tasks can be edited, reassigned or cancelled here; finished
 * work is history, so it is only commented on, never rewritten.
 *
 * @property Employee $record
 */
class EmployeeWork extends Page implements HasTable
{
    use InteractsWithRecord;
    use InteractsWithTable;

    public const NOW = 'now';

    public const UPCOMING = 'upcoming';

    public const HISTORY = 'history';

    protected static string $resource = EmployeeResource::class;

    protected string $view = 'filament.employees.employee-work';

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(auth()->user()->can('view', $this->record), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return 'Work — '.$this->record->displayName();
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Africa/Johannesburg');
    }

    public function rosterToday(): RosterDay
    {
        return app(Roster::class)->dayFor($this->record, $this->today());
    }

    public function runningActivity(): ?WorkActivity
    {
        return app(WorkActivities::class)->running($this->record);
    }

    /**
     * @return Collection<int, Room>
     */
    public function roomsToday(): Collection
    {
        return app(RoomResponsibilities::class)->roomsFor($this->record, $this->today())->sortBy('name')->values();
    }

    /**
     * Recurring duties this person holds over the next 14 days (after hand-overs), on days they work.
     *
     * @return list<array{date: CarbonImmutable, label: string, time: ?string, duty_id: int}>
     */
    public function upcomingDuties(int $days = 14): array
    {
        $roster = app(Roster::class);
        $working = [];
        $upcoming = [];

        $duties = DutyAssignment::query()
            ->where('is_active', true)
            ->where(fn (Builder $query) => $query->where('employee_id', $this->record->id)
                ->orWhereHas('transfers', fn (Builder $transfer) => $transfer->where('employee_id', $this->record->id)))
            ->whereHas('definition', fn (Builder $query) => $query->where('is_active', true)->whereNotIn('task_type', RoomResponsibilities::cleaningTypes()))
            ->with(['definition', 'room', 'employee'])
            ->get();

        for ($offset = 0; $offset < $days; $offset++) {
            $date = $this->today()->addDays($offset);

            foreach ($duties as $duty) {
                if (! $duty->fallsOn($date) || ! ($duty->holderOn($date)?->is($this->record) ?? false)) {
                    continue;
                }

                $working[$date->toDateString()] ??= $roster->dayFor($this->record, $date)->isWorking();

                if (! $working[$date->toDateString()]) {
                    continue;
                }

                $upcoming[] = ['date' => $date, 'label' => $duty->label(), 'time' => $duty->time_of_day !== null ? substr((string) $duty->time_of_day, 0, 5) : null, 'duty_id' => $duty->id];
            }
        }

        return $upcoming;
    }

    /**
     * @return Collection<int, WorkActivity>
     */
    public function recentActivities(): Collection
    {
        return WorkActivity::query()->where('employee_id', $this->record->id)
            ->where('status', WorkActivity::FINISHED)
            ->with(['type', 'room'])
            ->latest('started_at')
            ->limit(20)
            ->get();
    }

    public function table(Table $table): Table
    {
        $userId = $this->record->user_id;
        $endOfToday = $this->today()->endOfDay();

        return $table
            ->query(fn (): Builder => Task::query()
                ->where(fn (Builder $query) => $query->where('assigned_to', $userId ?? 0)->orWhere('completed_by', $userId ?? 0))
                ->with(['room', 'asset']))
            ->emptyStateHeading($userId === null ? 'No login yet' : 'No tasks here')
            ->emptyStateDescription($userId === null ? 'Tasks are given to a login. Use "Invite to sign in" on the Employees list first.' : null)
            ->columns([
                TextColumn::make('title')->wrap()->weight('bold')
                    ->description(fn (Task $record): string => $record->type->label().' · '.$record->locationLabel().($record->already_done ? ' · Found already done' : '')),
                TextColumn::make('status')->badge()->formatStateUsing(fn (TaskStatus $state): string => $state->label())->color(fn (TaskStatus $state): string => $state->color()),
                TextColumn::make('priority')->badge()->formatStateUsing(fn (TaskPriority $state): string => $state->label())->color(fn (TaskPriority $state): string => $state->color()),
                TextColumn::make('due_at')->label('Due')->dateTime('D j M H:i', 'Africa/Johannesburg')->sortable()->placeholder('—'),
                TextColumn::make('completed_at')->label('Finished')->dateTime('D j M H:i', 'Africa/Johannesburg')->sortable()->placeholder('—'),
            ])
            ->defaultSort('due_at')
            ->filters([
                SelectFilter::make('period')
                    ->label('Show')
                    ->options([self::NOW => 'Now and overdue', self::UPCOMING => 'Coming up', self::HISTORY => 'Done and cancelled'])
                    ->default(self::NOW)
                    ->selectablePlaceholder(false)
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? self::NOW) {
                        self::UPCOMING => $query->whereIn('status', TaskStatus::openCases())->where('due_at', '>', $endOfToday),
                        self::HISTORY => $query->whereIn('status', [TaskStatus::Done, TaskStatus::Cancelled])->reorder('completed_at', 'desc')->orderByDesc('updated_at'),
                        default => $query->whereIn('status', TaskStatus::openCases())->where(fn (Builder $inner) => $inner->whereNull('due_at')->orWhere('due_at', '<=', $endOfToday)),
                    }),
            ])
            ->recordActions([
                Action::make('edit')
                    ->label('Edit')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (Task $record): bool => $record->status->isOpen())
                    ->authorize(fn (Task $record): bool => auth()->user()->can('assign', $record))
                    ->fillForm(fn (Task $record): array => [
                        'title' => $record->title,
                        'priority' => $record->priority->value,
                        'due_at' => $record->due_at?->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i:s'),
                        'notes' => $record->notes,
                        'checklist' => array_column($record->checklistItems(), 'label'),
                    ])
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255),
                        Select::make('priority')->options(TaskPriority::options())->required(),
                        DateTimePicker::make('due_at')->label('Due')->seconds(false)->timezone('Africa/Johannesburg'),
                        TagsInput::make('checklist')->placeholder('Add an item and press Enter'),
                        Textarea::make('notes')->rows(3)->maxLength(2000),
                    ])
                    ->action(fn (Task $record, array $data) => PaymentActions::run(fn () => app(TaskManager::class)->edit($record, $data, auth()->user()), 'Task updated')),
                Action::make('reassign')
                    ->label('Reassign')
                    ->icon('heroicon-o-user-plus')
                    ->visible(fn (Task $record): bool => $record->status->isOpen())
                    ->authorize(fn (Task $record): bool => auth()->user()->can('assign', $record))
                    ->schema(fn (Task $record): array => [
                        Select::make('assigned_to')->label('Give to')->options(HousekeepingActions::assigneeOptions($record->type))->searchable()->placeholder('Nobody (unassign)')
                            ->live()
                            ->helperText(fn (Get $get): ?string => app(Roster::class)->availabilityNote(
                                filled($get('assigned_to')) ? (int) $get('assigned_to') : null,
                                $record->due_at !== null ? CarbonImmutable::parse($record->due_at)->setTimezone('Africa/Johannesburg') : $this->today(),
                            )),
                    ])
                    ->fillForm(fn (Task $record): array => ['assigned_to' => $record->assigned_to])
                    ->action(fn (Task $record, array $data) => PaymentActions::run(
                        fn () => app(TaskManager::class)->assign($record, filled($data['assigned_to'] ?? null) ? User::query()->find($data['assigned_to']) : null, auth()->user()),
                        'Task reassigned',
                    )),
                Action::make('details')
                    ->label('Details')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->schema(fn (Schema $schema): Schema => TaskResource::infolist($schema)),
                Action::make('note')
                    ->label('Add note')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->color('gray')
                    ->visible(fn (Task $record): bool => ! $record->status->isOpen())
                    ->authorize(fn (): bool => auth()->user()->can('update', $this->record))
                    ->schema([Textarea::make('note')->required()->rows(2)->maxLength(1000)])
                    ->action(fn (Task $record, array $data) => PaymentActions::run(fn () => app(TaskManager::class)->addNote($record, $data['note'], auth()->user()), 'Note added')),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon('heroicon-o-x-mark')
                    ->color('gray')
                    ->visible(fn (Task $record): bool => $record->status->isOpen())
                    ->authorize(fn (Task $record): bool => auth()->user()->can('cancel', $record))
                    ->schema([Textarea::make('reason')->required()->rows(2)])
                    ->action(fn (Task $record, array $data) => PaymentActions::run(fn () => app(TaskManager::class)->cancel($record, auth()->user(), $data['reason']), 'Task cancelled')),
            ]);
    }
}
