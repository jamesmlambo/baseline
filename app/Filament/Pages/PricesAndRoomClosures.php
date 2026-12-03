<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Actions\Inventory\BlockRoom;
use App\Actions\Inventory\ChangeRoomTypePrice;
use App\Actions\Inventory\ReopenRoom;
use App\Enums\RoomBlockReason;
use App\Exceptions\RoomUnavailableException;
use App\Filament\Forms\MoneyInput;
use App\Models\AccommodationType;
use App\Models\Room;
use App\Models\RoomBlock;
use App\Models\SeasonalRate;
use App\Support\StayDates;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use UnitEnum;

/**
 * INV-09: one plain page for two jobs only — change a room type's nightly price (for a period, or from today
 * until changed) and close or reopen a room (for a period). Everything else about rooms stays on its own
 * screens.
 */
class PricesAndRoomClosures extends Page
{
    private const UNTIL_CHANGED = 'until_changed';

    private const PERIOD = 'period';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Bookings';

    protected static ?string $navigationLabel = 'Prices & room closures';

    protected static ?string $title = 'Prices & room closures';

    protected static ?string $slug = 'prices-and-room-closures';

    protected static ?int $navigationSort = 5;

    protected string $view = 'filament.pages.prices-and-room-closures';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create', SeasonalRate::class) ?? false;
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today('Africa/Johannesburg');
    }

    /**
     * Each bookable room type with its standard price and its current and coming price changes.
     *
     * @return Collection<int, AccommodationType>
     */
    public function roomTypes(): Collection
    {
        return AccommodationType::query()
            ->where('is_active', true)
            ->orderBy('sort_order')->orderBy('name')
            ->with(['seasonalRates' => fn ($query) => $query->whereDate('ends_on', '>=', $this->today()->toDateString())->orderBy('starts_on')])
            ->get();
    }

    /**
     * Closures that are on now or coming (closures from other channels are managed by the channel sync).
     *
     * @return Collection<int, RoomBlock>
     */
    public function closures(): Collection
    {
        return RoomBlock::query()
            ->whereNull('released_at')
            ->where('reason', '!=', RoomBlockReason::Channel->value)
            ->whereDate('ends_on', '>', $this->today()->toDateString())
            ->with('room.accommodationType')
            ->orderBy('starts_on')
            ->get();
    }

    protected function getHeaderActions(): array
    {
        return [$this->changePriceAction(), $this->closeRoomAction()];
    }

    public function changePriceAction(): Action
    {
        return Action::make('changePrice')
            ->label('Change a price')
            ->icon('heroicon-o-banknotes')
            ->modalHeading('Change a room type\'s price')
            ->modalSubmitActionLabel('Save price')
            ->schema([
                Select::make('accommodation_type_id')->label('Room type')
                    ->options(fn (): array => AccommodationType::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->pluck('name', 'id')->all())
                    ->required(),
                MoneyInput::make('price')->label('Price per night')->required(),
                Radio::make('duration')->label('For how long?')->options([
                    self::PERIOD => 'For a period — from a first night to a last night',
                    self::UNTIL_CHANGED => 'From today until I change it again (the standard price)',
                ])->default(self::PERIOD)->required()->live(),
                DatePicker::make('first_night')->label('First night')->native(false)
                    ->minDate(fn (): string => $this->today()->toDateString())->default(fn (): string => $this->today()->toDateString())
                    ->visible(fn (Get $get): bool => $get('duration') === self::PERIOD)->required(fn (Get $get): bool => $get('duration') === self::PERIOD),
                DatePicker::make('last_night')->label('Last night')->native(false)->afterOrEqual('first_night')
                    ->visible(fn (Get $get): bool => $get('duration') === self::PERIOD)->required(fn (Get $get): bool => $get('duration') === self::PERIOD),
            ])
            ->modalDescription('Bookings already made keep the price they were booked at.')
            ->action(function (array $data): void {
                $period = $data['duration'] === self::PERIOD;

                $this->attempt(fn () => app(ChangeRoomTypePrice::class)->handle(
                    AccommodationType::query()->findOrFail($data['accommodation_type_id']),
                    $data['price'],
                    $period ? CarbonImmutable::parse($data['first_night'], 'Africa/Johannesburg') : $this->today(),
                    $period ? CarbonImmutable::parse($data['last_night'], 'Africa/Johannesburg') : null,
                    auth()->user(),
                ), 'Price saved');
            });
    }

    public function endPriceAction(): Action
    {
        return Action::make('endPrice')
            ->label('Stop')
            ->icon('heroicon-o-x-mark')
            ->color('danger')
            ->size('sm')
            ->requiresConfirmation()
            ->modalHeading('Stop this price?')
            ->modalDescription('The standard price applies again (from today if this price has already started).')
            ->action(fn (array $arguments) => $this->attempt(
                fn () => app(ChangeRoomTypePrice::class)->end(SeasonalRate::query()->findOrFail($arguments['rate']), auth()->user()),
                'Price stopped',
            ));
    }

    public function closeRoomAction(): Action
    {
        return Action::make('closeRoom')
            ->label('Close a room')
            ->icon('heroicon-o-lock-closed')
            ->color('warning')
            ->modalSubmitActionLabel('Close room')
            ->schema([
                Select::make('room_id')->label('Room')
                    ->options(fn (): array => Room::query()->where('is_active', true)->with('accommodationType')->orderBy('sort_order')->orderBy('name')->get()
                        ->mapWithKeys(fn (Room $room): array => [$room->id => $room->name.' ('.$room->accommodationType->name.')'])->all())
                    ->searchable()->required(),
                DatePicker::make('first_night')->label('Closed from (first night)')->native(false)
                    ->minDate(fn (): string => $this->today()->toDateString())->default(fn (): string => $this->today()->toDateString())->required(),
                DatePicker::make('last_night')->label('Last night closed')->native(false)->afterOrEqual('first_night')->required()
                    ->helperText('The room can be booked again from the next night.'),
                Select::make('reason')->options(collect(RoomBlockReason::options())->except(RoomBlockReason::Channel->value)->all())
                    ->default(RoomBlockReason::Maintenance->value)->required(),
                Textarea::make('notes')->rows(2),
            ])
            ->modalDescription('A room with bookings on any of those nights cannot be closed until the booking is moved.')
            ->action(function (array $data): void {
                $this->attempt(fn () => app(BlockRoom::class)->handle(
                    Room::query()->findOrFail($data['room_id']),
                    new StayDates($data['first_night'], CarbonImmutable::parse($data['last_night'])->addDay()->toDateString()),
                    RoomBlockReason::from($data['reason']),
                    $data['notes'] ?? null,
                    auth()->user(),
                ), 'Room closed');
            })
            ->authorize(fn (): bool => auth()->user()->can('create', RoomBlock::class));
    }

    public function reopenRoomAction(): Action
    {
        return Action::make('reopenRoom')
            ->label('Reopen')
            ->icon('heroicon-o-lock-open')
            ->color('success')
            ->size('sm')
            ->modalHeading('Reopen this room')
            ->modalSubmitActionLabel('Reopen')
            ->schema([
                DatePicker::make('from_night')->label('Open again from (night)')->native(false)
                    ->minDate(fn (): string => $this->today()->toDateString())->default(fn (): string => $this->today()->toDateString())->required()
                    ->helperText('Nights before this stay closed.'),
            ])
            ->action(fn (array $data, array $arguments) => $this->attempt(
                fn () => app(ReopenRoom::class)->handle(
                    RoomBlock::query()->findOrFail($arguments['block']),
                    CarbonImmutable::parse($data['from_night'], 'Africa/Johannesburg'),
                    auth()->user(),
                ),
                'Room reopened',
            ));
    }

    private function attempt(callable $change, string $done): void
    {
        try {
            $change();
            Notification::make()->success()->title($done)->send();
        } catch (InvalidArgumentException|RoomUnavailableException|AuthorizationException $exception) {
            Notification::make()->danger()->title('Not saved')->body($exception->getMessage())->send();
        }
    }
}
