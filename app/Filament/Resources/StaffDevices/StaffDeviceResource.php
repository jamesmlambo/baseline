<?php

declare(strict_types=1);

namespace App\Filament\Resources\StaffDevices;

use App\Actions\Staff\RevokeStaffDevice;
use App\Filament\Resources\StaffDevices\Pages\ListStaffDevices;
use App\Models\StaffDevice;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * MP-01: phones, tablets and computers signed in to the staff API. The Administrator and Owner see them all and
 * sign out a lost or replaced device; its token stops working at once.
 */
class StaffDeviceResource extends Resource
{
    protected static ?string $model = StaffDevice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    protected static string|UnitEnum|null $navigationGroup = 'People';

    protected static ?string $navigationLabel = 'Staff devices';

    protected static ?string $modelLabel = 'staff device';

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('user'))
            ->defaultSort('last_seen_at', 'desc')
            ->columns([
                TextColumn::make('user.name')->label('Person')->searchable(),
                TextColumn::make('name')->label('Device')->searchable(),
                TextColumn::make('platform')->label('Type')->formatStateUsing(fn (StaffDevice $record): string => $record->platform->label()),
                TextColumn::make('app_version')->label('App')->placeholder('—'),
                TextColumn::make('created_at')->label('Signed in')->since('Africa/Johannesburg')->sortable(),
                TextColumn::make('last_seen_at')->label('Last used')->since('Africa/Johannesburg')->placeholder('Never')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (StaffDevice $record): string => $record->isActive() ? 'Signed in' : 'Signed out')
                    ->color(fn (StaffDevice $record): string => $record->isActive() ? 'success' : 'gray'),
            ])
            ->filters([
                TernaryFilter::make('signed_in')->label('Signed in')->default(true)
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNull('revoked_at'),
                        false: fn (Builder $query): Builder => $query->whereNotNull('revoked_at'),
                    ),
            ])
            ->recordActions([
                Action::make('revoke')->label('Sign out')->icon(Heroicon::OutlinedArrowRightStartOnRectangle)->color('danger')
                    ->visible(fn (StaffDevice $record): bool => auth()->user()->can('revoke', $record))
                    ->requiresConfirmation()
                    ->modalDescription('The app on this device is signed out at once and has to sign in again.')
                    ->action(function (StaffDevice $record): void {
                        app(RevokeStaffDevice::class)->handle($record, auth()->user());
                        Notification::make()->success()->title('Device signed out')->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStaffDevices::route('/'),
        ];
    }
}
