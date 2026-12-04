<?php

declare(strict_types=1);

use App\Actions\Staff\SignInStaffDevice;
use App\Enums\StaffDevicePlatform;
use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Events\Staff\StaffUpdated;
use App\Models\Task;
use App\Models\User;
use App\Services\Housekeeping\TaskManager;
use App\Services\Messaging\StaffMessages;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

/**
 * Reverb as the broadcaster, pointed at a port nothing listens on, with the channel rules registered on it.
 */
function useTestReverb(): void
{
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
        'broadcasting.connections.reverb.options.host' => '127.0.0.1',
        'broadcasting.connections.reverb.options.port' => 1,
        'broadcasting.connections.reverb.options.scheme' => 'http',
        'broadcasting.connections.reverb.options.useTLS' => false,
    ]);
    app(BroadcastManager::class)->purge();
    require base_path('routes/channels.php');
}

/**
 * @return array<string, string>
 */
function liveApp(User $user): array
{
    $token = app(SignInStaffDevice::class)->handle($user->email, 'password', null, null, ['platform' => StaffDevicePlatform::Ios, 'name' => 'iPhone'])['token'];

    return ['Authorization' => 'Bearer '.$token];
}

it('MP-03 signs an app in to its own private channel only', function (): void {
    useTestReverb();
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $app = liveApp($worker);

    $this->postJson(route('api.staff.broadcasting.auth'), ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.User.'.$worker->id], $app)
        ->assertOk()->assertJsonStructure(['auth']);
    $this->postJson(route('api.staff.broadcasting.auth'), ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.User.'.staffUser(StaffRole::HousekeepingWorker)->id], $app)
        ->assertForbidden();
    $this->app['auth']->forgetGuards();
    $this->postJson(route('api.staff.broadcasting.auth'), ['socket_id' => '1234.5678', 'channel_name' => 'private-App.Models.User.'.$worker->id])
        ->assertUnauthorized()->assertJsonPath('error', 'signed_out');
});

it('MP-03 tells the old and new assignee when a task changes hands, and both people about a new message', function (): void {
    useTestReverb();
    Event::fake([StaffUpdated::class]);
    $first = staffUser(StaffRole::MaintenanceWorker);
    $second = staffUser(StaffRole::MaintenanceWorker);
    $manager = staffUser(StaffRole::Manager);

    $task = app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $first->id], $manager);
    Event::assertDispatched(StaffUpdated::class, fn (StaffUpdated $event): bool => $event->userId === $first->id && $event->kind === 'task' && $event->id === $task->id);

    app()->forgetScopedInstances(); // a new request
    app(TaskManager::class)->assign(Task::query()->findOrFail($task->id), $second, $manager);
    Event::assertDispatched(StaffUpdated::class, fn (StaffUpdated $event): bool => $event->userId === $second->id && $event->id === $task->id);
    Event::assertDispatchedTimes(StaffUpdated::class, 3);

    $message = app(StaffMessages::class)->send($first, $second, 'Pool pump is fixed');
    Event::assertDispatched(StaffUpdated::class, fn (StaffUpdated $event): bool => $event->userId === $second->id && $event->kind === 'message' && $event->id === $message->id);
    Event::assertDispatched(StaffUpdated::class, fn (StaffUpdated $event): bool => $event->userId === $first->id && $event->kind === 'message');
    expect((new StaffUpdated($second->id, 'message', $message->id))->broadcastWith())->toBe(['kind' => 'message', 'id' => $message->id]);
});

it('MP-03 sends nothing when Reverb is not the broadcaster', function (): void {
    Event::fake([StaffUpdated::class]);
    $worker = staffUser(StaffRole::MaintenanceWorker);
    app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));
    Event::assertNotDispatched(StaffUpdated::class);
});

it('MP-03 logs a Reverb outage and still saves the change', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    useTestReverb();
    Log::spy();
    $task = app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));

    expect($task->exists)->toBeTrue();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => $message === 'Staff apps: a live update could not be sent');
});
