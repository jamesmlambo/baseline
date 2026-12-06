<?php

declare(strict_types=1);

require_once __DIR__.'/../Staff/StaffTestHelpers.php';

use App\Actions\Staff\SignInStaffDevice;
use App\Enums\PunchDirection;
use App\Enums\StaffDevicePlatform;
use App\Enums\StaffRole;
use App\Models\User;
use App\Services\Staff\Attendance\AttendanceCalculator;

beforeEach(function (): void {
    $this->travelTo(sast('2027-06-14 23:30'));
});

/**
 * @return array<string, string>
 */
function screensApp(User $user): array
{
    $token = app(SignInStaffDevice::class)->handle($user->email, 'password', null, null, [
        'platform' => StaffDevicePlatform::Android,
        'name' => 'Work phone',
    ])['token'];

    return ['Authorization' => 'Bearer '.$token];
}

it('MP-08 EMP-03 draws My shifts in the app from the same roster as the staff website', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    rosterOn(activeEmployee($user), dayShift(), [1]);
    $app = screensApp($user);

    $features = collect($this->getJson(route('api.staff.my-day'), $app)->assertOk()->json('features'));
    expect($features->firstWhere('key', 'my-shifts')['screen'])->toBeTrue()
        ->and($features->firstWhere('key', 'messages')['screen'])->toBeFalse();

    $screen = $this->getJson(route('api.staff.features.show', 'my-shifts'), $app)->assertOk()->json('screen');

    expect($screen['title'])->toBe('My shifts')
        ->and($screen['blocks'][0]['items'][0])->toBe(['label' => 'Shifts', 'value' => '2'])
        ->and($screen['blocks'][1]['items'])->toHaveCount(14)
        ->and($screen['blocks'][1]['items'][0])->toMatchArray(['title' => 'Today', 'highlight' => true, 'muted' => false])
        ->and($screen['blocks'][1]['items'][0]['subtitle'])->toContain('08:00–16:00')
        ->and($screen['blocks'][1]['items'][1])->toMatchArray(['subtitle' => 'Off', 'muted' => true]);
});

it('MP-08 ATT-01 draws My attendance with each day\'s clockings, hours and status', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);
    rosterOn($employee, dayShift(), [1]);
    punch($employee, '2027-06-14 07:58', PunchDirection::In);
    punch($employee, '2027-06-14 16:02', PunchDirection::Out);
    app(AttendanceCalculator::class)->derive($employee, sast('2027-06-14'));

    $screen = $this->getJson(route('api.staff.features.show', 'my-attendance'), screensApp($user))->assertOk()->json('screen');

    expect($screen['blocks'][1]['items'])->toHaveCount(1)
        ->and($screen['blocks'][1]['items'][0])->toMatchArray([
            'title' => 'Mon 14 Jun',
            'badge' => ['label' => 'Worked', 'tone' => 'good'],
        ])
        ->and($screen['blocks'][1]['items'][0]['subtitle'])->toContain('07:58 – 16:02');
});

it('MP-08 serves only screens the person may open in the staff panel', function (): void {
    $this->getJson(route('api.staff.features.show', 'my-shifts'))->assertUnauthorized();

    $withoutEmployee = screensApp(staffUser(StaffRole::MaintenanceWorker));
    $this->getJson(route('api.staff.features.show', 'my-shifts'), $withoutEmployee)->assertNotFound();
    $this->getJson(route('api.staff.features.show', 'my-tasks'), $withoutEmployee)->assertNotFound();
});

it('MP-08 refuses a button the screen does not have', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    activeEmployee($user);

    $this->postJson(route('api.staff.features.run', ['my-shifts', 'swap']), [], screensApp($user))
        ->assertUnprocessable()->assertJsonValidationErrors('action');
});
