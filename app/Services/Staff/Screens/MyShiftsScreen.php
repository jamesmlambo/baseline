<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Models\User;
use App\Services\Staff\Roster;
use App\Services\Staff\RosterDay;
use Carbon\CarbonImmutable;

/**
 * MP-08 / EMP-03: the person's own shifts for the next two weeks, as on the staff website's My shifts.
 */
final class MyShiftsScreen extends StaffAppScreen
{
    public function __construct(private readonly Roster $roster) {}

    public function key(): string
    {
        return 'my-shifts';
    }

    public function build(User $user): StaffScreen
    {
        $employee = $user->employee()->firstOrFail();
        $days = $this->roster->daysFor($employee, CarbonImmutable::today('Africa/Johannesburg'), 14);
        $working = array_values(array_filter($days, fn (RosterDay $day): bool => $day->isWorking()));

        return (new StaffScreen('My shifts', 'The next two weeks'))
            ->stats([
                ['label' => 'Shifts', 'value' => (string) count($working)],
                ['label' => 'Days off', 'value' => (string) (count($days) - count($working))],
            ])
            ->list(array_map(fn (RosterDay $day): array => [
                'id' => $day->date->toDateString(),
                'title' => $day->date->isToday() ? 'Today' : $day->date->format('D j M'),
                'subtitle' => $day->label(),
                'meta' => $day->breakLabel(),
                'icon' => $day->isWorking() ? 'clock' : 'sun',
                'highlight' => $day->date->isToday(),
                'muted' => ! $day->isWorking(),
            ], $days), empty: 'No shifts planned yet.');
    }
}
