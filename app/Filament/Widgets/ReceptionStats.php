<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\GuestRequests\GuestRequestResource;
use App\Filament\Resources\Payments\PaymentResource;
use App\Filament\Resources\RoomBlocks\RoomBlockResource;
use App\Filament\Widgets\Concerns\FrontDeskOnly;
use App\Services\Reception\ReceptionOverview;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Reception at a glance (REC-01).
 */
class ReceptionStats extends StatsOverviewWidget
{
    use FrontDeskOnly;

    protected static ?int $sort = -10;

    protected ?string $pollingInterval = '60s';

    /**
     * @return array<string, int>
     */
    protected function getColumns(): array
    {
        return ['@xl' => 5, '!@lg' => 5];
    }

    /**
     * Today's arrivals, departures, people in house and free rooms are in the opening panel (LodgeToday); these are
     * the things that may need someone, tinted only when they do.
     */
    protected function getStats(): array
    {
        $overview = app(ReceptionOverview::class);
        $efts = $overview->eftsAwaitingVerification();
        $exceptions = $overview->paymentExceptions();
        $expiring = $overview->holdsExpiringSoon();
        $complaints = $overview->openComplaints();
        $portalWaiting = $overview->guestPortalWaiting();
        $owing = $overview->guestsWithBalance();

        return [
            Stat::make('Portal requests', $portalWaiting)
                ->description($portalWaiting > 0 ? 'New requests and unanswered messages' : 'All answered')
                ->icon('phosphor-bell-ringing-duotone')
                ->color($portalWaiting > 0 ? 'danger' : 'gray')
                ->extraAttributes(['class' => $portalWaiting > 0 ? 'lodge-stat-danger' : ''])
                ->url(GuestRequestResource::getUrl()),
            Stat::make('EFTs to verify', $efts)
                ->description($exceptions > 0 ? "{$exceptions} payment(s) need attention" : 'No payment problems')
                ->icon('phosphor-bank-duotone')
                ->color($efts + $exceptions > 0 ? 'warning' : 'gray')
                ->extraAttributes(['class' => $efts + $exceptions > 0 ? 'lodge-stat-warn' : ''])
                ->url(PaymentResource::getUrl()),
            Stat::make('Guests owing', $owing)
                ->description('Arriving or in house')
                ->icon('phosphor-wallet-duotone')
                ->color($owing > 0 ? 'warning' : 'gray')
                ->extraAttributes(['class' => $owing > 0 ? 'lodge-stat-warn' : '']),
            Stat::make('Holds expiring', $expiring)
                ->description($expiring > 0 ? 'Within 2 hours: confirm or release' : 'None in the next 2 hours')
                ->icon('phosphor-hourglass-medium-duotone')
                ->color($expiring > 0 ? 'warning' : 'gray')
                ->extraAttributes(['class' => $expiring > 0 ? 'lodge-stat-warn' : ''])
                ->url(BookingResource::getUrl()),
            Stat::make('Complaints & keys', $complaints)
                ->description($overview->roomsBlockedToday().' room(s) out of service')
                ->icon('phosphor-warning-diamond-duotone')
                ->color($complaints > 0 ? 'danger' : 'gray')
                ->extraAttributes(['class' => $complaints > 0 ? 'lodge-stat-danger' : ''])
                ->url(RoomBlockResource::getUrl()),
        ];
    }
}
