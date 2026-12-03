<?php

declare(strict_types=1);

namespace App\Services\Workforce;

use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\Room;
use App\Services\Staff\Roster;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * WFM-12: who looks after which room. A room responsibility is a duty for a room-cleaning task definition
 * on a room (e.g. Room 6 → Keneuoe Salewe). It is not ownership — it can be handed over for a day, a
 * period or for good — and it does not mean the room is cleaned every day: cleaning tasks still come
 * from check-outs, deep cleans, stay-overs and management. When such a task is created for the room, it
 * goes to the responsible person if they are working that day; otherwise it is left for management.
 */
class RoomResponsibilities
{
    public function __construct(private readonly Roster $roster) {}

    /**
     * Room-responsibility duties active on a date (room cleaning definitions with a room).
     *
     * @return Collection<int, DutyAssignment>
     */
    public function dutiesOn(CarbonImmutable $date, ?int $roomId = null): Collection
    {
        return DutyAssignment::query()
            ->activeOn($date)
            ->whereNotNull('room_id')
            ->when($roomId !== null, fn ($query) => $query->where('room_id', $roomId))
            ->whereHas('definition', fn ($query) => $query->whereIn('task_type', self::cleaningTypes()))
            ->with(['definition', 'employee.user', 'room'])
            ->orderBy('id')
            ->get();
    }

    /**
     * The person responsible for a room on a date (after hand-overs), whether or not they are working.
     */
    public function holderFor(int $roomId, CarbonImmutable $date): ?Employee
    {
        return $this->dutiesOn($date, $roomId)->first()?->holderOn($date);
    }

    /**
     * The login of the responsible person if they are working that day, else null (left for management).
     */
    public function userOnDutyFor(int $roomId, CarbonImmutable $date): ?int
    {
        $holder = $this->holderFor($roomId, $date);

        if ($holder === null || $holder->user_id === null || ! $this->roster->dayFor($holder, $date)->isWorking()) {
            return null;
        }

        return $holder->user_id;
    }

    /**
     * Rooms an employee is responsible for on a date (shown first in "What I Am Doing").
     *
     * @return Collection<int, Room>
     */
    public function roomsFor(Employee $employee, CarbonImmutable $date): Collection
    {
        return $this->dutiesOn($date)
            ->filter(fn (DutyAssignment $duty): bool => $duty->holderOn($date)?->is($employee) ?? false)
            ->map(fn (DutyAssignment $duty): Room => $duty->room)
            ->unique('id')
            ->values();
    }

    /**
     * Task types that clean a guest room.
     *
     * @return list<string>
     */
    public static function cleaningTypes(): array
    {
        return ['daily_clean', 'light_refresh', 'checkout_clean', 'deep_clean'];
    }
}
