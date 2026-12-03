<?php

declare(strict_types=1);

namespace App\Filament\Resources\TvDevices\Pages;

use App\Enums\TvInstallType;
use App\Filament\Resources\TvDevices\TvDeviceResource;
use App\Models\Room;
use App\Models\TvDevice;
use App\Services\SmartTv\DevicePairing;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\RateLimiter;
use InvalidArgumentException;

class ListTvDevices extends ListRecords
{
    protected static string $resource = TvDeviceResource::class;

    /** TV-02: wrong codes a person may type per minute. */
    public const PAIR_TRIES_PER_MINUTE = 5;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('pair')->label('Pair a TV')->icon(Heroicon::OutlinedLink)
                ->visible(fn (): bool => auth()->user()->can('create', TvDevice::class))
                ->modalDescription('Switch the TV on: the Lodge@Nyala app shows a 6-character code for 10 minutes. Type it here and choose the room.')
                ->schema([
                    TextInput::make('code')->label('Code on the TV')->required()->minLength(6)->maxLength(12)->autocomplete(false)
                        ->extraInputAttributes(['style' => 'text-transform: uppercase; letter-spacing: 0.2em']),
                    Select::make('room_id')->label('Room')->options(TvDeviceResource::roomOptions())->required()->searchable(),
                    TextInput::make('name')->label('Name for staff')->required()->maxLength(80)->placeholder('e.g. Room 3 TV'),
                    Select::make('install_type')->label('Installed as')->options(TvInstallType::options())->default(TvInstallType::Box->value)->required()->native(false),
                ])
                ->action(function (array $data, Action $action): void {
                    $key = 'tv-pair:'.auth()->id();

                    if (RateLimiter::tooManyAttempts($key, self::PAIR_TRIES_PER_MINUTE)) {
                        Notification::make()->danger()->title('Too many tries')->body('Wait a minute, then check the code on the TV again.')->send();
                        $action->halt();
                    }

                    try {
                        $device = app(DevicePairing::class)->pair(
                            (string) $data['code'],
                            Room::query()->findOrFail((int) $data['room_id']),
                            (string) $data['name'],
                            TvInstallType::from((string) $data['install_type']),
                            auth()->user(),
                        );
                    } catch (InvalidArgumentException $exception) {
                        RateLimiter::hit($key, 60);
                        Notification::make()->danger()->title('Not paired')->body($exception->getMessage())->send();
                        $action->halt();

                        return;
                    }

                    Notification::make()->success()->title($device->name.' is paired')->body('The TV shows the welcome screen within a few seconds.')->send();
                }),
        ];
    }
}
