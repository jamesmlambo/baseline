<?php

declare(strict_types=1);

namespace App\Filament\Staff\Widgets;

use App\Enums\TaskStatus;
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
use App\Models\Task;
use App\Models\WorkActivity;
use App\Services\Messaging\StaffMessages;
use App\Services\Staff\Roster;
use App\Services\Staff\RosterDay;
use App\Services\Workforce\WorkActivities;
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
        return CarbonImmutable::today('Africa/Johannesburg');
    }

    public function employee(): ?Employee
    {
        return auth()->user()?->employee()->first();
    }

    public function rosterDay(): ?RosterDay
    {
        $employee = $this->employee();

        return $employee !== null ? app(Roster::class)->dayFor($employee, $this->today()) : null;
    }

    public function attendance(): ?AttendanceDay
    {
        $employee = $this->employee();

        return $employee !== null ? AttendanceDay::query()->where('employee_id', $employee->id)->whereDate('work_date', $this->today()->toDateString())->first() : null;
    }

    public function activity(): ?WorkActivity
    {
        $employee = $this->employee();

        return $employee !== null ? app(WorkActivities::class)->running($employee) : null;
    }

    /**
     * @return array{open: int, in_progress: int, done: int}
     */
    public function taskCounts(): array
    {
        $mine = fn () => Task::query()->where('assigned_to', auth()->id());
        $endOfToday = $this->today()->endOfDay();

        return [
            'open' => $mine()->open()->where(fn ($due) => $due->whereNull('due_at')->orWhere('due_at', '<=', $endOfToday))->count(),
            'in_progress' => $mine()->where('status', TaskStatus::InProgress)->count(),
            'done' => $mine()->where('status', TaskStatus::Done)->where('completed_at', '>=', $this->today()->startOfDay())->count(),
        ];
    }

    public function unreadMessages(): int
    {
        return app(StaffMessages::class)->unreadCount(auth()->user());
    }

    /**
     * The screens this person can open, as big links.
     *
     * @return list<array{label: string, icon: string, url: string, badge: ?string}>
     */
    public function links(): array
    {
        $unread = $this->unreadMessages();
        $candidates = [
            [WhatIAmDoing::canAccess(), 'What I Am Doing', 'heroicon-o-play-circle', fn (): string => WhatIAmDoing::getUrl(), null],
            [MyTaskResource::canAccess(), 'My tasks', 'heroicon-o-clipboard-document-list', fn (): string => MyTaskResource::getUrl('index'), MyTaskResource::getNavigationBadge()],
            [Messages::canAccess(), 'Messages', 'heroicon-o-chat-bubble-left-right', fn (): string => Messages::getUrl(), $unread > 0 ? (string) $unread : null],
            [MyShifts::canAccess(), 'My shifts', 'heroicon-o-calendar-days', fn (): string => MyShifts::getUrl(), null],
            [MyAttendanceResource::canAccess(), 'My attendance', 'heroicon-o-clock', fn (): string => MyAttendanceResource::getUrl('index'), null],
            [MyLeaveResource::canAccess(), 'My leave', 'heroicon-o-sun', fn (): string => MyLeaveResource::getUrl('index'), null],
            [InspectionToDoResource::canAccess(), 'Inspections', 'heroicon-o-magnifying-glass', fn (): string => InspectionToDoResource::getUrl('index'), null],
            [KitchenTicketResource::canAccess(), 'Kitchen', 'heroicon-o-fire', fn (): string => KitchenTicketResource::getUrl('index'), null],
            [StaffStockResource::canAccess(), 'Stock', 'heroicon-o-archive-box', fn (): string => StaffStockResource::getUrl('index'), null],
            [MyProfile::canAccess(), 'My details', 'heroicon-o-identification', fn (): string => MyProfile::getUrl(), null],
        ];

        return array_values(array_map(
            fn (array $link): array => ['label' => $link[1], 'icon' => $link[2], 'url' => $link[3](), 'badge' => $link[4]],
            array_filter($candidates, fn (array $link): bool => $link[0]),
        ));
    }
}
