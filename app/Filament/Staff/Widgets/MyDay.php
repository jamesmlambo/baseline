<?php

declare(strict_types=1);

namespace App\Filament\Staff\Widgets;

use App\Filament\Staff\Pages\Messages;
use App\Filament\Staff\Pages\MyProfile;
use App\Filament\Staff\Pages\MyShifts;
use App\Filament\Staff\Pages\WhatIAmDoing;
use App\Filament\Staff\Resources\Inspections\InspectionToDoResource;
use App\Filament\Staff\Resources\Kitchen\KitchenTicketResource;
use App\Filament\Staff\Resources\MyAttendance\MyAttendanceResource;
use App\Filament\Staff\Resources\MyLeave\MyLeaveResource;
use App\Filament\Staff\Resources\MyTasks\MyTaskResource;
use App\Filament\Staff\Resources\Stock\StaffStockResource;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\WorkActivity;
use App\Services\Staff\MyDay as MyDayService;
use App\Services\Staff\RosterDay;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;

/**
 * DASH-01: the staff home card, in place of the default welcome / sign-out card (client request 3 Dec
 * 2026). Today's shift, verified attendance, what the person recorded they are doing, today's tasks and
 * unread messages, then big links to the screens they use. Sign out stays in the menu under their name.
 */
class MyDay extends Widget
{
    protected string $view = 'filament.staff.widgets.my-day';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -10;

    public function today(): CarbonImmutable
    {
        return app(MyDayService::class)->today();
    }

    public function employee(): ?Employee
    {
        return app(MyDayService::class)->employee(auth()->user());
    }

    public function rosterDay(): ?RosterDay
    {
        return app(MyDayService::class)->rosterDay(auth()->user());
    }

    public function attendance(): ?AttendanceDay
    {
        return app(MyDayService::class)->attendance(auth()->user());
    }

    public function activity(): ?WorkActivity
    {
        return app(MyDayService::class)->activity(auth()->user());
    }

    /**
     * @return array{open: int, in_progress: int, done: int}
     */
    public function taskCounts(): array
    {
        return app(MyDayService::class)->taskCounts(auth()->user());
    }

    public function unreadMessages(): int
    {
        return app(MyDayService::class)->unreadMessages(auth()->user());
    }

    /**
     * The screens this person can open, as big links, each with the icon its menu entry uses.
     *
     * @return list<array{label: string, icon: string|BackedEnum|null, url: string, badge: ?string}>
     */
    public function links(): array
    {
        $unread = $this->unreadMessages();
        $candidates = [
            [WhatIAmDoing::canAccess(), 'What I Am Doing', WhatIAmDoing::getNavigationIcon(), fn (): string => WhatIAmDoing::getUrl(), null],
            [MyTaskResource::canAccess(), 'My tasks', MyTaskResource::getNavigationIcon(), fn (): string => MyTaskResource::getUrl('index'), MyTaskResource::getNavigationBadge()],
            [Messages::canAccess(), 'Messages', Messages::getNavigationIcon(), fn (): string => Messages::getUrl(), $unread > 0 ? (string) $unread : null],
            [MyShifts::canAccess(), 'My shifts', MyShifts::getNavigationIcon(), fn (): string => MyShifts::getUrl(), null],
            [MyAttendanceResource::canAccess(), 'My attendance', MyAttendanceResource::getNavigationIcon(), fn (): string => MyAttendanceResource::getUrl('index'), null],
            [MyLeaveResource::canAccess(), 'My leave', MyLeaveResource::getNavigationIcon(), fn (): string => MyLeaveResource::getUrl('index'), null],
            [InspectionToDoResource::canAccess(), 'Inspections', InspectionToDoResource::getNavigationIcon(), fn (): string => InspectionToDoResource::getUrl('index'), null],
            [KitchenTicketResource::canAccess(), 'Kitchen', KitchenTicketResource::getNavigationIcon(), fn (): string => KitchenTicketResource::getUrl('index'), null],
            [StaffStockResource::canAccess(), 'Stock', StaffStockResource::getNavigationIcon(), fn (): string => StaffStockResource::getUrl('index'), null],
            [MyProfile::canAccess(), 'My details', MyProfile::getNavigationIcon(), fn (): string => MyProfile::getUrl(), null],
        ];

        return array_values(array_map(
            fn (array $link): array => ['label' => $link[1], 'icon' => $link[2], 'url' => $link[3](), 'badge' => $link[4]],
            array_filter($candidates, fn (array $link): bool => $link[0]),
        ));
    }
}
