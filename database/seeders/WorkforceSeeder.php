<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\EmployeeStatus;
use App\Models\Department;
use App\Models\Employee;
use App\Models\WorkSchedule;
use App\Services\Staff\WorkSchedules;
use Illuminate\Database\Seeder;

/**
 * WFM-03: the seven Lodge@Nyala employees as supplied by the client on 2 Dec 2026, their departments and
 * their timetables as DRAFT work schedules (management chooses the start date and duration, then publishes).
 *
 * Idempotent: an employee who already exists (matched by first name or full name) is reused, never
 * duplicated, and keeps everything already on file; a draft is only added for someone with no timetable yet.
 * Nothing that was not supplied is invented: no surnames (except Salewe), emails, phone numbers, birthdays,
 * start dates, device IDs or lunch durations. All of it stays editable in the admin.
 */
class WorkforceSeeder extends Seeder
{
    /**
     * Times are "start–finish" per weekday (1 = Monday … 7 = Sunday); days not listed are off.
     *
     * @var list<array{first: string, surname: ?string, department: ?string, notes: ?string, days: array<int, array{0: string, 1: string}>, lunch?: string}>
     */
    public const STAFF = [
        [
            'first' => 'Lehlohonolo', 'surname' => null, 'department' => 'Housekeeping and Laundry',
            'notes' => 'Cleans the massage room at about 07:30 on working days. Laundry Wednesday and Saturday; housekeeping or laundry on Sunday and Monday (swaps with Valencia when required). Tuesday duty to be confirmed.',
            'days' => [1 => ['07:30', '16:00'], 2 => ['07:30', '16:00'], 3 => ['07:30', '16:00'], 6 => ['07:30', '16:00'], 7 => ['07:30', '16:00']],
        ],
        [
            'first' => 'Valencia', 'surname' => null, 'department' => 'Housekeeping and Laundry',
            'notes' => 'Laundry Thursday, Friday and Saturday; laundry or housekeeping on Sunday and Monday (swaps with Lehlohonolo when required).',
            'days' => [1 => ['08:00', '16:00'], 4 => ['08:00', '16:00'], 5 => ['08:00', '16:00'], 6 => ['08:00', '16:00'], 7 => ['08:00', '16:00']],
        ],
        [
            'first' => 'Keneuoe', 'surname' => 'Salewe', 'department' => 'Housekeeping',
            'notes' => 'Rooms 6, 3, 2, 11, 9, 12, Villa and 18. Lunch starts at 15:00 (duration to be confirmed).',
            'days' => [2 => ['09:00', '16:00'], 3 => ['09:00', '16:00'], 4 => ['09:00', '16:00'], 5 => ['09:00', '16:00'], 6 => ['09:00', '16:00']],
            'lunch' => '15:00',
        ],
        [
            'first' => 'Thato', 'surname' => null, 'department' => 'Housekeeping',
            'notes' => 'Rooms 4, 5, 7, 16, 1, 8, 10 and Honeymoon. Lunch starts at 15:00 (duration to be confirmed).',
            'days' => [2 => ['09:00', '16:00'], 3 => ['09:00', '16:00'], 4 => ['09:00', '16:00'], 5 => ['09:00', '16:00'], 6 => ['09:00', '16:00']],
            'lunch' => '15:00',
        ],
        [
            'first' => 'Thabo', 'surname' => null, 'department' => 'Maintenance',
            'notes' => 'Responsible for the 19 room maintenance duties.',
            'days' => [1 => ['08:00', '15:00'], 2 => ['08:00', '15:00'], 3 => ['08:00', '15:00'], 4 => ['08:00', '15:00'], 5 => ['08:00', '15:00'], 6 => ['12:00', '20:00']],
        ],
        [
            'first' => 'Isaac', 'surname' => null, 'department' => 'General Services',
            'notes' => 'Department provisional. Confirmed duty: pressure washing (locations and other duties to be supplied).',
            'days' => [1 => ['10:00', '17:00'], 2 => ['10:00', '17:00'], 3 => ['10:00', '17:00'], 4 => ['10:00', '17:00'], 5 => ['10:00', '17:00'], 6 => ['08:00', '15:00']],
        ],
        [
            'first' => 'Sandile', 'surname' => null, 'department' => null,
            'notes' => 'Department and duties to be supplied.',
            'days' => [3 => ['08:00', '17:00'], 4 => ['08:00', '17:00'], 5 => ['08:00', '17:00'], 6 => ['10:00', '20:00']],
        ],
    ];

    public function run(): void
    {
        $schedules = app(WorkSchedules::class);

        foreach (self::STAFF as $person) {
            $department = $person['department'] !== null ? Department::query()->firstOrCreate(['name' => $person['department']]) : null;
            $fullName = trim($person['first'].' '.($person['surname'] ?? ''));

            $employee = Employee::query()
                ->where(fn ($query) => $query->whereRaw('lower(first_name) = ?', [strtolower($person['first'])])
                    ->orWhereRaw('lower(full_name) = ?', [strtolower($fullName)])
                    ->orWhereRaw('lower(full_name) = ?', [strtolower($person['first'])]))
                ->where('is_demo', false)
                ->first();

            if ($employee === null) {
                $employee = Employee::query()->create([
                    'first_name' => $person['first'],
                    'surname' => $person['surname'],
                    'full_name' => $fullName,
                    'department_id' => $department?->id,
                    'status' => EmployeeStatus::Active,
                    'notes' => $person['notes'],
                ]);
            }

            if (WorkSchedule::query()->where('employee_id', $employee->id)->exists()) {
                continue;
            }

            $days = [];

            foreach ($person['days'] as $weekday => [$start, $end]) {
                $days[$weekday] = ['starts_at' => $start, 'ends_at' => $end, 'break_starts_at' => $person['lunch'] ?? null, 'break_minutes' => null];
            }

            $schedules->draft($employee, "{$person['first']} — supplied timetable", $days, notes: 'Timetable supplied on 2 Dec 2026. Choose the start date and how long it repeats, then publish.');
        }
    }
}
