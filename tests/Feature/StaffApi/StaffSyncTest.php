<?php

declare(strict_types=1);

use App\Actions\Staff\SignInStaffDevice;
use App\Enums\StaffDevicePlatform;
use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Models\ApiIdempotencyKey;
use App\Models\StaffMessage;
use App\Models\StaffSyncRemoval;
use App\Models\Task;
use App\Models\User;
use App\Services\Housekeeping\TaskManager;
use App\Services\Messaging\StaffMessages;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-10 09:00', 'Africa/Johannesburg'));
});

/**
 * A signed-in staff app for $user; returns the Authorization header.
 *
 * @return array<string, string>
 */
function syncApp(User $user): array
{
    $token = app(SignInStaffDevice::class)->handle($user->email, 'password', null, null, [
        'platform' => StaffDevicePlatform::Android,
        'name' => 'Sync phone',
    ])['token'];

    return ['Authorization' => 'Bearer '.$token];
}

function poolTask(User $worker): Task
{
    return app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));
}

it('MP-05 does a write sent again with the same Idempotency-Key only once and replays the first answer', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $colleague = staffUser(StaffRole::MaintenanceWorker);
    $app = syncApp($worker) + ['Idempotency-Key' => '0f8e7c1a-5b2d-4c3e-9a10-1234567890ab'];

    $first = $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Room 4 needs towels'], $app)->assertCreated();
    $again = $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Room 4 needs towels'], $app)->assertCreated();

    expect(StaffMessage::query()->count())->toBe(1)
        ->and($again->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and($again->json('message.id'))->toBe($first->json('message.id'));

    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Something else'], $app)
        ->assertUnprocessable()->assertJsonPath('error', 'idempotency_key_reused');
    expect(StaffMessage::query()->count())->toBe(1);
});

it('MP-05 keeps no answer for a refused write, so it can be corrected and sent with the same key', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $task = poolTask($worker);
    $app = syncApp($worker) + ['Idempotency-Key' => 'progress-key-0001'];

    $this->postJson(route('api.staff.tasks.progress', $task), ['status' => 'blocked'], $app)->assertUnprocessable()->assertJsonPath('error', 'refused');
    expect(ApiIdempotencyKey::query()->count())->toBe(0);

    $this->postJson(route('api.staff.tasks.progress', $task), ['status' => 'blocked', 'note' => 'Pump is broken'], $app)
        ->assertOk()->assertJsonPath('task.status.key', 'blocked');
});

it('MP-05 answers in_progress while the first request with that key is still running, and refuses a malformed key', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $colleague = staffUser(StaffRole::HousekeepingWorker);
    $app = syncApp($worker);
    $body = ['body' => 'On my way'];
    $this->postJson(route('api.staff.messages.send', $colleague), $body, $app + ['Idempotency-Key' => 'seed-request'])->assertCreated();
    $record = ApiIdempotencyKey::query()->sole();
    $record->forceFill(['key' => 'running-request', 'status_code' => null, 'response_body' => null])->save();

    $this->postJson(route('api.staff.messages.send', $colleague), $body, $app + ['Idempotency-Key' => 'running-request'])
        ->assertStatus(409)->assertJsonPath('error', 'in_progress');
    $this->postJson(route('api.staff.messages.send', $colleague), $body, $app + ['Idempotency-Key' => 'bad key!'])
        ->assertUnprocessable()->assertJsonPath('error', 'invalid_idempotency_key');
    expect(StaffMessage::query()->count())->toBe(1);
});

it('MP-05 keeps retry keys apart per person', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $other = staffUser(StaffRole::MaintenanceWorker);
    $colleague = staffUser(StaffRole::HousekeepingWorker);
    $key = ['Idempotency-Key' => 'shared-key-123'];

    $workerApp = syncApp($worker);
    $otherApp = syncApp($other);

    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Hi'], $workerApp + $key)->assertCreated();
    $this->app['auth']->forgetGuards();
    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Hi'], $otherApp + $key)
        ->assertCreated()->assertHeaderMissing('Idempotent-Replayed');

    expect(StaffMessage::query()->count())->toBe(2);
});

it('MP-05 brings a task list up to date with what changed and what left it since the last sync', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $kept = poolTask($worker);
    $moved = poolTask($worker);
    $app = syncApp($worker);

    $since = $this->getJson(route('api.staff.tasks.index'), $app)->assertOk()->assertJsonCount(2, 'tasks')->json('next_since');

    $this->travel(5)->minutes();
    $kept->forceFill(['notes' => 'Check the chlorine'])->save();
    $moved->forceFill(['assigned_to' => staffUser(StaffRole::MaintenanceWorker)->id])->save();
    $this->travel(1)->minutes();

    $delta = $this->getJson(route('api.staff.tasks.index', ['since' => $since]), $app)->assertOk()
        ->assertJsonCount(1, 'tasks')->assertJsonPath('tasks.0.id', $kept->id)->assertJsonPath('tasks.0.notes', 'Check the chlorine')
        ->assertJsonPath('removed', [$moved->id])->assertJsonPath('more', false);

    $this->travel(1)->minutes();
    $this->getJson(route('api.staff.tasks.index', ['since' => $delta->json('next_since')]), $app)->assertOk()
        ->assertJsonCount(0, 'tasks')->assertJsonPath('removed', []);
});

it('MP-05 clears a removal when the task comes back to the person, and notes deleted tasks', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $other = staffUser(StaffRole::MaintenanceWorker);
    $returned = poolTask($worker);
    $deleted = poolTask($worker);

    $returned->forceFill(['assigned_to' => $other->id])->save();
    $returned->forceFill(['assigned_to' => $worker->id])->save();
    $deleted->delete();

    expect(StaffSyncRemoval::query()->where('user_id', $worker->id)->pluck('record_id')->all())->toBe([$deleted->id])
        ->and(StaffSyncRemoval::query()->where('user_id', $other->id)->pluck('record_id')->all())->toBe([$returned->id]);
});

it('MP-05 asks for a full reload when the copy is older than the removals are kept', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $app = syncApp($worker);

    $this->getJson(route('api.staff.tasks.index', ['since' => now()->subDays(31)->toIso8601String()]), $app)
        ->assertStatus(410)->assertJsonPath('error', 'full_sync_needed');
    $this->getJson(route('api.staff.tasks.index', ['since' => 'yesterday-ish']), $app)->assertUnprocessable();
});

it('MP-05 brings a conversation up to date with new messages and read receipts', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $colleague = staffUser(StaffRole::MaintenanceWorker);
    $workerApp = syncApp($worker);
    $colleagueApp = syncApp($colleague);
    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'First'], $workerApp)->assertCreated();
    $since = $this->getJson(route('api.staff.messages.thread', $colleague), $workerApp)->assertOk()->json('next_since');

    $this->travel(2)->minutes();
    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Second'], $workerApp)->assertCreated();
    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.messages.thread', $worker), $colleagueApp)->assertOk();
    $this->travel(1)->minutes();

    $this->app['auth']->forgetGuards();
    $delta = $this->getJson(route('api.staff.messages.thread', ['person' => $colleague, 'since' => $since]), $workerApp)->assertOk()->json('messages');

    expect(array_column($delta, 'body'))->toEqualCanonicalizing(['First', 'Second'])
        ->and(collect($delta)->every(fn (array $message): bool => $message['read_at'] !== null))->toBeTrue();
});

it('MP-05 refuses a task change made from an old copy with 409 and the current task', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $task = poolTask($worker);
    $app = syncApp($worker);
    $version = $this->getJson(route('api.staff.tasks.show', $task), $app)->assertOk()->json('task.version');

    $this->travel(1)->minutes();
    $task->forceFill(['notes' => 'Use the new net'])->save();

    $this->postJson(route('api.staff.tasks.start', $task), [], $app + ['If-Match' => $version])
        ->assertStatus(409)->assertJsonPath('error', 'conflict')->assertJsonPath('task.notes', 'Use the new net');
    expect($task->fresh()->status->value)->toBe('open');

    $current = $this->getJson(route('api.staff.tasks.show', $task), $app)->json('task.version');
    $this->postJson(route('api.staff.tasks.start', $task), [], $app + ['If-Match' => '"'.$current.'"'])
        ->assertOk()->assertJsonPath('task.status.key', 'in_progress');
});

it('MP-05 does not show someone else\'s task in a conflict answer', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $theirs = poolTask(staffUser(StaffRole::MaintenanceWorker));

    $this->postJson(route('api.staff.tasks.start', $theirs), [], syncApp($worker) + ['If-Match' => '1'])
        ->assertForbidden()->assertJsonMissingPath('task');
});

it('MSG-07 lets the sender delete a message from the app, and the other phone sees it deleted on its next check', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $colleague = staffUser(StaffRole::MaintenanceWorker);
    $workerApp = syncApp($worker);
    $colleagueApp = syncApp($colleague);
    $outsiderApp = syncApp(staffUser(StaffRole::KitchenStaff));
    $message = app(StaffMessages::class)->send($worker, $colleague, 'Room 4 needs towels');
    $since = now()->subSecond()->toIso8601String();
    $as = function (array $app): array {
        app('auth')->forgetGuards();

        return $app;
    };

    $this->getJson(route('api.staff.messages.thread', ['person' => $colleague]), $as($workerApp))
        ->assertOk()->assertJsonPath('messages.0.can_delete', true);
    $this->getJson(route('api.staff.messages.thread', ['person' => $worker]), $as($colleagueApp))
        ->assertOk()->assertJsonPath('messages.0.can_delete', false);

    $this->deleteJson(route('api.staff.messages.destroy', $message), [], $as($colleagueApp))->assertForbidden();

    $this->deleteJson(route('api.staff.messages.destroy', $message), [], $as($workerApp))
        ->assertOk()
        ->assertJsonPath('message.deleted', true)
        ->assertJsonPath('message.body', null)
        ->assertJsonPath('message.can_delete', false);

    $this->getJson(route('api.staff.messages.thread', ['person' => $worker, 'since' => $since]), $as($colleagueApp))
        ->assertOk()
        ->assertJsonPath('messages.0.id', $message->id)
        ->assertJsonPath('messages.0.deleted', true);

    $this->deleteJson(route('api.staff.messages.destroy', $message), [], $as($outsiderApp))->assertNotFound();
});

it('REVIEW H-02 says the outcome is unknown, instead of in_progress for two days, when the first attempt was cut off', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $colleague = staffUser(StaffRole::HousekeepingWorker);
    $app = syncApp($worker);
    $body = ['body' => 'On my way'];
    $this->postJson(route('api.staff.messages.send', $colleague), $body, $app + ['Idempotency-Key' => 'seed-request'])->assertCreated();
    // As a worker killed half-way leaves it: reserved, never answered.
    ApiIdempotencyKey::query()->sole()->forceFill(['key' => 'cut-off-request', 'status_code' => null, 'response_body' => null])->save();

    $this->travel(4)->minutes();
    $this->postJson(route('api.staff.messages.send', $colleague), $body, $app + ['Idempotency-Key' => 'cut-off-request'])
        ->assertStatus(409)->assertJsonPath('error', 'in_progress');

    $this->travel(2)->minutes();
    $this->postJson(route('api.staff.messages.send', $colleague), $body, $app + ['Idempotency-Key' => 'cut-off-request'])
        ->assertStatus(409)->assertJsonPath('error', 'outcome_unknown');

    // Never run a second time under the old key, and the key is still there to refuse the next try as well.
    expect(StaffMessage::query()->count())->toBe(1)
        ->and(ApiIdempotencyKey::query()->where('key', 'cut-off-request')->exists())->toBeTrue();
});
