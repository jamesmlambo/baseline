<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Filament\Staff\Pages\Messages;
use App\Livewire\StaffAlertCentre;
use App\Models\PushSubscription;
use App\Models\Room;
use App\Models\User;
use App\Services\Housekeeping\TaskManager;
use App\Services\Notifications\PushAlerts;
use App\Services\Notifications\PushNotifier;
use App\Services\Notifications\WebPushNotifier;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/**
 * A push driver that records what it was asked to send.
 */
function fakePush(bool $live = true): object
{
    $push = new class($live) implements PushNotifier
    {
        /** @var list<array{user: int, title: string, url: string, options: array<string, mixed>}> */
        public array $sent = [];

        public function __construct(private readonly bool $live) {}

        public function isLive(): bool
        {
            return $this->live;
        }

        public function send(User $user, string $title, string $body, string $url, array $options = []): void
        {
            $this->sent[] = ['user' => $user->id, 'title' => $title, 'url' => $url, 'options' => $options];
        }
    };
    app()->instance(PushNotifier::class, $push);

    return $push;
}

/**
 * @return array<string, mixed>
 */
function browserSubscription(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc123'): array
{
    return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BNcRdreALRFXTkOOUHK1EtK2wtaz5Ry4YfYCA_0QTpQ', 'auth' => 'tBHItJI5svbpez7KI4CCXg'], 'device' => 'Android, Chrome (app)'];
}

it('NOTIF-02 switches alerts on for a device and keeps its keys encrypted', function (): void {
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);

    $this->actingAs($housekeeper)->postJson(route('push-subscriptions.store'), browserSubscription())->assertCreated();

    $device = PushSubscription::query()->sole();
    expect($device->user_id)->toBe($housekeeper->id)
        ->and($device->endpoint)->toBe('https://fcm.googleapis.com/fcm/send/abc123')
        ->and(DB::table('push_subscriptions')->value('endpoint'))->not->toContain('fcm.googleapis.com');
});

it('NOTIF-02 moves a device to whoever switches alerts on there last', function (): void {
    $this->actingAs(staffUser(StaffRole::Receptionist))->postJson(route('push-subscriptions.store'), browserSubscription())->assertCreated();
    $next = staffUser(StaffRole::Receptionist);

    $this->actingAs($next)->postJson(route('push-subscriptions.store'), browserSubscription())->assertOk();

    expect(PushSubscription::query()->sole()->user_id)->toBe($next->id);
});

it('NOTIF-02 refuses devices from people who are not signed in and addresses that are not secure', function (): void {
    $this->postJson(route('push-subscriptions.store'), browserSubscription())->assertUnauthorized();

    $this->actingAs(staffUser(StaffRole::Receptionist))
        ->postJson(route('push-subscriptions.store'), browserSubscription('http://push.example.test/abc'))
        ->assertJsonValidationErrors('endpoint');

    expect(PushSubscription::query()->count())->toBe(0);
});

it('NOTIF-02 lets people switch off only their own devices', function (): void {
    $mine = PushSubscription::factory()->create();
    $theirs = PushSubscription::factory()->create();

    $this->actingAs($mine->user)->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => $theirs->endpoint])->assertOk();
    expect($theirs->fresh())->not->toBeNull();

    $this->actingAs($mine->user)->deleteJson(route('push-subscriptions.destroy'), ['endpoint' => $mine->endpoint])->assertOk();
    expect($mine->fresh())->toBeNull();
});

it('NOTIF-02 pushes a new task to the phone of a housekeeper whose app is closed', function (): void {
    $push = fakePush();
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    PushSubscription::factory()->for($housekeeper)->create();

    $this->artisan('alerts:push')->assertSuccessful();
    expect($push->sent)->toBe([]);

    app(TaskManager::class)->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], staffUser(StaffRole::Receptionist));
    $this->artisan('alerts:push')->assertSuccessful();

    expect($push->sent)->toHaveCount(1)
        ->and($push->sent[0]['title'])->toBe('New task for you')
        ->and($push->sent[0]['url'])->toContain('/staff/my-tasks')
        ->and($push->sent[0]['options'])->toBe(['urgent' => false, 'tag' => 'my_task']);

    $this->artisan('alerts:push')->assertSuccessful();
    expect($push->sent)->toHaveCount(1);
});

it('NOTIF-02 sends no push for what the person already heard on screen', function (): void {
    $push = fakePush();
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    PushSubscription::factory()->for($housekeeper)->create();
    $this->actingAs($housekeeper);
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $page = Livewire::test(StaffAlertCentre::class);
    app(PushAlerts::class)->run();

    app(TaskManager::class)->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], staffUser(StaffRole::Receptionist));
    $page->call('check', true)->assertDispatched('lodge-alert');
    app(PushAlerts::class)->run();

    $this->travel(1)->minute();
    app(PushAlerts::class)->run();

    expect($push->sent)->toBe([]);
});

it('NOTIF-02 still pushes when the app only runs in the background or was closed just before the alert', function (bool $inBackground): void {
    $push = fakePush();
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    PushSubscription::factory()->for($housekeeper)->create();
    $this->actingAs($housekeeper);
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    $page = Livewire::test(StaffAlertCentre::class);

    app(TaskManager::class)->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], staffUser(StaffRole::Receptionist));

    if ($inBackground) {
        $this->travel(30)->seconds();
        $page->call('check', false);
    } else {
        // Closed right after the task arrived: the page never got to check again.
        $this->travel(30)->seconds();
    }

    app(PushAlerts::class)->run();

    expect($push->sent)->toHaveCount(1)->and($push->sent[0]['title'])->toBe('New task for you');
})->with(['app in the background' => true, 'app closed just before' => false]);
it('NOTIF-02 sends nothing while push is not set up', function (): void {
    $push = fakePush(live: false);
    PushSubscription::factory()->for(staffUser(StaffRole::Receptionist))->create();

    expect(app(PushAlerts::class)->run())->toBe(0)->and($push->sent)->toBe([]);
});

it('NOTIF-02 reports a push to someone with no device switched on as not delivered', function (): void {
    $notifier = new WebPushNotifier('public', 'private', 'https://lodge.example.test');

    expect(fn () => $notifier->send(staffUser(StaffRole::Manager), 'Daily report ready', '3 Dec 2026', 'https://lodge.example.test/admin'))
        ->toThrow(RuntimeException::class, 'No phone or computer has alerts switched on');
});

it('NOTIF-02 pushes as soon as a task is given, without waiting for the minute job', function (): void {
    $push = fakePush();
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    $waiting = app(TaskManager::class)->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], staffUser(StaffRole::Receptionist));
    $this->actingAs($housekeeper)->postJson(route('push-subscriptions.store'), browserSubscription())->assertCreated();

    app(TaskManager::class)->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], staffUser(StaffRole::Receptionist));
    app()->terminate();

    expect($push->sent)->toHaveCount(1)
        ->and($push->sent[0]['title'])->toBe('New task for you')
        ->and($waiting->exists)->toBeTrue();
});

it('NOTIF-02 sends a test alert to the signed-in person\'s devices', function (): void {
    $push = fakePush();
    $receptionist = staffUser(StaffRole::Receptionist);

    $this->actingAs($receptionist)->postJson(route('push-subscriptions.test'))->assertOk();

    expect($push->sent)->toHaveCount(1)
        ->and($push->sent[0]['user'])->toBe($receptionist->id)
        ->and($push->sent[0]['title'])->toBe('Test alert from Lodge@Nyala');
});

it('NOTIF-02 says when alerts are not set up on the server', function (): void {
    fakePush(live: false);

    $this->actingAs(staffUser(StaffRole::Receptionist))->postJson(route('push-subscriptions.test'))
        ->assertUnprocessable()
        ->assertJson(['message' => 'Alerts are not set up on this server yet.']);
});

it('NOTIF-02 pushes a staff message sent from the Messages page to the closed app of the person it is for', function (): void {
    $push = fakePush();
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    $receptionist = staffUser(StaffRole::Receptionist);

    // The housekeeper opens the app on the phone, switches alerts on and closes the app.
    $this->actingAs($housekeeper);
    Filament::setCurrentPanel(Filament::getPanel('staff'));
    Livewire::test(StaffAlertCentre::class)->call('check', true);
    $this->postJson(route('push-subscriptions.store'), browserSubscription())->assertCreated();
    $this->travel(2)->minutes();

    $this->actingAs($receptionist);
    Livewire::test(Messages::class)
        ->set('newPerson', $housekeeper->id)
        ->set('body', 'Please come to reception.')
        ->call('send');
    app()->terminate();

    expect($push->sent)->toHaveCount(1)->and($push->sent[0]['title'])->toBe('New message');
});

it('NOTIF-02 shows what was last sent to a device and what the last check did', function (): void {
    fakePush();
    $housekeeper = staffUser(StaffRole::HousekeepingWorker);
    $device = PushSubscription::factory()->for($housekeeper)->create(['last_sent_at' => now()->subMinute(), 'last_alert' => 'Test alert from Lodge@Nyala']);
    app(PushAlerts::class)->run();
    app(TaskManager::class)->create(['type' => TaskType::DailyClean, 'room_id' => Room::factory()->create()->id, 'assigned_to' => $housekeeper->id], staffUser(StaffRole::Receptionist));
    app(PushAlerts::class)->run();

    $this->actingAs($housekeeper)->getJson(route('push-subscriptions.status', ['endpoint' => $device->endpoint]))
        ->assertOk()
        ->assertJsonPath('known', true)
        ->assertJsonPath('last_error', null)
        ->assertJson(fn ($json) => $json
            ->where('last_sent', fn (string $text): bool => str_ends_with($text, '— Test alert from Lodge@Nyala'))
            ->where('last_check', fn (string $text): bool => str_ends_with($text, '— Sent: New task for you'))
            ->etc());

    $this->actingAs(staffUser(StaffRole::HousekeepingWorker))->getJson(route('push-subscriptions.status', ['endpoint' => $device->endpoint]))
        ->assertOk()->assertJsonPath('known', false)->assertJsonPath('last_sent', null);
});
