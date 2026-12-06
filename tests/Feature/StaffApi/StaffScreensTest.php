<?php

declare(strict_types=1);

require_once __DIR__.'/../Staff/StaffTestHelpers.php';
require_once __DIR__.'/../Housekeeping/HousekeepingTestHelpers.php';

use App\Actions\Staff\SignInStaffDevice;
use App\Enums\InspectionStatus;
use App\Enums\KitchenTicketStatus;
use App\Enums\LeaveStatus;
use App\Enums\PunchDirection;
use App\Enums\RoomCleaningStatus;
use App\Enums\StaffDevicePlatform;
use App\Enums\StaffRole;
use App\Models\ActivityType;
use App\Models\Inspection;
use App\Models\KitchenTicket;
use App\Models\LeaveRequest;
use App\Models\Room;
use App\Models\StockItem;
use App\Models\User;
use App\Models\WorkActivity;
use App\Services\Staff\Attendance\AttendanceCalculator;
use App\Services\Staff\EmployeeProfiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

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

it('MP-08 EMP-03 asks for leave and cancels it from the app, with the same rules as the staff website', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    activeEmployee($user);
    $app = screensApp($user);

    $screen = $this->getJson(route('api.staff.features.show', 'my-leave'), $app)->assertOk()->json('screen');
    expect($screen['actions'][0])->toMatchArray(['key' => 'request', 'label' => 'Ask for leave'])
        ->and(collect($screen['actions'][0]['fields'])->pluck('name')->all())->toBe(['type', 'starts_on', 'ends_on', 'reason']);

    $request = ['values' => ['type' => 'annual', 'starts_on' => '2027-07-01', 'ends_on' => '2027-07-02', 'reason' => '']];
    $sent = $this->postJson(route('api.staff.features.run', ['my-leave', 'request']), $request, $app)->assertOk();
    $sent->assertJsonPath('message', 'Sent — a manager will reply')
        ->assertJsonPath('screen.blocks.0.items.0.badge.label', 'Waiting for approval')
        ->assertJsonPath('screen.blocks.0.items.0.actions.0.key', 'cancel');
    $leave = LeaveRequest::query()->sole();
    expect($leave->status)->toBe(LeaveStatus::Pending);

    $this->postJson(route('api.staff.features.run', ['my-leave', 'request']), $request, $app)
        ->assertUnprocessable()->assertJsonPath('errors.action.0', 'There is already leave asked for or approved on some of these days.');
    $this->postJson(route('api.staff.features.run', ['my-leave', 'request']), ['values' => ['type' => 'annual', 'starts_on' => '2027-07-05', 'ends_on' => '2027-07-03']], $app)
        ->assertUnprocessable()->assertJsonValidationErrors('ends_on');

    $this->postJson(route('api.staff.features.run', ['my-leave', 'cancel']), ['item' => (string) $leave->id], $app)
        ->assertOk()->assertJsonPath('message', 'Leave cancelled');
    expect($leave->fresh()->status)->toBe(LeaveStatus::Cancelled);
});

it('MP-08 cannot cancel someone else\'s leave from the app', function (): void {
    $other = activeEmployee(staffUser(StaffRole::HousekeepingWorker), 'Other Demo');
    $leave = LeaveRequest::query()->create(['employee_id' => $other->id, 'type' => 'annual', 'starts_on' => '2027-07-01', 'ends_on' => '2027-07-01', 'status' => LeaveStatus::Pending, 'requested_by' => $other->user_id]);
    $user = staffUser(StaffRole::HousekeepingWorker);
    activeEmployee($user);

    $this->postJson(route('api.staff.features.run', ['my-leave', 'cancel']), ['item' => (string) $leave->id], screensApp($user))
        ->assertUnprocessable()->assertJsonPath('errors.action.0', 'That leave request was not found.');
    expect($leave->fresh()->status)->toBe(LeaveStatus::Pending);
});

it('MP-08 EMP-01 sends changed details from the app for a manager to approve, with the web\'s phone check', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);
    $app = screensApp($user);

    $screen = $this->getJson(route('api.staff.features.show', 'my-profile'), $app)->assertOk()->json('screen');
    expect($screen['actions'][0]['key'])->toBe('save')
        ->and(collect($screen['actions'][0]['fields'])->firstWhere('name', 'phone')['type'])->toBe('phone');

    $this->postJson(route('api.staff.features.run', ['my-profile', 'save']), ['values' => ['phone' => '12']], $app)
        ->assertUnprocessable()->assertJsonValidationErrors('phone');

    $this->postJson(route('api.staff.features.run', ['my-profile', 'save']), ['values' => ['phone' => '082 555 0000', 'surname' => 'Demo']], $app)
        ->assertOk()->assertJsonPath('message', 'Sent for approval')
        ->assertJsonPath('screen.blocks.0.text', 'Your last changes are waiting for a manager to approve them.');

    expect($employee->fresh()->pending_changes)->toMatchArray(['phone' => '+27825550000', 'surname' => 'Demo'])
        ->and($employee->fresh()->phone)->toBeNull();
});

it('MP-08 EMP-01 sends a new profile photo from the app for a manager to approve, with the web\'s photo rules', function (): void {
    Storage::fake('local');
    $user = staffUser(StaffRole::HousekeepingWorker);
    $employee = activeEmployee($user);
    $app = screensApp($user);
    $run = route('api.staff.features.run', ['my-profile', 'photo']);

    $screen = $this->getJson(route('api.staff.features.show', 'my-profile'), $app)->assertOk()->json('screen');
    expect(collect($screen['actions'])->firstWhere('key', 'photo')['fields'][0]['type'])->toBe('photo');

    $this->post($run, ['values' => ['photo' => UploadedFile::fake()->create('cv.pdf', 10, 'application/pdf')]], $app + ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');
    $this->post($run, ['values' => ['photo' => UploadedFile::fake()->image('me.jpg')->size(5000)]], $app + ['Accept' => 'application/json'])
        ->assertUnprocessable()->assertJsonValidationErrors('photo');

    $this->post($run, ['values' => ['photo' => UploadedFile::fake()->image('me.jpg', 600, 600)]], $app + ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('message', 'Photo sent for approval');

    expect($employee->fresh()->pending_changes)->toMatchArray(['photo' => 'new'])
        ->and($employee->fresh()->hasMedia('pending_photo'))->toBeTrue()
        ->and($employee->fresh()->hasMedia('photo'))->toBeFalse();

    $this->getJson(route('api.staff.me'), $app)->assertOk()->assertJsonPath('user.photo_url', null);

    app(EmployeeProfiles::class)->approve($employee->fresh(), staffUser(StaffRole::Manager));
    $this->app['auth']->forgetGuards();
    $photoUrl = $this->getJson(route('api.staff.me'), $app)->assertOk()->json('user.photo_url');

    expect($photoUrl)->toStartWith(route('api.staff.me.photo'));
    $this->get($photoUrl, $app)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
});

it('MP-08 HK-09 records stock received and used from the app, but not corrections', function (): void {
    $item = StockItem::query()->create(['name' => 'Bath towels', 'unit' => 'each', 'reorder_level' => 10, 'is_demo' => true]);
    $app = screensApp(staffUser(StaffRole::HousekeepingWorker));

    $this->postJson(route('api.staff.features.run', ['stock', 'record']), ['item' => (string) $item->id, 'values' => ['reason' => 'received', 'quantity' => '12']], $app)
        ->assertOk()->assertJsonPath('message', 'Stock updated')->assertJsonPath('screen.blocks.1.items.0.meta', '12 each');

    $this->postJson(route('api.staff.features.run', ['stock', 'record']), ['item' => (string) $item->id, 'values' => ['reason' => 'used', 'quantity' => '3']], $app)
        ->assertOk()
        ->assertJsonPath('screen.blocks.1.items.0.meta', '9 each')
        ->assertJsonPath('screen.blocks.1.items.0.badge.label', 'Low')
        ->assertJsonPath('screen.blocks.0.items.1.value', '1');

    $this->postJson(route('api.staff.features.run', ['stock', 'record']), ['item' => (string) $item->id, 'values' => ['reason' => 'adjusted', 'quantity' => '50']], $app)
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
    expect($item->fresh()->onHand())->toBe(9);
});

it('MP-08 HK-05 scores an inspection from the app, and a cleaner cannot inspect their own clean', function (): void {
    $worker = staffUser(StaffRole::HousekeepingWorker);
    $room = Room::factory()->create();
    finishTask(taskFor($worker, room: $room), $worker);
    $inspection = Inspection::query()->sole();
    $app = screensApp(staffUser(StaffRole::Inspector));

    $screen = $this->getJson(route('api.staff.features.show', 'inspections'), $app)->assertOk()->json('screen');
    $fields = collect($screen['blocks'][0]['items'][0]['actions'][0]['fields']);
    expect($fields->pluck('name')->all())->toBe(['score_0', 'comment_0', 'score_1', 'comment_1', 'notes'])
        ->and($fields[0]['label'])->toBe('Beds');

    $this->postJson(route('api.staff.features.run', ['inspections', 'inspect']), ['item' => (string) $inspection->id, 'values' => ['score_0' => '5']], $app)
        ->assertUnprocessable()->assertJsonPath('errors.action.0', 'Give a score for “Floors”.');

    $this->postJson(route('api.staff.features.run', ['inspections', 'inspect']), ['item' => (string) $inspection->id, 'values' => ['score_0' => '5', 'score_1' => '4']], $app)
        ->assertOk()->assertJsonPath('message', 'Inspection recorded')->assertJsonCount(0, 'screen.blocks.0.items');
    expect($inspection->fresh()->status)->toBe(InspectionStatus::Passed)
        ->and($room->fresh()->cleaning_status)->toBe(RoomCleaningStatus::Ready);
});

it('MP-08 LSR-04 runs the kitchen queue from the app, showing allergens, with the web\'s steps', function (): void {
    $ticket = KitchenTicket::query()->create(['for_label' => 'Room 2', 'items' => [['quantity' => 2, 'name' => 'Demo breakfast']], 'allergens' => 'Nuts', 'status' => KitchenTicketStatus::New]);
    $app = screensApp(staffUser(StaffRole::KitchenStaff));

    $screen = $this->getJson(route('api.staff.features.show', 'kitchen'), $app)->assertOk()->json('screen');
    expect($screen['refresh'])->toBe(15)
        ->and($screen['blocks'][1]['items'][0])->toMatchArray(['title' => 'Room 2', 'subtitle' => '2 × Demo breakfast', 'warning' => 'Allergens: Nuts'])
        ->and(collect($screen['blocks'][1]['items'][0]['actions'])->pluck('key')->all())->toBe(['preparing', 'ready']);

    $this->postJson(route('api.staff.features.run', ['kitchen', 'preparing']), ['item' => (string) $ticket->id], $app)->assertOk();
    $this->postJson(route('api.staff.features.run', ['kitchen', 'delivered']), ['item' => (string) $ticket->id], $app)->assertUnprocessable();
    $this->postJson(route('api.staff.features.run', ['kitchen', 'ready']), ['item' => (string) $ticket->id], $app)
        ->assertOk()->assertJsonPath('screen.blocks.1.items.0.actions.0.key', 'delivered');
    $this->postJson(route('api.staff.features.run', ['kitchen', 'delivered']), ['item' => (string) $ticket->id], $app)
        ->assertOk()->assertJsonCount(0, 'screen.blocks.1.items');

    expect($ticket->fresh()->status)->toBe(KitchenTicketStatus::Delivered);
});

it('MP-08 WFM-15 starts, pauses and finishes work from the app, the same record as the web', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    activeEmployee($user);
    $room = Room::factory()->create(['name' => 'Demo Room A']);
    $cleaning = ActivityType::query()->create(['name' => 'Cleaning a room', 'needs' => 'room']);
    $app = screensApp($user);

    $screen = $this->getJson(route('api.staff.features.show', 'what-i-am-doing'), $app)->assertOk()->json('screen');
    $start = collect($screen['blocks'])->firstWhere('title', 'Start something')['items'][0]['actions'][0];
    expect($start['key'])->toBe("start-type-{$cleaning->id}")
        ->and($start['fields'][0])->toMatchArray(['name' => 'room_id', 'required' => true]);

    $this->postJson(route('api.staff.features.run', ['what-i-am-doing', $start['key']]), ['values' => []], $app)
        ->assertUnprocessable()->assertJsonPath('errors.action.0', 'Choose the room.');

    $started = $this->postJson(route('api.staff.features.run', ['what-i-am-doing', $start['key']]), ['values' => ['room_id' => (string) $room->id]], $app)
        ->assertOk()->assertJsonPath('message', 'Started')->json('screen');
    expect(collect($started['blocks'])->firstWhere('title', 'Now doing')['items'][0])->toMatchArray(['title' => 'Cleaning a room', 'subtitle' => 'Demo Room A'])
        ->and(collect($started['actions'])->pluck('key')->all())->toBe(['pause', 'finish']);

    $this->postJson(route('api.staff.features.run', ['what-i-am-doing', 'pause']), [], $app)->assertOk()->assertJsonPath('screen.actions.0.key', 'resume');
    $this->postJson(route('api.staff.features.run', ['what-i-am-doing', 'resume']), [], $app)->assertOk();
    $this->postJson(route('api.staff.features.run', ['what-i-am-doing', 'finish']), ['values' => ['notes' => 'All good']], $app)
        ->assertOk()->assertJsonPath('message', 'Finished: 0 min.');

    expect(WorkActivity::query()->sole())->status->toBe(WorkActivity::FINISHED)->notes->toBe('All good');
});

it('MP-08 WFM-16 starts work straight from one of today\'s tasks, but not someone else\'s', function (): void {
    $user = staffUser(StaffRole::HousekeepingWorker);
    activeEmployee($user);
    ActivityType::query()->create(['name' => 'Cleaning a room', 'needs' => 'room', 'task_types' => ['checkout_clean']]);
    $mine = taskFor($user);
    $theirs = taskFor(staffUser(StaffRole::HousekeepingWorker));
    $app = screensApp($user);

    $this->postJson(route('api.staff.features.run', ['what-i-am-doing', 'start-task']), ['item' => (string) $theirs->id], $app)
        ->assertUnprocessable()->assertJsonPath('errors.action.0', 'That task is not one of your open tasks.');

    $this->postJson(route('api.staff.features.run', ['what-i-am-doing', 'start-task']), ['item' => (string) $mine->id], $app)->assertOk();
    expect(WorkActivity::query()->sole()->task_id)->toBe($mine->id);
});
