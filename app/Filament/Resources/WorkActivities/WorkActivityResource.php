<?php

declare(strict_types=1);

namespace App\Filament\Resources\WorkActivities;

use App\Filament\Resources\WorkActivities\Pages\ListWorkActivities;
use App\Models\WorkActivity;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnitEnum;

/**
 * WFM-18: what staff recorded on "What I Am Doing": history, time by activity, room or person (group the
 * table), CSV download, and a way for management to close an activity someone forgot to finish. This is
 * recorded work, not attendance, and it is not used to rank people.
 */
class WorkActivityResource extends Resource
{
    protected static ?string $model = WorkActivity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Activity history';

    protected static ?string $modelLabel = 'activity';

    protected static ?int $navigationSort = 45;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['employee', 'type', 'room', 'task']))
            ->defaultSort('started_at', 'desc')
            ->poll('60s')
            ->groups([
                Group::make('type.name')->label('Activity'),
                Group::make('room.name')->label('Room'),
                Group::make('employee.full_name')->label('Person'),
            ])
            ->columns([
                TextColumn::make('employee.full_name')->label('Person')->searchable(),
                TextColumn::make('type.name')->label('Activity')->badge()->color(fn (WorkActivity $record): string => $record->is_break ? 'info' : 'gray'),
                TextColumn::make('where')->label('Where / what')->state(fn (WorkActivity $record): ?string => $record->whereLabel())->placeholder('—')
                    ->description(fn (WorkActivity $record): ?string => $record->task?->title),
                TextColumn::make('started_at')->label('Started')->dateTime('D j M H:i', 'Africa/Johannesburg')->sortable(),
                TextColumn::make('finished_at')->label('Finished')->dateTime('H:i', 'Africa/Johannesburg')->placeholder(fn (WorkActivity $record): string => $record->status === WorkActivity::PAUSED ? 'Paused' : 'Running'),
                TextColumn::make('duration_seconds')->label('Time')
                    ->formatStateUsing(fn (?int $state, WorkActivity $record): string => WorkActivity::durationLabel($state ?? $record->elapsedSeconds()))
                    ->summarize(Sum::make()->label('Total')->formatStateUsing(fn (?int $state): string => WorkActivity::durationLabel((int) $state))),
                TextColumn::make('flagged_at')->label('Check')->badge()->color('danger')->formatStateUsing(fn (): string => 'Left running')->placeholder(''),
            ])
            ->filters([
                SelectFilter::make('employee_id')->label('Person')->relationship('employee', 'full_name'),
                SelectFilter::make('activity_type_id')->label('Activity')->relationship('type', 'name'),
                SelectFilter::make('room_id')->label('Room')->relationship('room', 'name')->searchable(),
                TernaryFilter::make('is_break')->label('Breaks'),
                Filter::make('dates')->schema([
                    DatePicker::make('from')->default(today()->startOfMonth()),
                    DatePicker::make('until'),
                ])->query(fn (Builder $query, array $data): Builder => $query
                    ->when($data['from'] ?? null, fn (Builder $inner, string $from) => $inner->where('started_at', '>=', CarbonImmutable::parse($from, 'Africa/Johannesburg')->startOfDay()))
                    ->when($data['until'] ?? null, fn (Builder $inner, string $until) => $inner->where('started_at', '<=', CarbonImmutable::parse($until, 'Africa/Johannesburg')->endOfDay()))),
            ])
            ->headerActions([
                Action::make('csv')
                    ->label('Download CSV')
                    ->icon('heroicon-o-arrow-down-tray')
                    ->action(fn (ListWorkActivities $livewire): StreamedResponse => self::csv($livewire->getFilteredTableQuery()->with(['employee', 'type', 'room', 'task'])->orderBy('started_at')->get())),
            ])
            ->recordActions([
                Action::make('finishForThem')
                    ->label('Close')
                    ->icon('heroicon-o-stop-circle')
                    ->color('warning')
                    ->visible(fn (WorkActivity $record): bool => $record->isRunning())
                    ->authorize(fn (WorkActivity $record): bool => auth()->user()->can('update', $record))
                    ->modalDescription('Ends an activity that was left running. The finish time is now; say what happened.')
                    ->schema([Textarea::make('reason')->required()->rows(2)])
                    ->action(function (WorkActivity $record, array $data): void {
                        $now = CarbonImmutable::now();
                        $paused = $record->paused_seconds + ($record->status === WorkActivity::PAUSED && $record->paused_at !== null ? (int) $record->paused_at->diffInSeconds($now) : 0);

                        $record->forceFill([
                            'status' => WorkActivity::FINISHED,
                            'finished_at' => $now,
                            'paused_seconds' => $paused,
                            'paused_at' => null,
                            'duration_seconds' => max(0, (int) $record->started_at->diffInSeconds($now) - $paused),
                            'notes' => trim(($record->notes ? $record->notes."\n" : '').'Closed by '.auth()->user()->name.': '.$data['reason']),
                        ])->save();

                        activity('operations')->performedOn($record)->causedBy(auth()->user())->event('activity_closed')->log('Activity closed by management');
                    }),
            ]);
    }

    /**
     * @param  iterable<WorkActivity>  $activities
     */
    public static function csv(iterable $activities): StreamedResponse
    {
        return response()->streamDownload(function () use ($activities): void {
            $handle = fopen('php://output', 'wb');
            $safe = fn (?string $value): string => preg_match('/^[=+\-@\t\r]/', (string) $value) === 1 ? "'".$value : (string) $value;
            fputcsv($handle, ['Person', 'Activity', 'Break', 'Room or place', 'Task', 'Started', 'Finished', 'Minutes', 'Notes'], escape: '\\');

            foreach ($activities as $activity) {
                fputcsv($handle, [
                    $safe($activity->employee->full_name),
                    $safe($activity->type->name),
                    $activity->is_break ? 'Yes' : 'No',
                    $safe($activity->whereLabel()),
                    $safe($activity->task?->title),
                    $activity->started_at->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'),
                    $activity->finished_at?->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i') ?? '',
                    (string) intdiv($activity->duration_seconds ?? $activity->elapsedSeconds(), 60),
                    $safe($activity->notes),
                ], escape: '\\');
            }

            fclose($handle);
        }, 'activity-history-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv']);
    }

    public static function getPages(): array
    {
        return ['index' => ListWorkActivities::route('/')];
    }
}
