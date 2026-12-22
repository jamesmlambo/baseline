<?php

declare(strict_types=1);

namespace App\Filament\Resources\RoomInspections;

use App\Filament\Resources\RoomInspections\Pages\ListRoomInspections;
use App\Models\RoomInspection;
use App\Support\RoomInspectionChecklist;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Facades\Filament;
use Filament\Forms\Components\DatePicker;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Every past Room Inspection Checklist (client, 22 Dec 2026), newest first, as the inspector left it.
 */
class RoomInspectionResource extends Resource
{
    protected static ?string $model = RoomInspection::class;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-clock-counter-clockwise-duotone';

    protected static ?string $navigationLabel = 'Past room inspections';

    protected static ?string $pluralModelLabel = 'Past room inspections';

    protected static ?int $navigationSort = 8;

    public static function getNavigationGroup(): string|UnitEnum|null
    {
        return Filament::getCurrentPanel()?->getId() === 'staff' ? null : 'Operations';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['room', 'inspector']))
            ->stackedOnMobile()
            ->defaultSort('inspected_at', 'desc')
            ->columns([
                TextColumn::make('inspected_at')->label('Inspected')->dateTime('D j M Y H:i', 'Africa/Johannesburg')->sortable(),
                TextColumn::make('room.name')->label('Room')->weight('bold')->searchable(),
                TextColumn::make('inspector.name')->label('Inspector'),
                TextColumn::make('attention_count')->label('Result')->badge()
                    ->formatStateUsing(fn (int $state): string => $state === 0 ? 'All OK' : "{$state} need attention")
                    ->color(fn (int $state): string => $state === 0 ? 'success' : 'danger'),
            ])
            ->filters([
                SelectFilter::make('room_id')->label('Room')->relationship('room', 'name')->searchable()->preload(),
                Filter::make('dates')
                    ->schema([DatePicker::make('from')->label('From'), DatePicker::make('until')->label('To')])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $from, string $date): Builder => $from->where('inspected_at', '>=', CarbonImmutable::parse($date, 'Africa/Johannesburg')->startOfDay()))
                        ->when($data['until'] ?? null, fn (Builder $until, string $date): Builder => $until->where('inspected_at', '<', CarbonImmutable::parse($date, 'Africa/Johannesburg')->startOfDay()->addDay()))),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->modalHeading(fn (RoomInspection $record): string => "{$record->room->name}, ".$record->inspected_at->setTimezone('Africa/Johannesburg')->format('j M Y H:i'))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->schema(fn (RoomInspection $record): array => [
                        TextEntry::make('by')->label('Inspector')->state($record->inspector->name),
                        ...collect($record->results)->groupBy('section')->map(fn ($rows, string $section): TextEntry => TextEntry::make('section_'.md5($section))
                            ->label($section)
                            ->listWithLineBreaks()
                            ->state($rows->map(fn (array $row): string => self::line($row))->all()))->values()->all(),
                        TextEntry::make('other_notes')->label('Other notes')->state($record->notes)->placeholder('—'),
                    ]),
            ]);
    }

    /**
     * @param  array{label: string, result: string, note: string|null, urgent: bool}  $row
     */
    private static function line(array $row): string
    {
        return match ($row['result']) {
            RoomInspectionChecklist::OK => "✓ {$row['label']}",
            RoomInspectionChecklist::ATTENTION => "✗ {$row['label']}: needs attention".($row['urgent'] ? ' (urgent)' : '').($row['note'] !== null ? ", {$row['note']}" : ''),
            default => "– {$row['label']}: not applicable",
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRoomInspections::route('/'),
        ];
    }
}
