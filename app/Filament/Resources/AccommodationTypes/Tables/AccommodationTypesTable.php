<?php

declare(strict_types=1);

namespace App\Filament\Resources\AccommodationTypes\Tables;

use App\Actions\Inventory\DeleteRoomTypes;
use App\Models\AccommodationType;
use App\Support\Money;
use Filament\Actions\BulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;

class AccommodationTypesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->badge(fn ($record): bool => $record->is_demo)
                    ->color(fn ($record): ?string => $record->is_demo ? 'warning' : null)
                    ->description(fn ($record): ?string => $record->is_demo ? 'DEMO' : null),
                TextColumn::make('rooms_count')
                    ->label('Rooms')
                    ->counts(['rooms' => fn ($query) => $query->where('is_active', true)]),
                TextColumn::make('max_occupancy')
                    ->label('Sleeps'),
                TextColumn::make('base_nightly_rate_cents')
                    ->label('Base rate')
                    ->formatStateUsing(fn (?Money $state): string => $state?->format() ?? '—'),
                IconColumn::make('is_active')
                    ->label('Bookable')
                    ->boolean(),
            ])
            ->filters([
                TernaryFilter::make('is_active')->label('Bookable'),
                TernaryFilter::make('is_demo')->label('Demo data'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkAction::make('deleteSelected')
                    ->label('Delete selected')
                    ->icon('heroicon-o-trash')
                    ->color('danger')
                    ->authorize(fn (): bool => auth()->user()->can('deleteAny', AccommodationType::class))
                    ->requiresConfirmation()
                    ->modalHeading('Delete the selected room types?')
                    ->modalDescription('Each room type is deleted with its rooms, photos, seasonal rates and room blocks. This cannot be undone. Room types that have ever been booked are kept (switch them off with "Bookable" instead).')
                    ->modalSubmitActionLabel('Delete')
                    ->deselectRecordsAfterCompletion()
                    ->action(fn (Collection $records) => self::notify(app(DeleteRoomTypes::class)->handle($records, auth()->user()))),
            ]);
    }

    /**
     * @param  array{deleted: list<string>, kept: list<string>}  $result
     */
    public static function notify(array $result): void
    {
        $kept = $result['kept'] === [] ? null
            : 'Not deleted: '.implode(', ', $result['kept']).'. They have bookings, so they are kept for the booking history. Switch off "Bookable" to hide them from guests.';

        $notification = $result['deleted'] !== []
            ? Notification::make()->title('Deleted: '.implode(', ', $result['deleted']))->success()
            : Notification::make()->title('Nothing deleted')->warning();

        $notification->body($kept)->when($kept !== null, fn (Notification $n) => $n->persistent())->send();
    }
}
