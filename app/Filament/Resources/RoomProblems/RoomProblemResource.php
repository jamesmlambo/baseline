<?php

declare(strict_types=1);

namespace App\Filament\Resources\RoomProblems;

use App\Filament\Actions\PaymentActions;
use App\Filament\Resources\RoomProblems\Pages\ListRoomProblems;
use App\Models\RoomProblem;
use App\Services\Housekeeping\RoomInspections;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\Textarea;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Grouping\Group;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Rooms needing attention (client, 22 Dec 2026): what inspections found wrong and nobody has fixed yet, by room,
 * longest waiting first. Red means it was not fixed in time.
 */
class RoomProblemResource extends Resource
{
    protected static ?string $model = RoomProblem::class;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-warning-duotone';

    protected static ?string $navigationLabel = 'Rooms needing attention';

    protected static ?string $pluralModelLabel = 'Rooms needing attention';

    protected static ?int $navigationSort = 7;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return Filament::getCurrentPanel()?->getId() === 'staff' ? null : 'Operations';
    }

    public static function getNavigationBadge(): ?string
    {
        $rooms = RoomProblem::query()->open()->distinct()->count('room_id');

        return $rooms > 0 ? (string) $rooms : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return RoomProblem::query()->overdue()->exists() ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Rooms with something not fixed';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('60s')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['room', 'foundIn.inspector', 'fixer']))
            ->stackedOnMobile()
            ->defaultSort('found_at')
            ->defaultGroup(Group::make('room.name')->label('Room')->titlePrefixedWithLabel(false))
            ->emptyStateHeading('No room needs attention')
            ->columns([
                TextColumn::make('label')->label('Needs attention')->weight('bold')->wrap()->searchable()
                    ->description(fn (RoomProblem $record): string => $record->section.($record->note !== null ? ": {$record->note}" : '')),
                TextColumn::make('state')->label('Status')->badge()
                    ->state(fn (RoomProblem $record): string => match (true) {
                        $record->fixed_at !== null => 'Fixed',
                        $record->is_urgent => 'Urgent',
                        $record->isOverdue() => 'Not fixed in time',
                        default => 'To fix',
                    })
                    ->color(fn (string $state): string => match ($state) {
                        'Fixed' => 'success',
                        'To fix' => 'warning',
                        default => 'danger',
                    }),
                TextColumn::make('found_at')->label('Found')->since()->sortable()
                    ->description(fn (RoomProblem $record): string => $record->found_at->setTimezone('Africa/Johannesburg')->format('j M Y').' by '.$record->foundIn->inspector->name),
                TextColumn::make('fixed_at')->label('Fixed')->dateTime('j M Y H:i', 'Africa/Johannesburg')->placeholder('—')
                    ->description(fn (RoomProblem $record): ?string => $record->fixer === null ? null : 'by '.$record->fixer->name.($record->fix_note !== null ? ": {$record->fix_note}" : '')),
            ])
            ->filters([
                TernaryFilter::make('fixed')
                    ->label('Show')
                    ->placeholder('Fixed and not fixed')
                    ->trueLabel('Fixed')
                    ->falseLabel('Not fixed')
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNotNull('fixed_at'),
                        false: fn (Builder $query): Builder => $query->whereNull('fixed_at'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                SelectFilter::make('room_id')->label('Room')->relationship('room', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                Action::make('markFixed')
                    ->label('Mark fixed')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (RoomProblem $record): bool => auth()->user()->can('fix', $record))
                    ->modalHeading(fn (RoomProblem $record): string => "{$record->room->name}: {$record->label}")
                    ->modalDescription('Your name and the time are recorded.')
                    ->modalSubmitActionLabel('Mark fixed')
                    ->schema([Textarea::make('fix_note')->label('What was done? (optional)')->rows(2)->maxLength(500)])
                    ->action(fn (RoomProblem $record, array $data) => PaymentActions::run(
                        fn () => app(RoomInspections::class)->markFixed($record, auth()->user(), $data['fix_note'] ?? null), 'Marked as fixed')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoomProblems::route('/'),
        ];
    }
}
