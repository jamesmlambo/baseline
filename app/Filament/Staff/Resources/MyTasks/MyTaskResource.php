<?php

declare(strict_types=1);

namespace App\Filament\Staff\Resources\MyTasks;

use App\Enums\TaskPriority;
use App\Enums\TaskStatus;
use App\Filament\Actions\HousekeepingActions;
use App\Filament\Actions\PaymentActions;
use App\Filament\Resources\Tasks\TaskResource;
use App\Filament\Staff\Resources\MyTasks\Pages\ListMyTasks;
use App\Models\Task;
use App\Services\Housekeeping\TaskManager;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * A worker's own tasks (HK-02, WFM-21): today's work, what is coming up and what is done, recurring duties
 * marked; start, say how it is going (working on it, paused, blocked, waiting for materials), tick the
 * checklist, add photos, finish. Big buttons for phones.
 */
class MyTaskResource extends Resource
{
    protected static ?string $model = Task::class;

    protected static ?string $slug = 'my-tasks';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $navigationLabel = 'My tasks';

    protected static ?string $modelLabel = 'task';

    protected static ?int $navigationSort = 1;

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->where('assigned_to', auth()->id());
    }

    public static function getNavigationBadge(): ?string
    {
        $open = Task::query()->open()->where('assigned_to', auth()->id())->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('60s')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['room', 'asset', 'duty'])
                ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
                ->orderByRaw('due_at is null, due_at'))
            ->columns([
                TextColumn::make('title')->weight('bold')->wrap()
                    ->description(fn (Task $record): string => collect([
                        $record->duty_assignment_id !== null ? 'Recurring duty' : null,
                        $record->already_done ? 'Found already done' : null,
                        $record->locationLabel(),
                        $record->estimated_minutes ? "about {$record->estimated_minutes} min" : null,
                    ])->filter()->implode(' · ')),
                TextColumn::make('priority')->badge()->formatStateUsing(fn (TaskPriority $state): string => $state->label())->color(fn (TaskPriority $state): string => $state->color()),
                TextColumn::make('status')->badge()->formatStateUsing(fn (TaskStatus $state): string => $state->label())->color(fn (TaskStatus $state): string => $state->color()),
                TextColumn::make('due_at')->label('Due')->dateTime('D H:i', 'Africa/Johannesburg')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('status')->multiple()->options(TaskStatus::options()),
            ])
            ->recordActions([
                HousekeepingActions::start(),
                HousekeepingActions::complete(),
                self::progressAction(),
                self::alreadyDoneAction(),
                Action::make('details')
                    ->label('Details')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->schema(fn (Schema $schema): Schema => TaskResource::infolist($schema)),
            ]);
    }

    /**
     * WFM-21: say how a task is going — working on it, paused, blocked, waiting for materials.
     */
    public static function progressAction(string $name = 'progress'): Action
    {
        return Action::make($name)
            ->label('Update status')
            ->icon('heroicon-o-arrow-path-rounded-square')
            ->color('warning')
            ->visible(fn (Task $record): bool => $record->status->isOpen() && (auth()->user()?->can('work', $record) ?? false))
            ->fillForm(fn (Task $record): array => ['status' => $record->status === TaskStatus::Open ? null : $record->status->value])
            ->schema([
                Radio::make('status')->label('How is it going?')->options([
                    TaskStatus::InProgress->value => 'Working on it',
                    TaskStatus::Paused->value => 'Paused — I will come back to it',
                    TaskStatus::Blocked->value => 'Blocked — something stops me',
                    TaskStatus::AwaitingMaterials->value => 'Waiting for materials or spare parts',
                ])->required()->live(),
                Textarea::make('note')->label('Note')->rows(2)
                    ->helperText('Needed when the task is blocked or waiting for materials: say what stops you or what is needed.')
                    ->required(fn (Get $get): bool => in_array($get('status'), [TaskStatus::Blocked->value, TaskStatus::AwaitingMaterials->value], true)),
            ])
            ->action(fn (Task $record, array $data) => PaymentActions::run(
                fn () => app(TaskManager::class)->setProgress($record, TaskStatus::from($data['status']), auth()->user(), $data['note'] ?? null),
                'Updated',
            ));
    }

    /**
     * WFM-23: the work was already done (e.g. the room was already clean). One tap, optional note.
     */
    public static function alreadyDoneAction(string $name = 'alreadyDone'): Action
    {
        return Action::make($name)
            ->label(fn (Task $record): string => $record->room_id !== null && $record->type->isHousekeeping() ? 'Room already clean' : 'Already done')
            ->icon('heroicon-o-check-badge')
            ->color('gray')
            ->visible(fn (Task $record): bool => $record->status->isOpen() && (auth()->user()?->can('work', $record) ?? false))
            ->modalHeading(fn (Task $record): string => $record->title)
            ->modalDescription('Marks it finished without the checklist. Your manager sees it was already done.')
            ->modalSubmitActionLabel('Yes, it was already done')
            ->schema([Textarea::make('note')->label('Note (optional)')->rows(2)->maxLength(1000)])
            ->action(fn (Task $record, array $data) => PaymentActions::run(
                fn () => app(TaskManager::class)->markAlreadyDone($record, auth()->user(), $data['note'] ?? null),
                'Marked as already done',
            ));
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMyTasks::route('/'),
        ];
    }
}
