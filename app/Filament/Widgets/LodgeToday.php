<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\StaffRole;
use App\Filament\Pages\EmailCentre;
use App\Filament\Pages\RoomCalendarPage;
use App\Filament\Resources\Bookings\BookingResource;
use App\Services\Reception\ReceptionOverview;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * WEB-01 / REC-01: the dashboard's opening panel. A greeting with today's date, the day in one sentence, the four
 * figures reception looks at first and quick ways into the screens used most. Figures only for front-desk roles;
 * everyone gets the greeting and the links they may open.
 */
class LodgeToday extends Widget
{
    protected string $view = 'filament.widgets.lodge-today';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -20;

    protected ?string $pollingInterval = '60s';

    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now('Africa/Johannesburg');
    }

    public function greeting(): string
    {
        return match (true) {
            $this->now()->hour < 12 => 'Good morning',
            $this->now()->hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };
    }

    public function firstName(): string
    {
        return (string) str(auth()->user()->name)->before(' ');
    }

    public function showsFigures(): bool
    {
        return auth()->user()?->hasAnyRole([
            StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Receptionist->value,
        ]) ?? false;
    }

    /**
     * @return array{arrivals: int, departures: int, in_house: int, free_tonight: int, blocked: int}|null
     */
    public function figures(): ?array
    {
        if (! $this->showsFigures()) {
            return null;
        }

        $overview = app(ReceptionOverview::class);

        return [
            'arrivals' => $overview->arrivals()->count(),
            'departures' => $overview->departures()->count(),
            'in_house' => $overview->inHouse()->count(),
            'free_tonight' => $overview->freeRoomsTonight(),
            'blocked' => $overview->roomsBlockedToday(),
        ];
    }

    /**
     * The day in one plain sentence, built only from the figures above.
     *
     * @param  array{arrivals: int, departures: int, in_house: int, free_tonight: int, blocked: int}  $figures
     */
    public function summary(array $figures): string
    {
        $count = fn (int $n, string $one, string $many): string => $n === 0 ? 'no '.$many : $n.' '.($n === 1 ? $one : $many);

        return ucfirst($count($figures['arrivals'], 'arrival', 'arrivals')).' and '.$count($figures['departures'], 'departure', 'departures')
            .' today, with '.$count($figures['in_house'], 'booking', 'bookings').' in house. '
            .ucfirst($count($figures['free_tonight'], 'room is', 'rooms are')).' free tonight.';
    }

    /**
     * @return list<array{label: string, url: string, icon: string, primary: bool}>
     */
    public function actions(): array
    {
        $actions = [];

        if (BookingResource::canCreate()) {
            $actions[] = ['label' => 'New booking', 'url' => BookingResource::getUrl('create'), 'icon' => 'phosphor-plus-bold', 'primary' => true];
        }

        if (RoomCalendarPage::canAccess()) {
            $actions[] = ['label' => 'Room calendar', 'url' => RoomCalendarPage::getUrl(), 'icon' => 'phosphor-calendar-dots-duotone', 'primary' => false];
        }

        if (EmailCentre::canAccess()) {
            $actions[] = ['label' => 'Email Centre', 'url' => EmailCentre::getUrl(), 'icon' => 'phosphor-envelope-simple-duotone', 'primary' => false];
        }

        return $actions;
    }
}
