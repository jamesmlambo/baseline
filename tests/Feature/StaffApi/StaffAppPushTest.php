<?php

declare(strict_types=1);

use App\Actions\Staff\UpdateStaffDevice;
use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Models\StaffDevice;
use App\Services\Housekeeping\TaskManager;
use App\Services\Notifications\AppPush\AppPushSender;
use App\Services\Notifications\PushAlerts;
use App\Services\Notifications\PushNotifier;

/**
 * An app push provider that records what it was asked to send; tokens in $rejected are refused as no longer valid.
 *
 * @param  list<string>  $rejected
 */
function fakeAppPush(array $rejected = []): object
{
    $sender = new class($rejected) implements AppPushSender
    {
        /** @var list<array{device: int, title: string, data: array<string, string>}> */
        public array $sent = [];

        /** @param list<string> $rejected */
        public function __construct(private readonly array $rejected) {}

        public function isLive(): bool
        {
            return true;
        }

        public function send(StaffDevice $device, string $title, string $body, array $data = []): bool
        {
            if (in_array($device->push_token, $this->rejected, true)) {
                return false;
            }

            $this->sent[] = ['device' => $device->id, 'title' => $title, 'data' => $data];

            return true;
        }
    };
    app()->instance(AppPushSender::class, $sender);

    return $sender;
}

it('MP-04 sends a new alert to each staff phone with push on, and not to signed-out phones or phones without push', function (): void {
    $push = fakeAppPush();
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $phone = StaffDevice::factory()->for($worker)->create(['push_token' => 'token-phone']);
    StaffDevice::factory()->for($worker)->create(['push_token' => null]);
    StaffDevice::factory()->for($worker)->create(['push_token' => 'token-old'])->forceFill(['revoked_at' => now()])->save();
    app(PushAlerts::class)->remember($worker);

    app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));
    app(PushAlerts::class)->run();

    expect($push->sent)->toHaveCount(1)
        ->and($push->sent[0]['device'])->toBe($phone->id)
        ->and($push->sent[0]['data']['kind'])->toBe('my_task');
});

it('MP-04 forgets a push token the provider rejects and records the alert as not delivered', function (): void {
    fakeAppPush(rejected: ['token-gone']);
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $phone = StaffDevice::factory()->for($worker)->create(['push_token' => 'token-gone']);
    app(PushAlerts::class)->remember($worker);

    app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));
    app(PushAlerts::class)->run();

    expect($phone->fresh()->push_token)->toBeNull()
        ->and(PushAlerts::lastNote($worker)['text'] ?? '')->toStartWith('Not delivered');
});

it('MP-04 starts from what is already waiting when the app switches push on, and sends nothing while only the log driver exists', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));
    $token = $this->postJson(route('api.staff.sign-in'), ['email' => $worker->email, 'password' => 'password', 'device' => ['platform' => 'android', 'name' => 'Phone']])->json('token');

    expect(app(PushNotifier::class)->isLive())->toBeFalse()
        ->and(app(PushAlerts::class)->run())->toBe(0);

    $push = fakeAppPush();
    $this->patchJson(route('api.staff.devices.current'), ['push_token' => 'token-new'], ['Authorization' => 'Bearer '.$token])->assertOk();
    app(PushAlerts::class)->run();

    expect($push->sent)->toBe([]);
});

it('REVIEW H-08 gives a phone\'s push address to whoever signed in on it last, so the earlier person\'s alerts stop arriving there', function (): void {
    $earlier = staffUser(StaffRole::HousekeepingWorker);
    $next = staffUser(StaffRole::MaintenanceWorker);
    // The earlier person signed out while the phone was offline, so the server still has their device.
    $stale = StaffDevice::factory()->for($earlier)->create(['push_token' => 'token-shared-phone']);
    $elsewhere = StaffDevice::factory()->for($earlier)->create(['push_token' => 'token-their-own-phone']);
    $current = StaffDevice::factory()->for($next)->create(['push_token' => null]);

    app(UpdateStaffDevice::class)->handle($current, ['push_token' => 'token-shared-phone']);

    expect($stale->fresh()->push_token)->toBeNull()
        ->and($current->fresh()->push_token)->toBe('token-shared-phone')
        ->and($elsewhere->fresh()->push_token)->toBe('token-their-own-phone');
});
