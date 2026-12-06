<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Enums\TaskStatus;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * WFM-15/16: what the "What I Am Doing" screen lists, shared by the staff website and the apps.
 */
final class WorkdayOverview
{
    public function __construct(private readonly RoomResponsibilities $responsibilities) {}

    /**
     * Open tasks assigned to this person that are due by the end of the day (or have no due time), most urgent first.
     *
     * @return Collection<int, Task>
     */
    public function todaysTasks(User $user, CarbonImmutable $today): Collection
    {
        return Task::query()
            ->where('assigned_to', $user->getKey())
            ->whereIn('status', TaskStatus::openCases())
            ->where(fn ($query) => $query->whereNull('due_at')->orWhere('due_at', '<=', $today->endOfDay()))
            ->with('room')
            ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
            ->orderByRaw('due_at is null, due_at')
            ->limit(30)
            ->get();
    }

    /**
     * Rooms the person looks after today (shown first), then every other room.
     *
     * @return array{mine: Collection<int, Room>, others: Collection<int, Room>}
     */
    public function rooms(Employee $employee, CarbonImmutable $today): array
    {
        $mine = $this->responsibilities->roomsFor($employee, $today);
        $others = Room::query()->where('is_active', true)->whereNotIn('id', $mine->pluck('id'))->orderBy('name')->get();

        return ['mine' => $mine->sortBy('name')->values(), 'others' => $others];
    }
}
