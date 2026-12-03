<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Enums\TaskType;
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
