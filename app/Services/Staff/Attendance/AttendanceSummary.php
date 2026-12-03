<?php

declare(strict_types=1);

namespace App\Services\Staff\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\PublicHoliday;
use App\Services\Staff\Roster;
use App\Services\Staff\RosterDay;
use Carbon\CarbonImmutable;

/**
 * WFM-07: THE attendance figures for an employee over any period (a month, a week, a custom range).
 * Every screen, report and export that shows attendance uses this one service, so the numbers always agree.
 *
 * Rules:
 * - A day worked is a distinct date with verified attendance (Worked, Late or Present). Several clockings
 *   on one date are still one day. Scheduled days are never used instead of real attendance.
 * - Scheduled figures come from the roster as it was on each date, so later timetable changes do not
 *   rewrite history.
 * - Hours are only counted where there is a real clock-in and clock-out. No clock-out, lunch or overtime
 *   is ever invented.
 * - Days after "today" are not counted as absent; only their scheduled figures are given.
 */
class AttendanceSummary
{
    public function __construct(private readonly Roster $roster) {}

    /**
     * @return array{
     *     from: string, until: string,
     *     scheduled_days: int, days_worked: int, scheduled_days_attended: int, unscheduled_days_worked: int,
     *     days_absent: int, days_off: int, leave_days: int, sick_days: int, public_holidays_worked: int,
     *     late_arrivals: int, late_minutes: int, early_departures: int, early_minutes: int,
     *     scheduled_minutes: int, verified_minutes: int, days_without_hours: int,
     *     missing_records: int, pending_review: int, exceptions: int
     * }
     */
    public function forEmployee(Employee $employee, CarbonImmutable $from, CarbonImmutable $until, ?CarbonImmutable $today = null): array
    {
        $from = CarbonImmutable::parse($from->toDateString(), 'Africa/Johannesburg');
        $until = CarbonImmutable::parse($until->toDateString(), 'Africa/Johannesburg');
        $today = CarbonImmutable::parse(($today ?? CarbonImmutable::now('Africa/Johannesburg'))->toDateString(), 'Africa/Johannesburg');

        $days = AttendanceDay::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('work_date', [$from->toDateString(), $until->toDateString()])
            ->get()
            ->keyBy(fn (AttendanceDay $day): string => $day->work_date->toDateString());
        $holidays = PublicHoliday::query()
            ->whereBetween('date', [$from->toDateString(), $until->toDateString()])
            ->pluck('date')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())
            ->flip();

        $summary = [
            'from' => $from->toDateString(), 'until' => $until->toDateString(),
            'scheduled_days' => 0, 'days_worked' => 0, 'scheduled_days_attended' => 0, 'unscheduled_days_worked' => 0,
            'days_absent' => 0, 'days_off' => 0, 'leave_days' => 0, 'sick_days' => 0, 'public_holidays_worked' => 0,
            'late_arrivals' => 0, 'late_minutes' => 0, 'early_departures' => 0, 'early_minutes' => 0,
            'scheduled_minutes' => 0, 'verified_minutes' => 0, 'days_without_hours' => 0,
            'missing_records' => 0, 'pending_review' => 0, 'exceptions' => 0,
        ];

        for ($date = $from; $date->lessThanOrEqualTo($until); $date = $date->addDay()) {
            $key = $date->toDateString();
            $rosterDay = $this->roster->dayFor($employee, $date);
            $record = $days->get($key);
            $status = $record?->status;
            $attended = $status?->countsAsAttended() ?? false;

            if ($rosterDay->isWorking()) {
                $summary['scheduled_days']++;
                $period = $rosterDay->shift->periodOn($date);
                $summary['scheduled_minutes'] += (int) $period['start']->diffInMinutes($period['end']);
            } elseif ($rosterDay->kind === RosterDay::LEAVE) {
                $rosterDay->leave?->type === LeaveType::Sick ? $summary['sick_days']++ : $summary['leave_days']++;
            } elseif (! $attended) {
                $summary['days_off']++;
            }

            if ($attended) {
                $summary['days_worked']++;
                $rosterDay->isWorking() ? $summary['scheduled_days_attended']++ : $summary['unscheduled_days_worked']++;

                if ($holidays->has($key)) {
                    $summary['public_holidays_worked']++;
                }

                if ($record->first_in !== null && $record->last_out !== null) {
                    $summary['verified_minutes'] += $record->minutes_worked;
                } else {
                    $summary['days_without_hours']++;
                }
            }

            if ($record !== null && $record->late_minutes > 0 && $attended) {
                $summary['late_arrivals']++;
                $summary['late_minutes'] += $record->late_minutes;
            }

            if ($record !== null && $record->early_leave_minutes > 0) {
                $summary['early_departures']++;
                $summary['early_minutes'] += $record->early_leave_minutes;
            }

            if ($date->greaterThanOrEqualTo($today)) {
                continue;
            }

            match ($status) {
                AttendanceStatus::Absent => $summary['days_absent']++,
                AttendanceStatus::Incomplete => $summary['missing_records']++,
                AttendanceStatus::PendingReview => $summary['pending_review']++,
                default => null,
            };

            // A scheduled day in the past that was never worked out yet (no record at all).
            if ($record === null && $rosterDay->isWorking()) {
                $summary['missing_records']++;
            }
        }

        $summary['exceptions'] = $summary['days_absent'] + $summary['missing_records'] + $summary['pending_review']
            + $summary['late_arrivals'] + $summary['early_departures'];

        return $summary;
    }

    /**
     * The month's figures for every employee who was employed in it, ordered by name.
     *
     * @return list<array{employee: Employee, summary: array<string, int|string>}>
     */
    public function forMonth(int $year, int $month, ?CarbonImmutable $today = null): array
    {
        $from = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'Africa/Johannesburg');

        return $this->forPeriod($from, $from->endOfMonth()->startOfDay(), $today);
    }

    /**
     * Any period's figures (a day, a week, a month) for every employee employed in it, ordered by name.
     *
     * @return list<array{employee: Employee, summary: array<string, int|string>}>
     */
    public function forPeriod(CarbonImmutable $from, CarbonImmutable $until, ?CarbonImmutable $today = null): array
    {
        $from = CarbonImmutable::parse($from->toDateString(), 'Africa/Johannesburg');
        $until = CarbonImmutable::parse($until->toDateString(), 'Africa/Johannesburg');

        return Employee::query()
            ->with('department')
            ->where(fn ($query) => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', $until->toDateString()))
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from->toDateString()))
            ->orderBy('full_name')
            ->get()
            ->map(fn (Employee $employee): array => ['employee' => $employee, 'summary' => $this->forEmployee($employee, $from, $until, $today)])
            ->all();
    }

    /**
     * Human labels for the summary keys, in report order.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return [
            'scheduled_days' => 'Scheduled days',
            'days_worked' => 'Days worked',
            'scheduled_days_attended' => 'Scheduled days attended',
            'unscheduled_days_worked' => 'Unscheduled days worked',
            'days_absent' => 'Days absent',
            'days_off' => 'Days off',
            'leave_days' => 'Leave days',
            'sick_days' => 'Sick days',
            'public_holidays_worked' => 'Public holidays worked',
            'late_arrivals' => 'Late arrivals',
            'late_minutes' => 'Late minutes',
            'early_departures' => 'Early departures',
            'early_minutes' => 'Early departure minutes',
            'scheduled_minutes' => 'Scheduled minutes',
            'verified_minutes' => 'Verified minutes worked',
            'days_without_hours' => 'Days attended without hours (one clocking)',
            'missing_records' => 'Missing or incomplete records',
            'pending_review' => 'Waiting for review',
            'exceptions' => 'Exceptions',
        ];
    }
}
