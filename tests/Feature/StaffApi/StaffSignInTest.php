<?php

declare(strict_types=1);

use App\Actions\Staff\ClaimPushAddress;
use App\Actions\Staff\RevokeStaffDevice;
use App\Actions\Staff\UpdateStaffDevice;
use App\Enums\StaffRole;
use App\Filament\Resources\StaffDevices\Pages\ListStaffDevices;
use App\Models\StaffDevice;
use App\Models\User;
use App\Services\Notifications\AppPush\StaffAppPushNotifier;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

const STAFF_SECRET = 'JBSWY3DPEHPK3PXP';

/**
 * @param  array<string, mixed>  $extra
 */
function staffSignIn(User $user, array $extra = [], string $password = 'password'): TestResponse
{
    return test()->postJson(route('api.staff.sign-in'), [
        'email' => $user->email,
        'password' => $password,
        'device' => ['platform' => 'android', 'name' => 'Pixel 8', 'app_version' => '0.1.0'],
        ...$extra,
    ]);
}

function staffBearer(string $token): array
{
    return ['Authorization' => 'Bearer '.$token];
}

function currentStaffCode(): string
{
    return (new Google2FA)->getCurrentOtp(STAFF_SECRET);
}

it('MP-01 signs a worker in on a device; the token works, only its hash is stored and the device is listed', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $worker->forceFill(['email' => 'Thandi@Example.test'])->save();

    $response = staffSignIn($worker, ['email' => 'thandi@example.test'])->assertCreated()
        ->assertJsonPath('user.roles.0.key', 'housekeeping_worker')
        ->assertJsonPath('device.name', 'Pixel 8')
        ->assertJsonPath('device.this_device', true);
    $token = $response->json('token');

    expect($token)->toContain('|lnstaff_')
        ->and(PersonalAccessToken::query()->sole()->token)->toBe(hash('sha256', explode('|', $token, 2)[1]));

    $this->getJson(route('api.staff.me'), staffBearer($token))->assertOk()->assertJsonPath('user.email', 'Thandi@Example.test');
    $this->getJson(route('api.staff.devices.index'), staffBearer($token))->assertOk()->assertJsonCount(1, 'devices');
    expect($worker->fresh()->last_login_at)->not->toBeNull();
});

it('MP-01 refuses a wrong password, a deactivated login and a login without a staff role alike', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    staffSignIn($worker, password: 'wrong')->assertUnprocessable()->assertJsonPath('error', 'invalid_credentials');

    $inactive = staffUser(StaffRole::HousekeepingWorker);
    $inactive->forceFill(['is_active' => false])->save();
    staffSignIn($inactive)->assertUnprocessable()->assertJsonPath('error', 'invalid_credentials');

    staffSignIn(User::factory()->create())->assertUnprocessable()->assertJsonPath('error', 'invalid_credentials');
    expect(StaffDevice::query()->count())->toBe(0);
});

it('MP-01 limits sign-in attempts per email address', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);

    foreach (range(1, 5) as $attempt) {
        staffSignIn($worker, password: 'wrong')->assertUnprocessable();
    }

    staffSignIn($worker)->assertTooManyRequests();
});

it('MP-01 SEC-03 asks for the two-factor code when it is set up, accepts each code once and a recovery code once', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $worker->saveAppAuthenticationSecret(STAFF_SECRET);
    $worker->saveAppAuthenticationRecoveryCodes([Hash::make('recover-1234')]);

    staffSignIn($worker)->assertUnprocessable()->assertJsonPath('error', 'two_factor_required');
    staffSignIn($worker, ['code' => '000000'])->assertUnprocessable()->assertJsonPath('error', 'invalid_two_factor_code');

    $code = currentStaffCode();
    staffSignIn($worker, ['code' => $code])->assertCreated();
    staffSignIn($worker, ['code' => $code])->assertUnprocessable()->assertJsonPath('error', 'invalid_two_factor_code');

    staffSignIn($worker, ['recovery_code' => 'recover-1234'])->assertCreated();
    expect($worker->fresh()->getAppAuthenticationRecoveryCodes())->toBe([]);
});

it('MP-01 SEC-03 sends roles that need two-factor to set it up on the web first', function (): void {
    staffSignIn(staffUser(StaffRole::Receptionist))->assertForbidden()->assertJsonPath('error', 'two_factor_setup_required');

    $owner = staffUser(StaffRole::Owner);
    $owner->saveAppAuthenticationSecret(STAFF_SECRET);
    staffSignIn($owner, ['code' => currentStaffCode()])->assertCreated();
});

it('MP-01 signing out, deactivating the login or an admin revoking the device stops its token at once', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $first = staffSignIn($worker)->json('token');
    $second = staffSignIn($worker)->json('token');
    $third = staffSignIn($worker)->json('token');

    // The admin page first: an API call switches the default guard to Sanctum for the rest of the test.
    $owner = staffUser(StaffRole::Owner);
    $owner->saveAppAuthenticationSecret(STAFF_SECRET);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $device = StaffDevice::query()->oldest('id')->skip(1)->firstOrFail();
    Livewire::actingAs($owner)->test(ListStaffDevices::class)->callTableAction('revoke', $device);
    $this->getJson(route('api.staff.me'), staffBearer($second))->assertUnauthorized()->assertJsonPath('error', 'signed_out');

    $this->app['auth']->forgetGuards();
    $this->postJson(route('api.staff.sign-out'), [], staffBearer($first))->assertNoContent();
    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.me'), staffBearer($first))->assertUnauthorized();
    expect(StaffDevice::query()->whereNotNull('revoked_at')->count())->toBe(2);

    $worker->forceFill(['is_active' => false])->save();
    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.me'), staffBearer($third))->assertUnauthorized();
});

it('MP-01 lets only the Administrator and Owner see the staff devices page', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $manager = staffUser(StaffRole::Manager);
    $manager->saveAppAuthenticationSecret(STAFF_SECRET);

    $this->actingAs($manager)->get(ListStaffDevices::getUrl())->assertForbidden();
});

it('MP-01 keeps the push token encrypted, never sends it back, and refuses to sign out someone else\'s device', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $token = staffSignIn($worker)->json('token');

    $this->patchJson(route('api.staff.devices.current'), ['push_token' => 'fcm-token-123', 'app_version' => '0.2.0'], staffBearer($token))
        ->assertOk()->assertJsonPath('device.push', true)->assertJsonMissingPath('device.push_token');
    expect(DB::table('staff_devices')->value('push_token'))->not->toContain('fcm-token-123')
        ->and(StaffDevice::query()->sole()->push_token)->toBe('fcm-token-123');

    $other = StaffDevice::factory()->create();
    $this->deleteJson(route('api.staff.devices.destroy', $other), [], staffBearer($token))->assertNotFound();
    expect($other->fresh()->revoked_at)->toBeNull();
});

it('VERIFY N-02 takes the push address away from the earlier person when the next one signs in on the same phone', function (): void {
    $earlier = staffUser(StaffRole::HousekeepingWorker);
    $next = staffUser(StaffRole::MaintenanceWorker);
    // The earlier person signed out while the phone was offline, so the server still has their device.
    $stale = StaffDevice::factory()->for($earlier)->create(['push_token' => 'token-shared-phone']);
    $elsewhere = StaffDevice::factory()->for($earlier)->create(['push_token' => 'token-their-own-phone']);

    staffSignIn($next, ['device' => ['platform' => 'android', 'name' => 'Shared phone', 'push_token' => 'token-shared-phone']])->assertSuccessful();

    expect($stale->fresh()->push_token)->toBeNull()
        ->and($elsewhere->fresh()->push_token)->toBe('token-their-own-phone')
        ->and(StaffDevice::query()->where('user_id', $next->id)->sole()->push_token)->toBe('token-shared-phone');
});

it('VERIFY-2 R2-02 signs the earlier session on the same phone out for good, so a sign-out the phone never reported still ends', function (): void {
    $earlier = staffUser(StaffRole::HousekeepingWorker);
    $next = staffUser(StaffRole::MaintenanceWorker);
    // The earlier person signed in with push on, then signed out with no signal: the server never heard.
    $earlierToken = staffSignIn($earlier, ['device' => ['platform' => 'android', 'name' => 'Shared phone', 'push_token' => 'token-shared-phone']])->json('token');
    $this->getJson(route('api.staff.me'), staffBearer($earlierToken))->assertOk();
    $this->app['auth']->forgetGuards();

    staffSignIn($next, ['device' => ['platform' => 'android', 'name' => 'Shared phone', 'push_token' => 'token-shared-phone']])->assertSuccessful();
    $this->app['auth']->forgetGuards();

    $stale = StaffDevice::query()->where('user_id', $earlier->id)->sole();

    expect($stale->revoked_at)->not->toBeNull()
        ->and($stale->push_token)->toBeNull()
        ->and(StaffAppPushNotifier::devicesFor($earlier->id))->toBeEmpty();
    $this->getJson(route('api.staff.me'), staffBearer($earlierToken))->assertUnauthorized();
});

it('VERIFY-2 R2-02 never gives a push address to a device that was signed out a moment earlier', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $device = StaffDevice::factory()->for($worker)->create();
    // The request was let in, then the device was signed out before its update was carried out.
    $inFlight = $device->fresh();
    app(RevokeStaffDevice::class)->handle($device, $worker);

    app(UpdateStaffDevice::class)->handle($inFlight, ['push_token' => 'token-late', 'app_version' => '0.3.0']);

    expect($device->fresh()->push_token)->toBeNull()
        ->and(app(ClaimPushAddress::class)->handle($inFlight, 'token-late'))->toBeFalse();
});

it('VERIFY-2 R2-02 signs a phone out for good once its owner is no longer staff, and sends them no more alerts', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $token = staffSignIn($worker, ['device' => ['platform' => 'android', 'name' => 'Own phone', 'push_token' => 'token-own-phone']])->json('token');
    $worker->forceFill(['is_active' => false])->save();

    // Before the phone has even called again, nothing is sent to it.
    expect(StaffAppPushNotifier::devicesFor($worker->id))->toBeEmpty();

    $this->getJson(route('api.staff.me'), staffBearer($token))->assertUnauthorized()->assertJsonPath('error', 'signed_out');

    $device = StaffDevice::query()->sole();

    expect($device->revoked_at)->not->toBeNull()->and($device->push_token)->toBeNull();
});

it('VERIFY-2 R2-02 signs out a phone that has not used the app for the set number of days', function (): void {
    config(['operations.staff_devices.idle_days' => 60]);
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $token = staffSignIn($worker)->json('token');

    $this->travel(59)->days();
    $this->getJson(route('api.staff.me'), staffBearer($token))->assertOk();
    $this->app['auth']->forgetGuards();

    $this->travel(61)->days();
    $this->getJson(route('api.staff.me'), staffBearer($token))->assertUnauthorized();

    expect(StaffDevice::query()->sole()->revoked_at)->not->toBeNull();
});

it('VERIFY-3 answers signed out, not a redirect or a fault, when an app that is not signed in forgets the JSON header', function (): void {
    $this->get(route('api.staff.me'), ['Accept' => 'text/html'])
        ->assertUnauthorized()->assertJsonPath('error', 'signed_out');

    $this->get(route('api.staff.me'), ['Accept' => '*/*'])
        ->assertUnauthorized()->assertJsonPath('error', 'signed_out');
});

it('VERIFY-3 sends a browser that is not signed in to the staff sign-in page for the alert settings', function (): void {
    $this->get(route('push-subscriptions.status'), ['Accept' => 'text/html'])
        ->assertRedirect(route('filament.staff.auth.login'));
});
