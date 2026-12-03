<?php

declare(strict_types=1);

require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Enums\BookingStatus;
use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\StaffRole;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use App\Livewire\StaffAlertCentre;
use App\Models\Booking;
use App\Models\BookingStatusHistory;
use App\Models\GuestRequest;
use App\Models\Room;
use App\Models\StaffMessage;
use App\Models\User;
use App\Services\Housekeeping\TaskManager;
use App\Services\Portal\GuestRequests;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    seedFinanceSettings();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
});

function alertSound(string $sound, bool $repeat = false): Closure
{
    return fn (string $name, array $params): bool => $params['sound'] === $sound && $params['repeat'] === $repeat;
}

it('NOTIF-01 sounds the guest alert for reception and repeats it each minute until the request is opened', function (): void {
    $receptionist = staffUser(StaffRole::Receptionist);
    $booking = portalStay();
    $this->actingAs($receptionist);
    $alerts = Livewire::test(StaffAlertCentre::class);

    $request = app(GuestRequests::class)->submit($booking, GuestRequestType::Towels, null);
    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('guest'))->assertNotified('New guest request');

    $this->travel(30)->seconds();
    $alerts->call('check')->assertNotDispatched('lodge-alert');

    $this->travel(31)->seconds();
    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('guest', repeat: true));

    app(GuestRequests::class)->acknowledge($request, $receptionist);
    $this->travel(2)->minutes();
    $alerts->call('check')->assertNotDispatched('lodge-alert');
});

it('NOTIF-01 gives a checkout request and a guest message their own alerts', function (): void {
    $booking = portalStay();
    $this->actingAs(staffUser(StaffRole::Receptionist));
    $alerts = Livewire::test(StaffAlertCentre::class);

    app(GuestRequests::class)->messageReception($booking, 'Is the pool open?');
    $alerts->call('check')->assertNotified('New guest message');

    // As the stay portal's "check out" button does when reception approves checkouts.
    GuestRequest::query()->create(['booking_id' => $booking->id, 'type' => GuestRequestType::Checkout, 'status' => GuestRequestStatus::New]);
    $alerts->call('check')->assertNotified('A guest wants to check out');
});

it('NOTIF-01 sounds the urgent alert when a guest request escalates', function (): void {
    $booking = portalStay();
    $request = app(GuestRequests::class)->submit($booking, GuestRequestType::Towels, null);
    $this->actingAs(staffUser(StaffRole::Manager));
    $alerts = Livewire::test(StaffAlertCentre::class);

    $request->forceFill(['escalation_level' => 1])->save();

    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('urgent'))->assertNotified('A guest has been waiting too long');
});

it('NOTIF-01 keeps guest alerts away from staff outside the front desk', function (): void {
    $booking = portalStay();
    $this->actingAs(staffUser(StaffRole::HousekeepingWorker));
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $alerts = Livewire::test(StaffAlertCentre::class);

    app(GuestRequests::class)->submit($booking, GuestRequestType::Towels, null);

    $alerts->call('check')->assertNotDispatched('lodge-alert');
});

it('NOTIF-01 tells a housekeeper about a task given to them, urgent ones louder, and when it moves to someone else', function (): void {
    $receptionist = staffUser(StaffRole::Receptionist);
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    $this->actingAs($housekeeper);
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $alerts = Livewire::test(StaffAlertCentre::class);
    $tasks = app(TaskManager::class);

    $clean = $tasks->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], $receptionist);
    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('task'))->assertNotified('New task for you');

    $tasks->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id, 'priority' => TaskPriority::Urgent], $receptionist);
    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('urgent'))->assertNotified('Urgent task for you');

    $tasks->assign($clean, staffUser(StaffRole::HousekeepingWorker), $receptionist);
    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('soft'))->assertNotified('A task was moved off your list');
});

it('NOTIF-01 stays quiet for a task someone gives themselves', function (): void {
    $manager = staffUser(StaffRole::Manager);
    $this->actingAs($manager);
    $alerts = Livewire::test(StaffAlertCentre::class);

    app(TaskManager::class)->create(['type' => TaskType::Pool, 'location' => 'Pool', 'assigned_to' => $manager->id], $manager);

    $alerts->call('check')->assertNotDispatched('lodge-alert');
});

it('NOTIF-01 names the colleague who sent a staff message', function (): void {
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    $this->actingAs($housekeeper);
    $alerts = Livewire::test(StaffAlertCentre::class);

    StaffMessage::factory()->create(['sender_id' => User::factory()->create(['name' => 'Sipho Dlamini'])->id, 'recipient_id' => $housekeeper->id]);

    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('message'))->assertNotified('New message');
});

it('NOTIF-01 sounds the booking alert only for bookings confirmed by someone else', function (): void {
    $receptionist = staffUser(StaffRole::Receptionist);
    $this->actingAs($receptionist);
    $alerts = Livewire::test(StaffAlertCentre::class);
    $booking = Booking::factory()->create();
    $confirm = fn (?int $by) => BookingStatusHistory::query()->create(['booking_id' => $booking->id, 'from_status' => BookingStatus::Pending->value, 'to_status' => BookingStatus::Confirmed->value, 'changed_by' => $by]);

    $confirm($receptionist->id);
    $alerts->call('check')->assertNotDispatched('lodge-alert');

    $confirm(null);
    $alerts->call('check')->assertDispatched('lodge-alert', alertSound('booking'))->assertNotified('New confirmed booking');
});
