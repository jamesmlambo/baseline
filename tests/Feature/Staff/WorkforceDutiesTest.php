<?php

declare(strict_types=1);

require_once __DIR__.'/StaffTestHelpers.php';

use App\Enums\EmployeeStatus;
use App\Enums\RoomFeature;
use App\Enums\StaffRole;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Pages\AttendanceRegister;
use App\Filament\Pages\WorkforceToday;
use App\Filament\Resources\ActivityTypes\Pages\ManageActivityTypes;
use App\Filament\Resources\DutyAssignments\Pages\ManageDutyAssignments;
use App\Filament\Resources\TaskDefinitions\Pages\ManageTaskDefinitions;
use App\Filament\Resources\WorkActivities\Pages\ListWorkActivities;
use App\Filament\Resources\WorkActivities\WorkActivityResource;
use App\Filament\Resources\WorkSchedules\Pages\ListWorkSchedules;
use App\Filament\Staff\Pages\WhatIAmDoing;
use App\Filament\Staff\Resources\MyTasks\Pages\ListMyTasks;
use App\Models\AccommodationType;
use App\Models\ActivityType;
use App\Models\AttendanceDay;
use App\Models\DutyAssignment;
use App\Models\DutyTransfer;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Task;
use App\Models\TaskCategory;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\WorkActivity;
use App\Notifications\StaffAlert;
use App\Services\Housekeeping\TaskManager;
use App\Services\Staff\Roster;
use App\Services\Workforce\DutyHandovers;
use App\Services\Workforce\DutyScheduler;
use App\Services\Workforce\WorkActivities;
use Database\Seeders\WorkforceCatalogueSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;

beforeEach(function (): void {
    Notification::fake();
    $this->travelTo(sast('2027-06-14 09:00')); // a Monday
});

/**
 * A housekeeping employee with a login, rostered 08:00–16:00 on the given ISO weekdays.
 *
 * @param  list<int>  $weekdays
 */
function housekeeper(string $name, array $weekdays = [1, 2, 3, 4, 5, 6, 7]): Employee
{
    $employee = activeEmployee(staffUser(StaffRole::HousekeepingWorker), $name);
    rosterOn($employee, dayShift(), $weekdays);

    return $employee;
}

/**
 * @param  array<string, mixed>  $values
 */
function workforceDefinition(array $values): TaskDefinition
{
    return TaskDefinition::query()->create($values + ['task_category_id' => TaskCategory::query()->firstOrCreate(['name' => 'Test'])->id]);
}

function laundryDefinition(): TaskDefinition
{
    return workforceDefinition(['name' => 'Laundry', 'task_type' => TaskType::Laundry]);
}

function roomCleaningDefinition(): TaskDefinition
{
    return workforceDefinition(['name' => 'Room cleaning', 'task_type' => TaskType::DailyClean, 'applies_to' => TaskDefinition::APPLIES_TO_ROOM]);
}

/**
 * @param  array<string, mixed>  $values
 */
function duty(TaskDefinition $definition, Employee $employee, array $values = []): DutyAssignment
{
    return DutyAssignment::query()->create($values + [
        'task_definition_id' => $definition->id,
        'employee_id' => $employee->id,
        'starts_on' => '2027-06-01',
    ]);
}

// --- Catalogue (WFM-08, WFM-14) -------------------------------------------------------------

it('WFM-14 seeds the 19 supplied maintenance checks once, with the combined inspection', function (): void {
    $this->seed(WorkforceCatalogueSeeder::class);
    $this->seed(WorkforceCatalogueSeeder::class);

    expect(TaskDefinition::query()->where('task_type', TaskType::MaintenanceInspection)->count())->toBe(20)
        ->and(TaskDefinition::query()->where('name', 'Room maintenance inspection')->sole()->checklistItems())->toHaveCount(19)
        ->and(DutyAssignment::query()->where('is_active', false)->count())->toBe(0); // no employees seeded, so no duties
});

it('WFM-14 leaves out checks a room does not have, and keeps every check while features are not ticked', function (): void {
    $this->seed(WorkforceCatalogueSeeder::class);
    $inspection = TaskDefinition::query()->where('name', 'Room maintenance inspection')->sole();
    $kitchenetteCheck = TaskDefinition::query()->where('name', 'Inspect kitchenette water supply')->sole();

    $plainRoom = Room::factory()->for(AccommodationType::factory()->state(['features' => [RoomFeature::Shower->value]]))->create();
    $unknownRoom = Room::factory()->for(AccommodationType::factory()->state(['features' => []]))->create();

    expect($inspection->checklistItems($plainRoom))->not->toContain('Inspect kitchenette water supply')
        ->toContain('Inspect shower drains', 'Inspect room lighting')
        ->and($inspection->checklistItems($unknownRoom))->toHaveCount(19)
        ->and($kitchenetteCheck->appliesToRoom($plainRoom))->toBeFalse()
        ->and($kitchenetteCheck->appliesToRoom($unknownRoom))->toBeTrue();
});

// --- Recurring duties (WFM-11) --------------------------------------------------------------

it('WFM-11 makes one task a day for a weekday duty, assigned to the holder, however often it runs', function (): void {
    $valencia = housekeeper('Valencia');
    $laundry = duty(laundryDefinition(), $valencia, ['frequency' => 'weekdays', 'weekdays' => [1, 4]]);

    $first = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    $again = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    $tuesday = app(DutyScheduler::class)->generateFor(sast('2027-06-15'));

    expect($first)->toHaveCount(1)
        ->and($again)->toBe([])
        ->and($tuesday)->toBe([])
        ->and($first[0]->assigned_to)->toBe($valencia->user_id)
        ->and($first[0]->duty_assignment_id)->toBe($laundry->id)
        ->and($first[0]->source)->toBe(Task::SOURCE_DUTY);
});

it('WFM-11 only puts "every working day" duties on the holder\'s rostered days', function (): void {
    $lehlohonolo = housekeeper('Lehlohonolo', [1, 2, 3, 4, 5]);
    duty(workforceDefinition(['name' => 'Massage room cleaning', 'task_type' => TaskType::MassageRoom]), $lehlohonolo, ['location' => 'Massage room', 'time_of_day' => '07:30']);

    $monday = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    $saturday = app(DutyScheduler::class)->generateFor(sast('2027-06-19'));

    expect($monday)->toHaveCount(1)
        ->and($monday[0]->due_at->setTimezone('Africa/Johannesburg')->format('H:i'))->toBe('07:30')
        ->and($saturday)->toBe([]);
});

it('WFM-11 follows the "when off" choice: unassigned for management, or moved to the next working day', function (): void {
    $valencia = housekeeper('Valencia', [2, 3, 4, 5, 6]); // off on Monday
    duty(laundryDefinition(), $valencia, ['frequency' => 'weekdays', 'weekdays' => [1], 'when_off' => 'unassigned']);
    $moved = duty(workforceDefinition(['name' => 'Ironing', 'task_type' => TaskType::Laundry]), $valencia, ['frequency' => 'weekdays', 'weekdays' => [1], 'when_off' => 'next_working_day']);

    $monday = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    $tuesday = app(DutyScheduler::class)->generateFor(sast('2027-06-15'));

    expect($monday)->toHaveCount(1)
        ->and($monday[0]->assigned_to)->toBeNull()
        ->and($monday[0]->notes)->toContain('Please assign someone')
        ->and($tuesday)->toHaveCount(1)
        ->and($tuesday[0]->duty_assignment_id)->toBe($moved->id)
        ->and($tuesday[0]->assigned_to)->toBe($valencia->user_id)
        ->and($tuesday[0]->idempotency_key)->toBe("duty:{$moved->id}:2027-06-14");
});

it('WFM-11 makes nothing for a switched-off duty', function (): void {
    duty(laundryDefinition(), housekeeper('Isaac'), ['frequency' => 'daily', 'is_active' => false]);

    expect(app(DutyScheduler::class)->generateFor(sast('2027-06-14')))->toBe([]);
});

// --- Room responsibilities (WFM-12) ---------------------------------------------------------

it('WFM-12 gives a room clean to the person responsible for the room when they are working', function (): void {
    $salewe = housekeeper('Keneuoe Salewe');
    $room = Room::factory()->create();
    duty(roomCleaningDefinition(), $salewe, ['room_id' => $room->id]);

    $task = app(TaskManager::class)->createOnce('checkout:test', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id]);

    expect($task->assigned_to)->toBe($salewe->user_id)
        ->and(app(DutyScheduler::class)->generateFor(sast('2027-06-14')))->toBe([]); // responsibility, not a daily clean
});

it('WFM-12 leaves a room clean for management when the responsible person is off', function (): void {
    $thato = housekeeper('Thato', [2, 3, 4, 5, 6]);
    $room = Room::factory()->create();
    duty(roomCleaningDefinition(), $thato, ['room_id' => $room->id]);

    $task = app(TaskManager::class)->createOnce('checkout:test', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id]);

    expect($task->assigned_to)->toBeNull();
});

it('WFM-12 sends the room to whoever it was handed over to for the day, then back', function (): void {
    $salewe = housekeeper('Keneuoe Salewe');
    $thato = housekeeper('Thato');
    $room = Room::factory()->create();
    $responsibility = duty(roomCleaningDefinition(), $salewe, ['room_id' => $room->id]);

    app(DutyHandovers::class)->transfer($responsibility, $thato, sast('2027-06-14'), sast('2027-06-14'), 'Salewe at training', staffUser(StaffRole::Manager));

    $today = app(TaskManager::class)->createOnce('checkout:mon', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id]);
    $this->travelTo(sast('2027-06-15 09:00'));
    $tomorrow = app(TaskManager::class)->createOnce('checkout:tue', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id]);

    expect($today->assigned_to)->toBe($thato->user_id)
        ->and($tomorrow->assigned_to)->toBe($salewe->user_id);
});

// --- Hand-overs and the Sunday/Monday swap (WFM-13) -----------------------------------------

it('WFM-13 swaps the Sunday/Monday duties for a period without touching tasks already made', function (): void {
    $lehlohonolo = housekeeper('Lehlohonolo');
    $valencia = housekeeper('Valencia');
    $housekeeping = duty(workforceDefinition(['name' => 'Housekeeping duties', 'task_type' => TaskType::General]), $lehlohonolo, ['frequency' => 'weekdays', 'weekdays' => [1, 7]]);
    $laundry = duty(laundryDefinition(), $valencia, ['frequency' => 'weekdays', 'weekdays' => [1, 7]]);

    $before = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    app(DutyHandovers::class)->swap($housekeeping, $laundry, sast('2027-06-14'), sast('2027-06-27'), 'Rotation agreed', staffUser(StaffRole::Owner));
    app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    $sunday = collect(app(DutyScheduler::class)->generateFor(sast('2027-06-20')))->keyBy('duty_assignment_id');
    $afterPeriod = collect(app(DutyScheduler::class)->generateFor(sast('2027-06-28')))->keyBy('duty_assignment_id');

    expect(collect($before)->firstWhere('duty_assignment_id', $housekeeping->id)->fresh()->assigned_to)->toBe($lehlohonolo->user_id)
        ->and($sunday[$housekeeping->id]->assigned_to)->toBe($valencia->user_id)
        ->and($sunday[$laundry->id]->assigned_to)->toBe($lehlohonolo->user_id)
        ->and($afterPeriod[$housekeeping->id]->assigned_to)->toBe($lehlohonolo->user_id);
});

it('WFM-13 does not let staff hand duties over, and needs a reason', function (): void {
    $valencia = housekeeper('Valencia');
    $laundry = duty(laundryDefinition(), $valencia);

    expect(fn () => app(DutyHandovers::class)->transfer($laundry, housekeeper('Thato'), sast('2027-06-14'), null, 'Swap', $valencia->user))
        ->toThrow(AuthorizationException::class)
        ->and(fn () => app(DutyHandovers::class)->transfer($laundry, housekeeper('Sandile'), sast('2027-06-14'), null, ' ', staffUser(StaffRole::Manager)))
        ->toThrow(InvalidArgumentException::class);
});

it('WFM-09 warns when work is given to someone not scheduled that day, without blocking it', function (): void {
    $valencia = housekeeper('Valencia', [2, 3, 4, 5, 6]);

    expect(app(Roster::class)->availabilityNote($valencia->user_id, sast('2027-06-14')))->toContain('not scheduled')
        ->and(app(Roster::class)->availabilityNote($valencia->user_id, sast('2027-06-15')))->toContain('works 08:00');
});

// --- What I Am Doing (WFM-15/16) ------------------------------------------------------------

function activityType(string $name, string $needs = 'none', ?array $taskTypes = null, string $kind = 'work'): ActivityType
{
    return ActivityType::query()->create(['name' => $name, 'kind' => $kind, 'needs' => $needs, 'task_types' => $taskTypes]);
}

it('WFM-15 records start, pause, resume and finish with server times, leaving out the paused time', function (): void {
    $user = housekeeper('Isaac')->user;
    $washing = activityType('Pressure washing', 'location', ['pressure_washing']);

    app(WorkActivities::class)->start($user, $washing, ['location' => 'Front paving']);
    $this->travel(20)->minutes();
    app(WorkActivities::class)->pause($user);
    $this->travel(30)->minutes();
    app(WorkActivities::class)->resume($user);
    $this->travel(10)->minutes();
    $result = app(WorkActivities::class)->finish($user, 'Done');

    expect($result['activity']->duration_seconds)->toBe(30 * 60)
        ->and($result['activity']->paused_seconds)->toBe(30 * 60)
        ->and($result['activity']->location)->toBe('Front paving')
        ->and(WorkActivity::query()->running()->count())->toBe(0);
});

it('WFM-15 allows only one running activity per person and asks for the details each type needs', function (): void {
    $user = housekeeper('Thato')->user;
    $cleaning = activityType('Cleaning', 'room', ['daily_clean']);
    $laundry = activityType('Laundry');

    expect(fn () => app(WorkActivities::class)->start($user, $cleaning))->toThrow(InvalidArgumentException::class, 'Choose the room.');

    app(WorkActivities::class)->start($user, $laundry);

    expect(fn () => app(WorkActivities::class)->start($user, $laundry))->toThrow(InvalidArgumentException::class, 'Finish what you are doing first.')
        ->and(WorkActivity::query()->count())->toBe(1);
});

it('WFM-15 links to the matching assigned task and starts it instead of making new work', function (): void {
    $user = housekeeper('Keneuoe Salewe')->user;
    $room = Room::factory()->create();
    $task = app(TaskManager::class)->createOnce('checkout:x', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id, 'assigned_to' => $user->id]);

    $activity = app(WorkActivities::class)->start($user, activityType('Cleaning', 'room', ['checkout_clean']), ['room_id' => $room->id]);

    expect($activity->task_id)->toBe($task->id)
        ->and($task->fresh()->status)->toBe(TaskStatus::InProgress)
        ->and(Task::query()->count())->toBe(1);
});

it('WFM-15 never skips a linked task\'s checklist when the activity is finished', function (): void {
    $user = housekeeper('Keneuoe Salewe')->user;
    $room = Room::factory()->create();
    $task = app(TaskManager::class)->createOnce('checkout:y', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id, 'assigned_to' => $user->id, 'checklist' => ['Change linen']]);

    app(WorkActivities::class)->start($user, activityType('Cleaning', 'room', ['checkout_clean']), ['room_id' => $room->id]);
    $result = app(WorkActivities::class)->finish($user);

    expect($result['message'])->toContain('tick its checklist')
        ->and($task->fresh()->status)->toBe(TaskStatus::InProgress);
});

it('WFM-15 completes a plain linked task when the activity finishes', function (): void {
    $user = housekeeper('Valencia')->user;
    $task = app(TaskManager::class)->createOnce('duty:z', TaskType::Laundry, Task::SOURCE_DUTY, ['title' => 'Laundry', 'assigned_to' => $user->id]);

    app(WorkActivities::class)->start($user, activityType('Laundry', 'none', ['laundry']));
    $result = app(WorkActivities::class)->finish($user);

    expect($result['message'])->toBeNull()
        ->and($task->fresh()->status)->toBe(TaskStatus::Done);
});

it('WFM-15 never creates attendance from an activity, and refuses people without an employee profile', function (): void {
    $user = housekeeper('Sandile')->user;

    app(WorkActivities::class)->start($user, activityType('Other duties', 'description'), ['description' => 'Sorting the store room']);
    app(WorkActivities::class)->finish($user);

    expect(AttendanceDay::query()->count())->toBe(0)
        ->and(fn () => app(WorkActivities::class)->start(User::factory()->create(), activityType('Laundry 2')))
        ->toThrow(AuthorizationException::class);
});

it('WFM-15 flags activities left running too long once and tells management', function (): void {
    $user = housekeeper('Thabo')->user;
    $manager = staffUser(StaffRole::Manager);
    app(WorkActivities::class)->start($user, activityType('Maintenance'));

    $this->travel(11)->hours();

    expect(app(WorkActivities::class)->flagLongRunning())->toBe(1)
        ->and(app(WorkActivities::class)->flagLongRunning())->toBe(0);

    Notification::assertSentTo($manager, StaffAlert::class);
});

it('WFM-16 shows the staff home screen and lets a person start from it', function (): void {
    $employee = housekeeper('Valencia');
    activityType('Laundry');

    $this->actingAs($employee->user);
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('staff'));

    Livewire\Livewire::test(WhatIAmDoing::class)
        ->assertOk()
        ->assertSee('Laundry')
        ->call('choose', ActivityType::query()->where('name', 'Laundry')->value('id'))
        ->call('start')
        ->assertSee('Finish');

    expect(WorkActivity::query()->running()->where('employee_id', $employee->id)->exists())->toBeTrue();
});

it('WFM-17 shows management the live workforce board and keeps it from staff', function (): void {
    housekeeper('Valencia');

    $this->actingAs(staffUser(StaffRole::Manager));
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Livewire\Livewire::test(WorkforceToday::class)->assertOk()->assertSee('Valencia')->assertSee('No activity recorded');

    $this->actingAs(staffUser(StaffRole::HousekeepingWorker))->get('/admin/workforce-today')->assertForbidden();
});

// --- Private photos (WFM-01) ----------------------------------------------------------------

it('WFM-01 shows an employee photo only to that employee and management', function (): void {
    $employee = housekeeper('Thato');
    $employee->addMedia(UploadedFile::fake()->image('me.jpg'))->toMediaCollection('photo');

    $this->actingAs($employee->user)->get(route('staff.photo', $employee))->assertOk();
    $this->actingAs(staffUser(StaffRole::Manager))->get(route('staff.photo', $employee))->assertOk();
    $this->actingAs(housekeeper('Sandile')->user)->get(route('staff.photo', $employee))->assertForbidden();
});

it('WFM-08..18 opens every new management screen for an administrator, with the seeded catalogue', function (string $page): void {
    $this->seed(WorkforceCatalogueSeeder::class);
    $this->actingAs(staffUser(StaffRole::Administrator));
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

    Livewire\Livewire::test($page)->assertOk();
})->with([
    ListWorkSchedules::class,
    ManageTaskDefinitions::class,
    ManageDutyAssignments::class,
    ManageActivityTypes::class,
    ListWorkActivities::class,
    AttendanceRegister::class,
    WorkforceToday::class,
]);

it('WFM-14 records a result for every maintenance check, and asks for a note when something is wrong', function (): void {
    $user = housekeeper('Thabo')->user;
    $task = app(TaskManager::class)->createOnce('inspect:1', TaskType::MaintenanceInspection, Task::SOURCE_MANUAL, ['title' => 'Room maintenance inspection', 'assigned_to' => $user->id, 'checklist' => ['Inspect room lighting', 'Inspect basin drains']]);
    $all = ['Inspect room lighting', 'Inspect basin drains'];

    expect(fn () => app(TaskManager::class)->complete($task, $user, $all, null, problemItems: ['Inspect basin drains']))
        ->toThrow(InvalidArgumentException::class, 'Describe the problems');

    app(TaskManager::class)->complete($task, $user, $all, 'Basin drains slowly', problemItems: ['Inspect basin drains']);

    expect($task->fresh()->checklist_results)->toBe([
        ['label' => 'Inspect room lighting', 'result' => 'ok'],
        ['label' => 'Inspect basin drains', 'result' => 'problem'],
    ]);
});

it('WFM-10 lets the assignee pause or block a task, with a reason when blocked, and keeps it open', function (): void {
    $user = housekeeper('Isaac')->user;
    $task = app(TaskManager::class)->createOnce('wash:1', TaskType::PressureWashing, Task::SOURCE_MANUAL, ['title' => 'Wash paving', 'assigned_to' => $user->id]);

    expect(fn () => app(TaskManager::class)->setProgress($task, TaskStatus::AwaitingMaterials, $user))->toThrow(InvalidArgumentException::class)
        ->and(fn () => app(TaskManager::class)->setProgress($task, TaskStatus::Paused, housekeeper('Sandile')->user))->toThrow(AuthorizationException::class);

    app(TaskManager::class)->setProgress($task, TaskStatus::AwaitingMaterials, $user, 'Need detergent');

    expect($task->fresh()->status)->toBe(TaskStatus::AwaitingMaterials)
        ->and($task->fresh()->notes)->toContain('Need detergent')
        ->and(Task::query()->open()->whereKey($task->id)->exists())->toBeTrue();
});

it('WFM-11 lets the administrator delete ticked duties, keeping the tasks they already made', function (): void {
    $valencia = housekeeper('Valencia');
    $laundry = duty(laundryDefinition(), $valencia, ['frequency' => 'daily']);
    $ironing = duty(workforceDefinition(['name' => 'Ironing', 'task_type' => TaskType::Laundry]), $valencia, ['frequency' => 'daily']);
    $kept = duty(workforceDefinition(['name' => 'Folding', 'task_type' => TaskType::Laundry]), $valencia, ['frequency' => 'daily']);
    app(DutyHandovers::class)->transfer($laundry, housekeeper('Thato'), sast('2027-06-20'), null, 'Cover', staffUser(StaffRole::Manager));
    $made = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));

    $this->actingAs(staffUser(StaffRole::Administrator));
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

    Livewire\Livewire::test(ManageDutyAssignments::class)
        ->callTableBulkAction('delete', [$laundry, $ironing]);

    expect(DutyAssignment::query()->pluck('id')->all())->toBe([$kept->id])
        ->and(DutyTransfer::query()->count())->toBe(0)
        ->and(Task::query()->count())->toBe(count($made))
        ->and(Task::query()->whereNotNull('duty_assignment_id')->pluck('duty_assignment_id')->unique()->all())->toBe([$kept->id])
        ->and($valencia->user->can('delete', $kept))->toBeFalse()
        ->and($valencia->user->can('deleteAny', DutyAssignment::class))->toBeFalse();
});

it('WFM-11 makes a "This day only" duty for that one day, straight away when it is for today', function (): void {
    $valencia = housekeeper('Valencia');
    $this->actingAs(staffUser(StaffRole::Administrator));
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

    Livewire\Livewire::test(ManageDutyAssignments::class)
        ->callAction('create', [
            'task_definition_id' => laundryDefinition()->id,
            'employee_id' => $valencia->id,
            'frequency' => 'once',
            'starts_on' => '2027-06-14',
            'ends_on' => '2027-07-30',
            'when_off' => 'unassigned',
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $duty = DutyAssignment::query()->sole();

    expect($duty->ends_on->toDateString())->toBe('2027-06-14')
        ->and(Task::query()->where('duty_assignment_id', $duty->id)->sole()->assigned_to)->toBe($valencia->user_id)
        ->and(app(DutyScheduler::class)->generateFor(sast('2027-06-14')))->toBe([])
        ->and(app(DutyScheduler::class)->generateFor(sast('2027-06-15')))->toBe([])
        ->and($duty->fallsOn(sast('2027-06-21')))->toBeFalse();
});

it('WFM-11 puts a one-day duty for tomorrow in the person\'s tasks at once, even on a day they are not scheduled', function (): void {
    $valencia = housekeeper('Valencia', [1]); // works Mondays only; tomorrow is Tuesday
    $this->actingAs(staffUser(StaffRole::Administrator));
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));

    Livewire\Livewire::test(ManageDutyAssignments::class)
        ->callAction('create', [
            'task_definition_id' => laundryDefinition()->id,
            'employee_id' => $valencia->id,
            'frequency' => 'once',
            'starts_on' => '2027-06-15',
            'when_off' => 'unassigned',
            'is_active' => true,
        ])
        ->assertHasNoActionErrors();

    $task = Task::query()->sole();

    expect($task->assigned_to)->toBe($valencia->user_id)
        ->and($task->idempotency_key)->toEndWith(':2027-06-15')
        ->and($task->due_at->setTimezone('Africa/Johannesburg')->format('Y-m-d H:i'))->toBe('2027-06-15 23:59')
        ->and($task->notes)->toContain('not scheduled')
        ->and(app(DutyScheduler::class)->generateFor(sast('2027-06-15')))->toBe([]);
});

// --- My tasks (WFM-21) ----------------------------------------------------------------------

function onStaffPanelAs(Employee $employee): void
{
    test()->actingAs($employee->user);
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('staff'));
}

it('WFM-21 makes today\'s tasks for the worker\'s own duties when they open My tasks, and lists their recurring duties', function (): void {
    $valencia = housekeeper('Valencia');
    $other = housekeeper('Lehlohonolo');
    duty(laundryDefinition(), $valencia, ['frequency' => 'weekdays', 'weekdays' => [1, 3], 'time_of_day' => '07:30']);
    duty(workforceDefinition(['name' => 'Sweep the stoep', 'task_type' => TaskType::General]), $other, ['frequency' => 'working_days']);
    onStaffPanelAs($valencia);

    Livewire\Livewire::test(ListMyTasks::class)
        ->assertOk()
        ->assertSee('My recurring duties')
        ->assertSee('Mon, Wed at 07:30')
        ->assertSee('Today, Wed 16 Jun, Mon 21 Jun')
        ->assertSee('Recurring duty')
        ->assertDontSee('Sweep the stoep');

    Livewire\Livewire::test(ListMyTasks::class);

    expect(Task::query()->where('assigned_to', $valencia->user_id)->pluck('title')->all())->toBe(['Laundry'])
        ->and(Task::query()->where('assigned_to', $other->user_id)->exists())->toBeFalse();
});

it('WFM-21 splits a worker\'s tasks into today, coming up and done', function (): void {
    $valencia = housekeeper('Valencia');
    $make = function (string $title, TaskStatus $status, ?string $due) use ($valencia): Task {
        $task = new Task;
        $task->forceFill(['type' => TaskType::General, 'title' => $title, 'source' => Task::SOURCE_MANUAL, 'assigned_to' => $valencia->user_id,
            'status' => $status, 'priority' => 'normal', 'due_at' => $due !== null ? sast($due) : null]
            + ($status === TaskStatus::Done ? ['completed_by' => $valencia->user_id, 'completed_at' => now()] : []))->save();

        return $task;
    };
    $today = $make('Due today', TaskStatus::Open, '2027-06-14 15:00');
    $overdue = $make('Overdue and paused', TaskStatus::Paused, '2027-06-12 10:00');
    $later = $make('Due Friday', TaskStatus::Open, '2027-06-18 10:00');
    $done = $make('Finished', TaskStatus::Done, '2027-06-14 08:00');
    onStaffPanelAs($valencia);

    Livewire\Livewire::test(ListMyTasks::class)
        ->assertCanSeeTableRecords([$today, $overdue])->assertCanNotSeeTableRecords([$later, $done])
        ->set('activeTab', 'upcoming')
        ->assertCanSeeTableRecords([$later])->assertCanNotSeeTableRecords([$today, $done])
        ->set('activeTab', 'done')
        ->assertCanSeeTableRecords([$done])->assertCanNotSeeTableRecords([$today, $later]);
});

it('WFM-21 lets the worker give a task\'s status, with a note when it is blocked, and carry on after a pause', function (): void {
    $valencia = housekeeper('Valencia');
    duty(laundryDefinition(), $valencia, ['frequency' => 'working_days']);
    onStaffPanelAs($valencia);
    $page = Livewire\Livewire::test(ListMyTasks::class);
    $task = Task::query()->sole();

    $page->callTableAction('progress', $task, ['status' => TaskStatus::Blocked->value, 'note' => ''])
        ->assertHasTableActionErrors(['note' => 'required']);
    expect($task->refresh()->status)->toBe(TaskStatus::Open);

    $page = Livewire\Livewire::test(ListMyTasks::class);
    $page->callTableAction('progress', $task, ['status' => TaskStatus::Paused->value])->assertHasNoTableActionErrors();
    expect($task->refresh()->status)->toBe(TaskStatus::Paused);

    $page->callTableAction('progress', $task, ['status' => TaskStatus::InProgress->value])->assertHasNoTableActionErrors();
    expect($task->refresh()->status)->toBe(TaskStatus::InProgress)
        ->and($task->started_at)->not->toBeNull();

    $page->callTableAction('progress', $task, ['status' => TaskStatus::AwaitingMaterials->value, 'note' => 'Out of washing powder'])->assertHasNoTableActionErrors();
    expect($task->refresh()->status)->toBe(TaskStatus::AwaitingMaterials)
        ->and($task->notes)->toContain('Out of washing powder');
});

it('WFM-21 makes today\'s duty tasks when the worker opens What I Am Doing', function (): void {
    $valencia = housekeeper('Valencia');
    duty(laundryDefinition(), $valencia, ['frequency' => 'working_days']);
    onStaffPanelAs($valencia);

    Livewire\Livewire::test(WhatIAmDoing::class)->assertOk()->assertSee('Laundry');

    expect(Task::query()->where('assigned_to', $valencia->user_id)->count())->toBe(1);
});

it('WFM-11 makes the day\'s tasks for several room duties at once, with each room\'s checklist', function (): void {
    $this->seed(WorkforceCatalogueSeeder::class);
    $valencia = housekeeper('Valencia');
    $inspection = TaskDefinition::query()->where('name', 'Room maintenance inspection')->sole();
    $rooms = Room::factory()->count(2)->for(AccommodationType::factory()->state(['features' => [RoomFeature::Shower->value]]))->create();
    $rooms->each(fn (Room $room) => duty($inspection, $valencia, ['frequency' => 'working_days', 'room_id' => $room->id]));

    $tasks = app(DutyScheduler::class)->generateFor(sast('2027-06-14'));

    expect($tasks)->toHaveCount(2)
        ->and($tasks[0]->checklist)->not->toContain('Inspect kitchenette water supply');
});

// --- One-tap status on recurring duties (WFM-23) ----------------------------------------------

it('WFM-23 lets the worker start, update and finish today\'s duty task from the recurring duties panel', function (): void {
    $valencia = housekeeper('Valencia');
    duty(laundryDefinition(), $valencia, ['frequency' => 'working_days']);
    onStaffPanelAs($valencia);

    $page = Livewire\Livewire::test(ListMyTasks::class)->assertSee('Today: To do');
    $task = Task::query()->sole();

    $page->callAction('dutyStart', arguments: ['task' => $task->id])->assertHasNoActionErrors();
    expect($task->refresh()->status)->toBe(TaskStatus::InProgress);

    Livewire\Livewire::test(ListMyTasks::class)
        ->callAction('dutyStatus', ['status' => TaskStatus::Paused->value], ['task' => $task->id])->assertHasNoActionErrors();
    expect($task->refresh()->status)->toBe(TaskStatus::Paused);

    Livewire\Livewire::test(ListMyTasks::class)
        ->callAction('dutyFinish', ['completion_notes' => 'Two loads washed and folded'], ['task' => $task->id])->assertHasNoActionErrors()
        ->assertSee('Today: Done');
    expect($task->refresh()->status)->toBe(TaskStatus::Done)
        ->and($task->already_done)->toBeFalse();
});

it('WFM-23 lets the worker say a room was already clean, sends it to inspection and shows managers', function (): void {
    $salewe = housekeeper('Keneuoe Salewe');
    $room = Room::factory()->create();
    duty(roomCleaningDefinition(), $salewe, ['room_id' => $room->id]);
    $task = app(TaskManager::class)->createOnce('checkout:test', TaskType::CheckoutClean, Task::SOURCE_CHECKOUT, ['room_id' => $room->id]);
    onStaffPanelAs($salewe);

    Livewire\Livewire::test(ListMyTasks::class)
        ->assertSee('Room already clean')
        ->callAction('dutyAlreadyDone', ['note' => 'Guests left it spotless'], ['task' => $task->id])
        ->assertHasNoActionErrors()
        ->assertSee('Found already done');

    $task->refresh();
    expect($task->status)->toBe(TaskStatus::Done)
        ->and($task->already_done)->toBeTrue()
        ->and($task->completed_by)->toBe($salewe->user_id)
        ->and($task->completion_notes)->toContain('Guests left it spotless')
        ->and($room->fresh()->cleaning_status->value)->toBe('awaiting_inspection');

    $this->actingAs(staffUser(StaffRole::Manager));
    Filament\Facades\Filament::setCurrentPanel(Filament\Facades\Filament::getPanel('admin'));
    Livewire\Livewire::test(WorkforceToday::class)->assertSee($task->title)->assertSee('Found already done');
});

it('WFM-23 never lets a worker change someone else\'s task from the panel', function (): void {
    $valencia = housekeeper('Valencia');
    duty(laundryDefinition(), $valencia, ['frequency' => 'working_days']);
    app(DutyScheduler::class)->generateFor(sast('2027-06-14'));
    $task = Task::query()->sole();
    onStaffPanelAs(housekeeper('Thato'));

    expect(fn () => Livewire\Livewire::test(ListMyTasks::class)->callAction('dutyAlreadyDone', [], ['task' => $task->id]))
        ->toThrow(ModelNotFoundException::class);

    expect($task->refresh()->status)->toBe(TaskStatus::Open)
        ->and(fn () => app(TaskManager::class)->markAlreadyDone($task, User::query()->findOrFail(Employee::query()->where('full_name', 'Thato')->value('user_id'))))
        ->toThrow(AuthorizationException::class);
});

it('WFM-23 lets the worker start cleaning, or say a room is already clean, for a room they look after with no task yet', function (): void {
    $thato = housekeeper('Thato');
    [$first, $second] = Room::factory()->count(2)->create()->all();
    $cleaning = roomCleaningDefinition();
    $cleanFirst = duty($cleaning, $thato, ['room_id' => $first->id]);
    $cleanSecond = duty($cleaning, $thato, ['room_id' => $second->id]);
    onStaffPanelAs($thato);

    expect(Task::query()->count())->toBe(0);

    Livewire\Livewire::test(ListMyTasks::class)
        ->assertSee('Start cleaning')
        ->callAction('roomStart', arguments: ['duty' => $cleanFirst->id])
        ->assertSee('Today: In progress')
        ->callAction('roomAlreadyClean', ['note' => 'Nobody stayed'], ['duty' => $cleanSecond->id])
        ->assertSee('Found already done');

    $started = Task::query()->where('room_id', $first->id)->sole();
    $alreadyClean = Task::query()->where('room_id', $second->id)->sole();

    expect($started->status)->toBe(TaskStatus::InProgress)
        ->and($started->assigned_to)->toBe($thato->user_id)
        ->and($alreadyClean->status)->toBe(TaskStatus::Done)
        ->and($alreadyClean->already_done)->toBeTrue();

    Livewire\Livewire::test(ListMyTasks::class)->callAction('roomStart', arguments: ['duty' => $cleanFirst->id]);
    expect(Task::query()->where('room_id', $first->id)->count())->toBe(1);
});

it('WFM-23 refuses to make a room task for a room someone else looks after', function (): void {
    $thato = housekeeper('Thato');
    $theirs = duty(roomCleaningDefinition(), housekeeper('Keneuoe Salewe'), ['room_id' => Room::factory()->create()->id]);

    expect(fn () => app(DutyScheduler::class)->roomTaskNow($theirs, $thato, sast('2027-06-14')))
        ->toThrow(InvalidArgumentException::class, 'not yours');
});

it('WFM-08 gives the supplied duties to someone added in the admin with only a full name', function (): void {
    Employee::query()->create(['full_name' => 'Valencia', 'status' => EmployeeStatus::Active]);
    Employee::query()->create(['full_name' => 'Isaac Demo', 'first_name' => 'Isaac', 'status' => EmployeeStatus::Active, 'is_demo' => true]);

    $this->seed(WorkforceCatalogueSeeder::class);
    $this->seed(WorkforceCatalogueSeeder::class);

    expect(DutyAssignment::query()->whereHas('employee', fn ($query) => $query->where('full_name', 'Valencia'))->count())->toBeGreaterThan(0)
        ->and(DutyAssignment::query()->whereHas('employee', fn ($query) => $query->where('is_demo', true))->count())->toBe(0);
});

it('REVIEW H-03 leaves duties unassigned when a first name fits two employees, instead of picking the first', function (): void {
    Employee::query()->create(['full_name' => 'Valencia', 'status' => EmployeeStatus::Active]);
    Employee::query()->create(['full_name' => 'Valencia Mokoena', 'first_name' => 'Valencia', 'status' => EmployeeStatus::Active]);

    $seeder = app(WorkforceCatalogueSeeder::class);
    $seeder->run();

    expect(DutyAssignment::query()->whereHas('employee', fn ($query) => $query->where('full_name', 'like', 'Valencia%'))->count())->toBe(0)
        ->and($seeder->ambiguousPeople)->toContain('Valencia');
});

it('REVIEW H-03 never gives duties to someone who has left, and still finds the one person working here', function (): void {
    $left = Employee::query()->create(['full_name' => 'Valencia', 'status' => EmployeeStatus::Inactive]);
    $working = Employee::query()->create(['full_name' => 'Valencia Dube', 'first_name' => 'Valencia', 'status' => EmployeeStatus::Active]);

    $seeder = app(WorkforceCatalogueSeeder::class);
    $seeder->run();

    expect(DutyAssignment::query()->where('employee_id', $left->id)->count())->toBe(0)
        ->and(DutyAssignment::query()->where('employee_id', $working->id)->count())->toBeGreaterThan(0)
        ->and($seeder->ambiguousPeople)->not->toContain('Valencia');
});

it('VERIFY N-09 gives no duties to someone still waiting for approval, and reports every name it could not place', function (): void {
    $waiting = Employee::query()->create(['full_name' => 'Valencia Dube', 'first_name' => 'Valencia', 'status' => EmployeeStatus::Pending]);

    $seeder = app(WorkforceCatalogueSeeder::class);
    $seeder->run();

    expect(DutyAssignment::query()->where('employee_id', $waiting->id)->count())->toBe(0)
        ->and($seeder->missingPeople)->toContain('Valencia')
        ->and($seeder->ambiguousPeople)->not->toContain('Valencia');
});

it('VERIFY-3 writes a place or note that starts like a spreadsheet formula as plain text in the activity history file', function (): void {
    $user = housekeeper('Naledi')->user;
    $washing = activityType('Pressure washing', 'location', ['pressure_washing']);

    app(WorkActivities::class)->start($user, $washing, ['location' => '=HYPERLINK("http://example.test")']);
    app(WorkActivities::class)->finish($user, '@SUM(1+1)');

    ob_start();
    WorkActivityResource::csv(WorkActivity::query()->with(['employee', 'type', 'task'])->get())->sendContent();
    $csv = (string) ob_get_clean();

    expect($csv)->toContain("'=HYPERLINK")->toContain("'@SUM(1+1)")
        ->and($csv)->not->toMatch('/(^|,)"?[=@]/m');
});
