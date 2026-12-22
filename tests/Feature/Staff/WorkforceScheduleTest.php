<?php

declare(strict_types=1);

require_once __DIR__.'/StaffTestHelpers.php';

use App\Enums\AttendanceStatus;
use App\Enums\EmployeeStatus;
use App\Enums\ScheduleRecurrence;
use App\Enums\StaffRole;
use App\Filament\Resources\Employees\Pages\ManageEmployees;
use App\Filament\Resources\WorkSchedules\Pages\CreateWorkSchedule;
use App\Filament\Resources\WorkSchedules\Pages\EditWorkSchedule;
use App\Models\AttendanceDay;
use App\Models\Employee;
use App\Models\WorkSchedule;
use App\Notifications\StaffAlert;
use App\Services\Staff\Attendance\AttendanceCalculator;
use App\Services\Staff\EmployeeProfiles;
use App\Services\Staff\Roster;
use App\Services\Staff\StaffAccounts;
use App\Services\Staff\WorkSchedules;
use Database\Seeders\WorkforceSeeder;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(sast('2027-06-14 10:00')); // a Monday
});

/**
 * Publishes every seeded draft from the given Monday, until changed.
 */
function publishSuppliedTimetables(string $from = '2027-06-21'): void
{
    $admin = staffUser(StaffRole::Administrator);

    WorkSchedule::query()->each(function (WorkSchedule $schedule) use ($from, $admin): void {
        $schedule->forceFill(['effective_from' => $from, 'recurrence' => ScheduleRecurrence::Indefinite])->save();
        app(WorkSchedules::class)->publish($schedule, $admin);
    });
}

function employeeNamed(string $firstName): Employee
{
    return Employee::query()->where('first_name', $firstName)->sole();
}

// --- Staff set-up (WFM-03) ------------------------------------------------------------------

it('WFM-03 sets up the employees once, reusing an existing record and inventing nothing', function (): void {
    $existing = Employee::query()->create(['full_name' => 'Thabo', 'status' => EmployeeStatus::Active, 'notes' => 'Already here']);

    $this->seed(WorkforceSeeder::class);
    $this->seed(WorkforceSeeder::class);

    expect(Employee::query()->count())->toBe(7)
        ->and(WorkSchedule::query()->count())->toBe(5)
        ->and(Employee::query()->whereIn('first_name', ['Valencia', 'Sandile'])->exists())->toBeFalse()
        ->and(employeeNamed('Simon')->department_id)->toBeNull()
        ->and(employeeNamed('Tumi')->status)->toBe(EmployeeStatus::Active)
        ->and($existing->fresh()->notes)->toBe('Already here')
        ->and(employeeNamed('Keneuoe')->full_name)->toBe('Keneuoe Salewe')
        ->and(Employee::query()->whereNotNull('phone')->orWhereNotNull('date_of_birth')->orWhereNotNull('user_id')->count())->toBe(0)
        ->and(WorkSchedule::query()->whereNotNull('effective_from')->count())->toBe(0);
});

it('WFM-03 configures the supplied weekly hours: 197.5 in total before breaks', function (): void {
    $this->seed(WorkforceSeeder::class);

    $hours = WorkSchedule::query()->with('employee')->get()
        ->mapWithKeys(fn (WorkSchedule $schedule): array => [$schedule->employee->first_name => $schedule->weeklyMinutes() / 60]);

    expect($hours->all())->toEqual([
        'Lehlohonolo' => 42.5, 'Keneuoe' => 35, 'Thato' => 35, 'Thabo' => 43, 'Isaac' => 42,
    ])->and($hours->sum())->toEqual(197.5);
});

it('WFM-03 gives the supplied staffing levels per weekday once the timetables are published', function (): void {
    $this->seed(WorkforceSeeder::class);
    publishSuppliedTimetables();

    $roster = app(Roster::class);
    $week = collect(range(0, 6))->map(fn (int $offset): int => Employee::query()->get()
        ->filter(fn (Employee $employee): bool => $roster->dayFor($employee, sast('2027-06-21')->addDays($offset))->isWorking())
        ->count());

    // Monday … Sunday
    expect($week->all())->toBe([3, 5, 5, 4, 4, 5, 1]);
});

it('WFM-03 has the right Saturday hours for Thabo and Isaac, and the 15:00 lunch for Salewe and Thato', function (): void {
    $this->seed(WorkforceSeeder::class);
    publishSuppliedTimetables();
    $saturday = sast('2027-06-26');
    $roster = app(Roster::class);

    expect($roster->dayFor(employeeNamed('Thabo'), $saturday)->shift->timesLabel())->toBe('12:00–20:00')
        ->and($roster->dayFor(employeeNamed('Isaac'), $saturday)->shift->timesLabel())->toBe('08:00–15:00')
        ->and($roster->dayFor(employeeNamed('Keneuoe'), $saturday)->breakLabel())->toBe('Lunch from 15:00')
        ->and($roster->dayFor(employeeNamed('Thato'), $saturday)->breakMinutes)->toBeNull();
});

// --- Timetables (WFM-04) ---------------------------------------------------------------------

it('WFM-04 repeats a timetable for one month, two months or a custom number of weeks', function (ScheduleRecurrence $recurrence, ?int $count, string $lastDay): void {
    $employee = activeEmployee();
    $schedule = app(WorkSchedules::class)->draft($employee, 'Test', [1 => ['starts_at' => '08:00', 'ends_at' => '16:00']]);
    $schedule->forceFill(['effective_from' => '2027-06-21', 'recurrence' => $recurrence, 'recurrence_count' => $count])->save();

    app(WorkSchedules::class)->publish($schedule, staffUser(StaffRole::Manager));
    $roster = app(Roster::class);

    expect($schedule->fresh()->effective_until->toDateString())->toBe($lastDay)
        ->and($roster->dayFor($employee->fresh(), sast($lastDay)->startOfWeek())->isWorking())->toBeTrue()
        ->and($roster->dayFor($employee->fresh(), sast($lastDay)->addWeek()->startOfWeek())->isWorking())->toBeFalse();
})->with([
    'one month' => [ScheduleRecurrence::OneMonth, null, '2027-07-20'],
    'two months' => [ScheduleRecurrence::TwoMonths, null, '2027-08-20'],
    'three weeks' => [ScheduleRecurrence::CustomWeeks, 3, '2027-07-11'],
]);

it('WFM-04 lets a temporary timetable apply for its period, then the permanent one carries on', function (): void {
    $employee = activeEmployee();
    $manager = staffUser(StaffRole::Manager);
    $service = app(WorkSchedules::class);

    $permanent = $service->draft($employee, 'Normal', [1 => ['starts_at' => '08:00', 'ends_at' => '16:00'], 2 => ['starts_at' => '08:00', 'ends_at' => '16:00']]);
    $permanent->forceFill(['effective_from' => '2027-06-14'])->save();
    $service->publish($permanent, $manager);

    $temporary = $service->draft($employee, 'Cover week', [2 => ['starts_at' => '12:00', 'ends_at' => '20:00']]);
    $temporary->forceFill(['kind' => WorkSchedule::TEMPORARY, 'effective_from' => '2027-06-21', 'recurrence' => ScheduleRecurrence::OneWeek])->save();
    $service->publish($temporary, $manager);

    $roster = app(Roster::class);
    $employee = $employee->fresh();

    expect($roster->dayFor($employee, sast('2027-06-21'))->isWorking())->toBeFalse()           // Monday off during the temporary week
        ->and($roster->dayFor($employee, sast('2027-06-22'))->shift->timesLabel())->toBe('12:00–20:00')
        ->and($roster->dayFor($employee, sast('2027-06-28'))->shift->timesLabel())->toBe('08:00–16:00') // back to normal
        ->and($roster->dayFor($employee, sast('2027-06-15'))->shift->timesLabel())->toBe('08:00–16:00');
});

it('WFM-04 keeps the past: a new permanent timetable only changes days from its start date', function (): void {
    $employee = activeEmployee();
    $manager = staffUser(StaffRole::Manager);
    $service = app(WorkSchedules::class);

    $first = $service->draft($employee, 'Old', [1 => ['starts_at' => '08:00', 'ends_at' => '16:00']]);
    $first->forceFill(['effective_from' => '2027-06-14'])->save();
    $service->publish($first, $manager);

    $this->travelTo(sast('2027-07-01 09:00'));
    $second = $service->copy($first->fresh(), $manager);
    $second->forceFill(['effective_from' => '2027-07-05', 'days' => [['weekday' => 1, 'starts_at' => '10:00', 'ends_at' => '18:00']]])->save();
    $service->publish($second, $manager);

    $roster = app(Roster::class);

    expect($roster->dayFor($employee->fresh(), sast('2027-06-28'))->shift->timesLabel())->toBe('08:00–16:00')
        ->and($roster->dayFor($employee->fresh(), sast('2027-07-05'))->shift->timesLabel())->toBe('10:00–18:00')
        ->and(fn () => $service->publish($first->fresh(), $manager))->toThrow(InvalidArgumentException::class);
});

it('WFM-04 refuses to publish a timetable that starts in the past, has no start date, or overlaps another temporary one', function (): void {
    $employee = activeEmployee();
    $manager = staffUser(StaffRole::Manager);
    $service = app(WorkSchedules::class);
    $draft = fn (array $values): WorkSchedule => tap($service->draft($employee, 'X', [1 => ['starts_at' => '08:00', 'ends_at' => '16:00']]), fn (WorkSchedule $schedule) => $schedule->forceFill($values)->save());

    expect(fn () => $service->publish($draft([]), $manager))->toThrow(InvalidArgumentException::class, 'Choose the date')
        ->and(fn () => $service->publish($draft(['effective_from' => '2027-06-01']), $manager))->toThrow(InvalidArgumentException::class, 'past');

    $service->publish($draft(['kind' => WorkSchedule::TEMPORARY, 'effective_from' => '2027-06-21', 'recurrence' => ScheduleRecurrence::OneWeek]), $manager);

    expect(fn () => $service->publish($draft(['kind' => WorkSchedule::TEMPORARY, 'effective_from' => '2027-06-25', 'recurrence' => ScheduleRecurrence::OneWeek]), $manager))
        ->toThrow(InvalidArgumentException::class, 'already covers')
        ->and(fn () => $service->publish($draft(['kind' => WorkSchedule::TEMPORARY, 'effective_from' => '2027-07-01']), $manager))
        ->toThrow(InvalidArgumentException::class, 'needs an end')
        ->and(fn () => $service->publish($draft(['effective_from' => '2027-07-01']), staffUser(StaffRole::HousekeepingWorker)))
        ->toThrow(AuthorizationException::class);
});

it('WFM-04 builds a timetable from ticked days in the admin screen', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Administrator));
    $employee = activeEmployee();

    Livewire::test(CreateWorkSchedule::class)
        ->fillForm([
            'employee_id' => $employee->id,
            'name' => 'Weekend shift',
            'kind' => WorkSchedule::PERMANENT,
            'day_6_works' => true, 'day_6_starts_at' => '12:00', 'day_6_ends_at' => '20:00',
            'day_7_works' => true, 'day_7_starts_at' => '08:00', 'day_7_ends_at' => '14:00', 'day_7_break_starts_at' => '11:00', 'day_7_break_minutes' => 30,
            'recurrence' => ScheduleRecurrence::Indefinite->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $schedule = WorkSchedule::query()->sole();

    expect($schedule->status)->toBe(WorkSchedule::DRAFT)
        ->and($schedule->weeklyMinutes())->toBe(14 * 60)
        ->and($schedule->workingDays()[7]['break_minutes'])->toBe(30);
});

// --- Changing a published timetable (WFM-22) -------------------------------------------------

/**
 * A published permanent timetable: Monday and Tuesday 08:00–16:00 from Monday 14 June 2027.
 */
function publishedTimetable(Employee $employee): WorkSchedule
{
    $service = app(WorkSchedules::class);
    $schedule = $service->draft($employee, 'Supplied timetable', [1 => ['starts_at' => '08:00', 'ends_at' => '16:00'], 2 => ['starts_at' => '08:00', 'ends_at' => '16:00']]);
    $schedule->forceFill(['effective_from' => '2027-06-14'])->save();

    return $service->publish($schedule, staffUser(StaffRole::Manager));
}

it('WFM-22 changes a published timetable\'s days and times from a date, keeping earlier days as they were', function (): void {
    $employee = activeEmployee(staffUser(StaffRole::HousekeepingWorker));
    $schedule = publishedTimetable($employee);
    Notification::fake();

    app(WorkSchedules::class)->revise($schedule, [
        'name' => 'Valencia hours',
        'days' => [['weekday' => 1, 'starts_at' => '08:00', 'ends_at' => '16:00'], ['weekday' => 4, 'starts_at' => '09:00', 'ends_at' => '17:00']],
    ], sast('2027-06-21'), staffUser(StaffRole::Manager));

    $roster = app(Roster::class);
    $employee = $employee->fresh();

    expect($roster->dayFor($employee, sast('2027-06-15'))->shift->timesLabel())->toBe('08:00–16:00')   // Tuesday before the change
        ->and($roster->dayFor($employee, sast('2027-06-22'))->isWorking())->toBeFalse()                 // Tuesday after: now off
        ->and($roster->dayFor($employee, sast('2027-06-24'))->shift->timesLabel())->toBe('09:00–17:00') // new Thursday
        ->and($roster->dayFor($employee, sast('2027-06-21'))->shift->timesLabel())->toBe('08:00–16:00')
        ->and($schedule->fresh()->name)->toBe('Valencia hours')
        ->and($schedule->fresh()->status)->toBe(WorkSchedule::PUBLISHED);

    Notification::assertSentTo($employee->user, StaffAlert::class);
    expect(Activity::query()->where('event', 'schedule_revised')->sole()->properties['from'])->toBe('2027-06-21');
});

it('WFM-22 moves a published timetable\'s start earlier and works out the attendance of those days again', function (): void {
    $this->travelTo(sast('2027-06-16 23:00')); // Wednesday evening
    $employee = activeEmployee();
    $service = app(WorkSchedules::class);
    $schedule = $service->draft($employee, 'Supplied timetable', [2 => ['starts_at' => '08:00', 'ends_at' => '16:00']]);
    $schedule->forceFill(['effective_from' => '2027-06-21'])->save();
    $service->publish($schedule, staffUser(StaffRole::Manager));
    app(AttendanceCalculator::class)->derive($employee, sast('2027-06-15'));

    expect(AttendanceDay::query()->sole()->status)->toBe(AttendanceStatus::OffDuty);

    $service->revise($schedule->fresh(), ['effective_from' => '2027-06-14'], sast('2027-06-14'), staffUser(StaffRole::Manager));

    expect(app(Roster::class)->dayFor($employee->fresh(), sast('2027-06-15'))->isWorking())->toBeTrue()
        ->and(AttendanceDay::query()->whereDate('work_date', '2027-06-15')->sole()->status)->toBe(AttendanceStatus::Absent)
        ->and($schedule->fresh()->effective_from->toDateString())->toBe('2027-06-14');
});

it('WFM-22 changes how long a timetable repeats, and ends it on a date', function (): void {
    $employee = activeEmployee();
    $schedule = publishedTimetable($employee);

    app(WorkSchedules::class)->revise($schedule, ['recurrence' => ScheduleRecurrence::UntilDate, 'effective_until' => '2027-06-30'], sast('2027-06-14'), staffUser(StaffRole::Manager));

    $roster = app(Roster::class);

    expect($roster->dayFor($employee->fresh(), sast('2027-06-29'))->isWorking())->toBeTrue()
        ->and($roster->dayFor($employee->fresh(), sast('2027-07-05'))->isWorking())->toBeFalse()
        ->and($schedule->fresh()->effective_until->toDateString())->toBe('2027-06-30');
});

it('WFM-22 refuses a later start, a timetable a later one replaced, and staff', function (): void {
    $employee = activeEmployee();
    $manager = staffUser(StaffRole::Manager);
    $service = app(WorkSchedules::class);
    $schedule = publishedTimetable($employee);

    expect(fn () => $service->revise($schedule->fresh(), ['effective_from' => '2027-06-28'], sast('2027-06-28'), $manager))
        ->toThrow(InvalidArgumentException::class, 'cannot start later')
        ->and(fn () => $service->revise($schedule->fresh(), ['name' => 'X'], sast('2027-06-21'), staffUser(StaffRole::HousekeepingWorker)))
        ->toThrow(AuthorizationException::class);

    $later = $service->copy($schedule->fresh(), $manager);
    $later->forceFill(['effective_from' => '2027-07-05'])->save();
    $service->publish($later, $manager);

    expect(fn () => $service->revise($schedule->fresh(), ['name' => 'X'], sast('2027-06-21'), $manager))
        ->toThrow(InvalidArgumentException::class, 'replaces this one');
});

it('WFM-22 edits a published timetable on the Timetables screen', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Administrator));
    $employee = activeEmployee();
    $schedule = publishedTimetable($employee);

    Livewire::test(EditWorkSchedule::class, ['record' => $schedule->getRouteKey()])
        ->assertOk()
        ->assertFormFieldIsDisabled('employee_id')
        ->assertSchemaStateSet(['changes_from' => '2027-06-14', 'day_1_works' => true])
        ->fillForm(['day_2_works' => false, 'day_7_works' => true, 'day_7_starts_at' => '07:30', 'day_7_ends_at' => '13:00', 'changes_from' => '2027-06-21'])
        ->call('save')
        ->assertHasNoFormErrors();

    $roster = app(Roster::class);

    expect($roster->dayFor($employee->fresh(), sast('2027-06-15'))->isWorking())->toBeTrue()
        ->and($roster->dayFor($employee->fresh(), sast('2027-06-22'))->isWorking())->toBeFalse()
        ->and($roster->dayFor($employee->fresh(), sast('2027-06-27'))->shift->timesLabel())->toBe('07:30–13:00');
});

// --- Profiles and accounts (WFM-01, WFM-02) ---------------------------------------------------

it('WFM-01 lets an employee complete their full name, birthday and address, approved by a manager', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user, 'Thato');

    app(EmployeeProfiles::class)->submit($employee, ['first_name' => 'Thato', 'surname' => 'Mokoena', 'date_of_birth' => '1995-03-02', 'residential_address' => '1 Demo Street'], null, $user);
    app(EmployeeProfiles::class)->approve($employee->fresh(), staffUser(StaffRole::Administrator));

    $employee = $employee->fresh();

    expect($employee->full_name)->toBe('Thato Mokoena')
        ->and($employee->date_of_birth)->toBe('1995-03-02')
        ->and(DB::table('employees')->where('id', $employee->id)->value('date_of_birth'))->not->toContain('1995')
        ->and($employee->missingProfileDetails())->toContain('Mobile number', 'Photo')
        ->and($employee->missingProfileDetails())->not->toContain('Surname');
});

it('WFM-01 does not let staff change their department, job title or status', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);

    expect(fn () => app(EmployeeProfiles::class)->submit($employee, ['job_title' => 'Manager', 'status' => 'inactive'], null, $user))
        ->toThrow(InvalidArgumentException::class, 'Nothing has changed');
});

it('WFM-02 invites an employee with a random password and a link to choose their own', function (): void {
    Notification::fake();
    $employee = activeEmployee(name: 'Sandile');

    $user = app(StaffAccounts::class)->invite($employee, 'Sandile@Example.test', StaffRole::HousekeepingWorker, staffUser(StaffRole::Administrator));

    expect($employee->fresh()->user_id)->toBe($user->id)
        ->and($user->email)->toBe('sandile@example.test')
        ->and($user->hasRole(StaffRole::HousekeepingWorker->value))->toBeTrue()
        ->and(Hash::check('password', $user->password))->toBeFalse();
    Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $notification): bool => str_contains($notification->url, '/staff/'));

    expect(fn () => app(StaffAccounts::class)->invite($employee->fresh(), 'other@example.test', StaffRole::HousekeepingWorker, staffUser(StaffRole::Administrator)))
        ->toThrow(InvalidArgumentException::class, 'already has a login')
        ->and(fn () => app(StaffAccounts::class)->invite(activeEmployee(name: 'X'), 'x@example.test', StaffRole::Owner, staffUser(StaffRole::Administrator)))
        ->toThrow(InvalidArgumentException::class);
});

it('WFM-02 sends an invitation from the Employees screen, and refuses an email another login already uses', function (): void {
    Notification::fake();
    $employee = activeEmployee(name: 'Valencia');
    $taken = activeEmployee(name: 'Thato');
    $existingLogin = staffUser(StaffRole::HousekeepingWorker);
    $this->actingAs(staffUser(StaffRole::Administrator));
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    Livewire::test(ManageEmployees::class)
        ->callTableAction('invite', $taken, ['email' => $existingLogin->email, 'role' => StaffRole::HousekeepingWorker->value])
        ->assertHasTableActionErrors(['email' => 'unique']);

    Livewire::test(ManageEmployees::class)
        ->callTableAction('invite', $employee, ['email' => 'valencia@example.test', 'role' => StaffRole::HousekeepingWorker->value])
        ->assertHasNoTableActionErrors();

    expect($employee->fresh()->user?->email)->toBe('valencia@example.test')
        ->and($taken->fresh()->user_id)->toBeNull();
});

it('WFM-03 puts the supplied timetables to use where they are still untouched drafts, from today, once', function (): void {
    $this->seed(WorkforceSeeder::class);
    $dated = WorkSchedule::query()->where('employee_id', employeeNamed('Isaac')->id)->sole();
    $dated->forceFill(['effective_from' => '2027-07-01'])->save();
    staffUser(StaffRole::Administrator);
    $publish = require database_path('migrations/2026_12_23_100006_publish_supplied_staff_timetables.php');

    $publish->up();
    $publish->up();

    $thato = app(Roster::class)->dayFor(employeeNamed('Thato'), sast('2027-06-15'));
    expect(WorkSchedule::query()->where('status', WorkSchedule::PUBLISHED)->count())->toBe(4)
        ->and(WorkSchedule::query()->where('status', WorkSchedule::PUBLISHED)->pluck('effective_from')->map->toDateString()->unique()->all())->toBe(['2027-06-14'])
        ->and($dated->fresh()->status)->toBe(WorkSchedule::DRAFT)
        ->and($thato->kind)->toBe('working')
        ->and($thato->shift->starts_at)->toStartWith('09:00')
        ->and(app(Roster::class)->dayFor(employeeNamed('Thato'), sast('2027-06-14'))->kind)->toBe('off');
});
