<?php

declare(strict_types=1);

use App\Actions\Staff\SignInStaffDevice;
use App\Enums\RoomCleaningStatus;
use App\Enums\StaffDevicePlatform;
use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Models\DutyAssignment;
use App\Models\Room;
use App\Models\TaskCategory;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Services\Housekeeping\TaskManager;
use App\Services\Messaging\StaffMessages;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-10 09:00', 'Africa/Johannesburg'));
});

/**
 * A signed-in staff app for $user; returns the Authorization header.
 *
 * @return array<string, string>
 */
function workApp(User $user): array
{
    $token = app(SignInStaffDevice::class)->handle($user->email, 'password', null, null, [
        'platform' => StaffDevicePlatform::Android,
        'name' => 'Work phone',
    ])['token'];

    return ['Authorization' => 'Bearer '.$token];
}

it('MP-02 lists a worker\'s own tasks for today, coming up and done, like the staff page', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $manager = staffUser(StaffRole::Manager);
    $tasks = app(TaskManager::class);
    $today = $tasks->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id, 'due_at' => '2027-06-10 15:00'], $manager);
    $later = $tasks->create(['type' => TaskType::Gardening, 'location' => 'Front garden', 'assigned_to' => $worker->id, 'due_at' => '2027-06-13 10:00'], $manager);
    $tasks->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => staffUser(StaffRole::MaintenanceWorker)->id], $manager);
    $app = workApp($worker);

    $this->getJson(route('api.staff.tasks.index'), $app)->assertOk()
        ->assertJsonCount(1, 'tasks')->assertJsonPath('tasks.0.id', $today->id)->assertJsonPath('tasks.0.can_work', true);
    $this->getJson(route('api.staff.tasks.index', ['list' => 'upcoming']), $app)->assertOk()
        ->assertJsonCount(1, 'tasks')->assertJsonPath('tasks.0.id', $later->id);
    $this->getJson(route('api.staff.tasks.index', ['list' => 'done']), $app)->assertOk()->assertJsonCount(0, 'tasks');
    $this->getJson(route('api.staff.tasks.index', ['list' => 'everything']), $app)->assertUnprocessable();
});

it('MP-02 HK-02 starts and finishes a room clean with the same evidence rule, sending the room to inspection', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $room = Room::factory()->create();
    $task = app(TaskManager::class)->create(['type' => TaskType::CheckoutClean, 'room_id' => $room->id, 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));
    $app = workApp($worker);

    $this->postJson(route('api.staff.tasks.start', $task), [], $app)->assertOk()->assertJsonPath('task.status.key', 'in_progress');

    $this->postJson(route('api.staff.tasks.complete', $task), [], $app)
        ->assertUnprocessable()->assertJsonPath('error', 'refused')->assertJsonPath('message', 'Add a short note about what was done.');

    $this->postJson(route('api.staff.tasks.complete', $task), ['ticked' => array_column($task->fresh()->checklistItems(), 'label'), 'notes' => 'Cleaned and restocked'], $app)
        ->assertOk()->assertJsonPath('task.status.key', 'done');
    expect($room->fresh()->cleaning_status)->toBe(RoomCleaningStatus::AwaitingInspection);
});

it('MP-02 WFM-10 needs a note to mark a task blocked, and refuses someone else\'s task', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $manager = staffUser(StaffRole::Manager);
    $tasks = app(TaskManager::class);
    $mine = $tasks->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], $manager);
    $theirs = $tasks->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => staffUser(StaffRole::MaintenanceWorker)->id], $manager);
    $app = workApp($worker);

    $this->postJson(route('api.staff.tasks.progress', $mine), ['status' => 'blocked'], $app)->assertUnprocessable()->assertJsonPath('error', 'refused');
    $this->postJson(route('api.staff.tasks.progress', $mine), ['status' => 'blocked', 'note' => 'Pump is broken'], $app)
        ->assertOk()->assertJsonPath('task.status.key', 'blocked');
    $this->postJson(route('api.staff.tasks.progress', $mine), ['status' => 'done'], $app)->assertUnprocessable();

    $this->getJson(route('api.staff.tasks.show', $theirs), $app)->assertForbidden()->assertJsonPath('error', 'forbidden');
    $this->postJson(route('api.staff.tasks.start', $theirs), [], $app)->assertForbidden();
    expect($theirs->fresh()->status->value)->toBe('open');
});

it('MP-02 MSG-07 sends a private message, shows it unread to the other person and marks it read when they open it', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $colleague = staffUser(StaffRole::MaintenanceWorker);
    $workerApp = workApp($worker);
    $colleagueApp = workApp($colleague);

    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => '   '], $workerApp)->assertUnprocessable()->assertJsonPath('error', 'refused');
    $this->postJson(route('api.staff.messages.send', $colleague), ['body' => 'Room 4 needs towels'], $workerApp)
        ->assertCreated()->assertJsonPath('message.mine', true);

    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.messages.index'), $colleagueApp)->assertOk()
        ->assertJsonPath('unread', 1)->assertJsonPath('conversations.0.person.id', $worker->id);
    $this->getJson(route('api.staff.messages.thread', $worker), $colleagueApp)->assertOk()
        ->assertJsonPath('messages.0.body', 'Room 4 needs towels')->assertJsonPath('messages.0.mine', false);
    expect(app(StaffMessages::class)->unreadCount($colleague))->toBe(0);

    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.messages.thread', User::factory()->create()), $workerApp)->assertNotFound();
});

it('MP-02 MSG-07 lists every conversation with each person\'s role when there is more than one', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $manager = staffUser(StaffRole::Manager);
    $colleague = staffUser(StaffRole::HousekeepingWorker);
    $messages = app(StaffMessages::class);
    $messages->send($manager, $worker, 'Pool pump first, please');
    $messages->send($colleague, $worker, 'Room 4 tap is dripping');

    $this->getJson(route('api.staff.messages.index'), workApp($worker))->assertOk()
        ->assertJsonPath('unread', 2)
        ->assertJsonCount(2, 'conversations')
        ->assertJsonPath('conversations.0.person.id', $colleague->id)
        ->assertJsonPath('conversations.1.person.id', $manager->id)
        ->assertJsonPath('conversations.1.person.role', StaffMessages::roleLabel($manager));
});

it('MP-02 MSG-07 opens a picture sent in a message for its sender and recipient only', function (): void {
    Storage::fake(config('filesystems.default'));
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $manager = staffUser(StaffRole::Manager);
    $outsider = staffUser(StaffRole::HousekeepingWorker);
    $message = app(StaffMessages::class)->send($manager, $worker, '', [UploadedFile::fake()->image('broken tap.jpg')]);
    $media = $message->getFirstMedia('attachments');
    $url = route('api.staff.messages.attachment', ['message' => $message->id, 'media' => $media->id]);
    $other = app(StaffMessages::class)->send($manager, $worker, 'Another one');
    $workerApp = workApp($worker);
    $outsiderApp = workApp($outsider);

    // First, before anyone else's request: someone who is not in the conversation is refused.
    $this->getJson($url, $outsiderApp)->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.messages.thread', $manager), $workerApp)->assertOk()
        ->assertJsonPath('messages.0.attachments.0.image', true)
        ->assertJsonPath('messages.0.attachments.0.url', $url);

    $this->app['auth']->forgetGuards();
    $this->get($url, $workerApp)->assertOk()->assertHeader('Content-Type', 'image/jpeg');

    $this->app['auth']->forgetGuards();
    $this->getJson($url, $outsiderApp)->assertForbidden();

    $this->app['auth']->forgetGuards();
    $this->getJson(route('api.staff.messages.attachment', ['message' => $other->id, 'media' => $media->id]), $workerApp)->assertNotFound();
});

it('MP-02 DASH-01 NOTIF-01 gives the day card and new alerts once per device, starting quietly', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $app = workApp($worker);

    $this->getJson(route('api.staff.my-day'), $app)->assertOk()
        ->assertJsonPath('my_day.date', '2027-06-10')->assertJsonPath('my_day.tasks.open', 0)->assertJsonPath('my_day.unread_messages', 0);

    $this->getJson(route('api.staff.alerts'), $app)->assertOk()->assertJsonCount(0, 'alerts');

    app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $worker->id], staffUser(StaffRole::Manager));

    $this->getJson(route('api.staff.alerts'), $app)->assertOk()
        ->assertJsonPath('alerts.0.kind', 'my_task')->assertJsonPath('waiting.my_task', 1);
    $this->getJson(route('api.staff.alerts'), $app)->assertOk()->assertJsonCount(0, 'alerts');
    $this->getJson(route('api.staff.my-day'), $app)->assertOk()->assertJsonPath('my_day.tasks.open', 1);
});

it('MP-07 lists the staff screens a person may use, from the staff panel, and follows a new role at once', function (): void {
    $worker = staffUser(StaffRole::MaintenanceWorker);
    $app = workApp($worker);

    $features = collect($this->getJson(route('api.staff.my-day'), $app)->assertOk()->json('features'));
    expect($features->pluck('key'))->toContain('my-tasks', 'messages')->not->toContain('inspections');
    expect($features->firstWhere('key', 'my-tasks'))->toMatchArray([
        'label' => 'My tasks',
        'icon' => 'clipboard-document-list',
        'url' => route('filament.staff.resources.my-tasks.index'),
    ]);
    // The web menu draws Phosphor icons; the apps keep getting the icon names they already know.
    expect($features->firstWhere('key', 'messages')['icon'])->toBe('chat-bubble-left-right');

    $worker->assignRole(StaffRole::Inspector->value);
    $this->app['auth']->forgetGuards();

    expect($this->getJson(route('api.staff.my-day'), $app)->assertOk()->json('features.*.key'))->toContain('inspections');
});

it('WFM-21 MP-02 shows the duties planned for a worker\'s coming working days under Coming up', function (): void {
    require_once __DIR__.'/../Staff/StaffTestHelpers.php';
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($worker, 'Valencia');
    rosterOn($employee, dayShift(), [5, 6]);
    $definition = TaskDefinition::query()->create(['name' => 'Laundry', 'task_type' => TaskType::Laundry, 'task_category_id' => TaskCategory::query()->create(['name' => 'Laundry'])->id]);
    DutyAssignment::query()->create(['task_definition_id' => $definition->id, 'employee_id' => $employee->id, 'starts_on' => '2027-06-01', 'frequency' => 'weekdays', 'weekdays' => [4, 5], 'time_of_day' => '10:30']);
    $app = workApp($worker);
    $noEmployee = workApp(staffUser(StaffRole::MaintenanceWorker));

    app('auth')->forgetGuards();
    $this->getJson(route('api.staff.tasks.index', ['list' => 'upcoming']), $app)->assertOk()
        ->assertJsonCount(0, 'tasks')
        ->assertJsonPath('planned', [
            ['date' => '2027-06-11', 'day' => 'Tomorrow', 'shift' => '08:00–16:00', 'duties' => [['label' => 'Laundry', 'time' => '10:30']]],
            ['date' => '2027-06-12', 'day' => 'Saturday 12 Jun', 'shift' => '08:00–16:00', 'duties' => []],
        ]);
    $this->getJson(route('api.staff.tasks.index'), $app)->assertOk()->assertJsonPath('planned', []);
    app('auth')->forgetGuards();
    $this->getJson(route('api.staff.tasks.index', ['list' => 'upcoming']), $noEmployee)->assertOk()->assertJsonPath('planned', []);
});
