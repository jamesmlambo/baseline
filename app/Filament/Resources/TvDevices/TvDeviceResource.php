<?php

declare(strict_types=1);

namespace App\Filament\Resources\TvDevices;

use App\Enums\TvInstallType;
use App\Enums\TvOperatingMode;
use App\Filament\Resources\TvDevices\Pages\EditTvDevice;
use App\Filament\Resources\TvDevices\Pages\ListTvDevices;
use App\Models\Room;
use App\Models\TvDevice;
use App\Services\SmartTv\DevicePairing;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * TV-01, TV-02, TV-06: Smart TV → Devices. Pair a TV with the code it shows, then rename it, move it to another
 * room, disable it, revoke its token or unpair it. Devices are never deleted, so their history stays.
 */
class TvDeviceResource extends Resource
{
    protected static ?string $model = TvDevice::class;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-television-simple-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'Smart TV';

    protected static ?string $navigationLabel = 'Devices';

    protected static ?string $modelLabel = 'TV';

    protected static ?string $pluralModelLabel = 'TVs';

    protected static ?int $navigationSort = 10;

    /**
     * @return array<int, string>
     */
    public static function roomOptions(): array
    {
        return Room::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('TV')->columns(2)->schema([
                TextInput::make('name')->label('Name')->required()->maxLength(80)
                    ->helperText('For staff, e.g. "Room 3 TV" or "Room 3 lounge box".'),
                Select::make('room_id')->label('Room')->options(self::roomOptions())->searchable()->placeholder('Not in a room')
                    ->helperText('Moving a TV changes only what it shows; bookings, requests and money stay as they are.'),
                Select::make('install_type')->label('Installed as')->options(TvInstallType::options())->required()->native(false),
                Select::make('operating_mode')->label('Mode')->options(TvOperatingMode::options())->required()->native(false)
                    ->helperText('Managed and Launcher need the set-up steps in docs/smart-tv/INSTALL.md on that device first.'),
                TextInput::make('hdmi_input')->label('TV input (e.g. HDMI 2)')->maxLength(32),
                TextInput::make('serial_number')->label('Serial number')->maxLength(80),
                TextInput::make('asset_number')->label('Asset number')->maxLength(80),
                Textarea::make('notes')->label('Notes')->rows(3)->maxLength(2000)->columnSpanFull(),
            ]),
            Section::make('Reported by the device')->columns(3)->schema([
                TextEntry::make('make_model')->label('Make and model')
                    ->state(fn (?TvDevice $record): string => trim(($record?->make ?? '').' '.($record?->model ?? '')) ?: '—'),
                TextEntry::make('android')->label('Android')
                    ->state(fn (?TvDevice $record): string => $record?->android_version !== null ? $record->android_version.($record->api_level ? ' (API '.$record->api_level.')' : '') : '—'),
                TextEntry::make('app_version')->label('App version')->placeholder('—'),
                TextEntry::make('firmware')->label('Firmware')->placeholder('—'),
                TextEntry::make('last_seen_at')->label('Last seen')->since('Africa/Johannesburg')->placeholder('Never'),
                TextEntry::make('mode_check')->label('Selected mode')->badge()
                    ->state(fn (?TvDevice $record): string => $record === null ? '—' : $record->operating_mode->label().': '.$record->modeCheckLabel())
                    ->color(fn (?TvDevice $record): string => $record?->modeCheckColor() ?? 'gray'),
                TextEntry::make('verified_mode')->label('Running as (reported by the TV)')
                    ->state(fn (?TvDevice $record): string => $record?->verifiedMode()?->label() ?? 'Not reported yet'),
                TextEntry::make('capability_list')->label('Can do')
                    ->state(fn (?TvDevice $record): string => collect($record?->capabilities ?? [])->except('installed_packages')->filter()->keys()->map(fn (string $flag): string => str_replace('_', ' ', $flag))->implode(', ') ?: '—'),
                TextEntry::make('installed_apps')->label('Entertainment apps installed')
                    ->state(fn (?TvDevice $record): string => implode(', ', (array) ($record?->capabilities['installed_packages'] ?? [])) ?: '—'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('room.name')->label('Room')->placeholder('Not in a room')->sortable(),
                TextColumn::make('status')->label('Status')->badge()
                    ->state(fn (TvDevice $record): string => $record->statusLabel())
                    ->color(fn (TvDevice $record): string => $record->statusColor()),
                TextColumn::make('model')->label('Device')->state(fn (TvDevice $record): string => trim(($record->make ?? '').' '.($record->model ?? '')) ?: '—'),
                TextColumn::make('android_version')->label('Android')->placeholder('—'),
                TextColumn::make('app_version')->label('App')->placeholder('—'),
                TextColumn::make('operating_mode')->label('Mode')->badge()
                    ->formatStateUsing(fn (TvOperatingMode $state): string => ucfirst($state->value))
                    ->color(fn (TvDevice $record): string => $record->modeCheckColor())
                    ->description(fn (TvDevice $record): string => $record->modeCheckLabel()),
                TextColumn::make('last_seen_at')->label('Last seen')->since('Africa/Johannesburg')->placeholder('Never')->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                ActionGroup::make([
                    Action::make('disable')->label('Disable')->icon(Heroicon::OutlinedPause)->color('warning')
                        ->visible(fn (TvDevice $record): bool => $record->disabled_at === null && auth()->user()->can('update', $record))
                        ->requiresConfirmation()->modalDescription('The TV stops showing guest services until it is enabled again.')
                        ->action(function (TvDevice $record): void {
                            app(DevicePairing::class)->setDisabled($record, true, auth()->user());
                            Notification::make()->success()->title('TV disabled')->send();
                        }),
                    Action::make('enable')->label('Enable')->icon(Heroicon::OutlinedPlay)
                        ->visible(fn (TvDevice $record): bool => $record->disabled_at !== null && auth()->user()->can('update', $record))
                        ->action(function (TvDevice $record): void {
                            app(DevicePairing::class)->setDisabled($record, false, auth()->user());
                            Notification::make()->success()->title('TV enabled')->send();
                        }),
                    Action::make('revoke')->label('Revoke token')->icon(Heroicon::OutlinedKey)->color('danger')
                        ->visible(fn (TvDevice $record): bool => $record->token_hash !== null && auth()->user()->can('update', $record))
                        ->requiresConfirmation()->modalDescription('The TV is signed out at once and shows a new pairing code. It stays in its room until paired again.')
                        ->action(function (TvDevice $record): void {
                            app(DevicePairing::class)->revoke($record, auth()->user());
                            Notification::make()->success()->title('Token revoked')->send();
                        }),
                    Action::make('unpair')->label('Unpair and remove from room')->icon(Heroicon::OutlinedXCircle)->color('danger')
                        ->visible(fn (TvDevice $record): bool => ($record->token_hash !== null || $record->room_id !== null) && auth()->user()->can('update', $record))
                        ->requiresConfirmation()->modalDescription('The TV is signed out and no longer belongs to a room. Its history stays.')
                        ->action(function (TvDevice $record): void {
                            app(DevicePairing::class)->revoke($record, auth()->user(), removeFromRoom: true);
                            Notification::make()->success()->title('TV unpaired')->send();
                        }),
                ]),
            ])
            ->poll('30s');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTvDevices::route('/'),
            'edit' => EditTvDevice::route('/{record}/edit'),
        ];
    }
}
