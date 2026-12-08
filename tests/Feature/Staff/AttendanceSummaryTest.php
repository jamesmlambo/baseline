<?php

declare(strict_types=1);

require_once __DIR__.'/StaffTestHelpers.php';

use App\Enums\AttendanceStatus;
use App\Enums\LeaveType;
use App\Enums\PunchDirection;
use App\Enums\StaffRole;
use App\Filament\Pages\AttendanceRegister;
use App\Models\AttendanceDay;
use App\Models\Setting;
use App\Services\Staff\Attendance\AttendanceCalculator;
use App\Services\Staff\Attendance\AttendanceCorrections;
use App\Services\Staff\Attendance\AttendanceSummary;
use App\Services\Staff\LeaveManager;
use App\Services\Staff\WorkSchedules;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    Mail::fake();
    $this->travelTo(sast('2027-07-01 09:00'));
});

function presenceOnly(bool $on): void
{
    Setting::query()->updateOrCreate(['key' => 'attendance.single_punch_counts_as_present'], [
        'group' => 'attendance', 'label' => 'One clocking a day counts as present', 'type' => 'string', 'value' => $on ? 'yes' : 'no',
    ]);
}

it('WFM-06 counts one clocking as present without inventing a finishing time or hours', function (): void {
    presenceOnly(true);
    $employee = activeEmployee();
    rosterOn($employee, dayShift());
    punch($employee, '2027-06-14 07:58');

    $day = app(AttendanceCalculator::class)->derive($employee, sast('2027-06-14'));

    expect($day->status)->toBe(AttendanceStatus::Present)
        ->and($day->last_out)->toBeNull()
        ->and($day->minutes_worked)->toBe(0);
});

it('WFM-06 still marks one clocking incomplete when the presence-only policy is off', function (): void {
    presenceOnly(false);
    $employee = activeEmployee();
    rosterOn($employee, dayShift());
    punch($employee, '2027-06-14 07:58');

    expect(app(AttendanceCalculator::class)->derive($employee, sast('2027-06-14'))->status)->toBe(AttendanceStatus::Incomplete);
});

it('WFM-06 records an early departure only from a real clock-out', function (): void {
    $employee = activeEmployee();
    rosterOn($employee, dayShift());
    punch($employee, '2027-06-14 07:55', PunchDirection::In);
    punch($employee, '2027-06-14 15:20', PunchDirection::Out);

    $day = app(AttendanceCalculator::class)->derive($employee, sast('2027-06-14'));

    expect($day->early_leave_minutes)->toBe(40)->and($day->minutes_worked)->toBe(445);
});

it('WFM-07 counts several clockings on one day as one day worked', function (): void {
    presenceOnly(true);
    $employee = activeEmployee();
    rosterOn($employee, dayShift());

    foreach (['07:50', '07:51', '12:00', '15:59'] as $time) {
        punch($employee, "2027-06-14 {$time}");
    }

    app(AttendanceCalculator::class)->derive($employee, sast('2027-06-14'));
    $summary = app(AttendanceSummary::class)->forEmployee($employee, sast('2027-06-14'), sast('2027-06-14'));

    expect($summary['days_worked'])->toBe(1)->and($summary['scheduled_days'])->toBe(1);
});

it('WFM-07 works out a month: worked, absent, leave, sick, late, extra days and hours, never from the schedule alone', function (): void {
    presenceOnly(true);
    $manager = staffUser(StaffRole::Manager);
    $employee = activeEmployee();
    rosterOn($employee, dayShift(), [1, 2, 3, 4, 5]); // Monday–Friday, 08:00–16:00

    // June 2027: 22 weekdays. Week of 7 June: worked on time Mon, late Tue, one clocking Wed, absent Thu, worked Fri.
    punch($employee, '2027-06-07 07:55', PunchDirection::In);
    punch($employee, '2027-06-07 16:05', PunchDirection::Out);
    punch($employee, '2027-06-08 08:20', PunchDirection::In);
    punch($employee, '2027-06-08 16:00', PunchDirection::Out);
    punch($employee, '2027-06-09 07:59');
    punch($employee, '2027-06-11 08:00', PunchDirection::In);
    punch($employee, '2027-06-11 16:00', PunchDirection::Out);
    // Saturday 12 June is a day off but they came in; a manager confirms it as worked.
    punch($employee, '2027-06-12 09:00', PunchDirection::In);
    punch($employee, '2027-06-12 13:00', PunchDirection::Out);

    $leave = app(LeaveManager::class);
    $sick = $leave->request($employee, LeaveType::Sick, sast('2027-06-14'), sast('2027-06-15'), 'Flu', $manager);
    $leave->decide($sick, true, null, $manager);
    $annual = $leave->request($employee, LeaveType::Annual, sast('2027-06-16'), sast('2027-06-16'), null, $manager);
    $leave->decide($annual, true, null, $manager);

    foreach (range(1, 30) as $day) {
        app(AttendanceCalculator::class)->derive($employee, sast(sprintf('2027-06-%02d', $day)));
    }

    $saturday = AttendanceDay::query()->whereDate('work_date', '2027-06-12')->sole();
    app(AttendanceCorrections::class)->correct($saturday, AttendanceStatus::Worked, $saturday->first_in, $saturday->last_out, 'Came in to help with a function', $manager);

    $summary = app(AttendanceSummary::class)->forEmployee($employee, sast('2027-06-01'), sast('2027-06-30'));

    expect($summary['scheduled_days'])->toBe(19)               // 22 weekdays less 3 days of leave
        ->and($summary['sick_days'])->toBe(2)
        ->and($summary['leave_days'])->toBe(1)
        ->and($summary['days_worked'])->toBe(5)                // Mon, Tue (late), Wed (one clocking), Fri + Saturday
        ->and($summary['unscheduled_days_worked'])->toBe(1)
        ->and($summary['late_arrivals'])->toBe(1)
        ->and($summary['late_minutes'])->toBe(20)
        ->and($summary['days_without_hours'])->toBe(1)
        ->and($summary['verified_minutes'])->toBe(490 + 460 + 480 + 240)
        ->and($summary['days_absent'])->toBe(15)               // every other scheduled weekday in June
        ->and($summary['scheduled_minutes'])->toBe(19 * 480);
});

it('WFM-07 keeps past figures when the timetable changes later', function (): void {
    $manager = staffUser(StaffRole::Manager);
    $employee = activeEmployee();
    $schedules = app(WorkSchedules::class);

    $this->travelTo(sast('2027-05-31 08:00'));
    $first = $schedules->draft($employee, 'Weekdays', array_fill_keys([1, 2, 3, 4, 5], ['starts_at' => '08:00', 'ends_at' => '16:00']));
    $first->forceFill(['effective_from' => '2027-06-01'])->save();
    $schedules->publish($first, $manager);

    $this->travelTo(sast('2027-07-01 09:00'));
    $before = app(AttendanceSummary::class)->forEmployee($employee->fresh(), sast('2027-06-01'), sast('2027-06-30'));

    $second = $schedules->draft($employee, 'Weekends', [6 => ['starts_at' => '08:00', 'ends_at' => '16:00'], 7 => ['starts_at' => '08:00', 'ends_at' => '16:00']]);
    $second->forceFill(['effective_from' => '2027-07-05'])->save();
    $schedules->publish($second, $manager);

    expect(app(AttendanceSummary::class)->forEmployee($employee->fresh(), sast('2027-06-01'), sast('2027-06-30')))->toBe($before)
        ->and($before['scheduled_days'])->toBe(22);
});

it('WFM-18 shows the monthly register to management and downloads it as CSV', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Administrator));
    $employee = activeEmployee(name: 'Lehlohonolo');
    rosterOn($employee, dayShift(), [1]);

    Livewire::withQueryParams(['month' => '2027-06'])
        ->test(AttendanceRegister::class)
        ->assertOk()
        ->assertSee('Lehlohonolo')
        ->call('csv')
        ->assertFileDownloaded('attendance-register-2027-06.csv');

    $this->actingAs(staffUser(StaffRole::HousekeepingWorker));
    expect(AttendanceRegister::canAccess())->toBeFalse();
});

it('WFM-18 shows the register for one day and for one week, with that period\'s figures and CSV', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Manager));
    $employee = activeEmployee(name: 'Valencia');
    rosterOn($employee, dayShift(), [1, 2, 3, 4, 5]);
    punch($employee, '2027-06-08 07:55', PunchDirection::In);
    punch($employee, '2027-06-08 16:02', PunchDirection::Out);

    foreach (range(7, 13) as $day) {
        app(AttendanceCalculator::class)->derive($employee, sast(sprintf('2027-06-%02d', $day)));
    }

    $page = Livewire::withQueryParams(['period' => 'day', 'date' => '2027-06-08'])->test(AttendanceRegister::class);

    $page->assertOk()->assertSee('Tuesday 8 June 2027')->assertSee('07:55')->assertSee('16:02')
        ->call('csv')->assertFileDownloaded('attendance-register-2027-06-08.csv');

    expect($page->instance()->rows()[0]['summary']['days_worked'])->toBe(1)
        ->and($page->instance()->rows()[0]['summary']['scheduled_days'])->toBe(1);

    $page->call('showPeriod', 'week')->assertSee('7 Jun – 13 Jun 2027');
    $week = $page->instance()->rows()[0]['summary'];

    expect($week['scheduled_days'])->toBe(5)
        ->and($week['days_worked'])->toBe(1)
        ->and($week['days_absent'])->toBe(4);

    $page->call('next')->assertSee('14 Jun – 20 Jun 2027')
        ->call('showPeriod', 'month')->assertSee('June 2027');
});

it('VERIFY-3 writes a name that starts like a spreadsheet formula as plain text in the register file', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->actingAs(staffUser(StaffRole::Administrator));
    $employee = activeEmployee(name: '=HYPERLINK("http://example.test")');
    rosterOn($employee, dayShift(), [1]);

    $page = Livewire::withQueryParams(['month' => '2027-06'])->test(AttendanceRegister::class)->assertOk();

    ob_start();
    $page->instance()->csv()->sendContent();
    $csv = (string) ob_get_clean();

    expect($csv)->toContain("'=HYPERLINK")
        ->and($csv)->not->toMatch('/(^|,)"?=/m');
});
