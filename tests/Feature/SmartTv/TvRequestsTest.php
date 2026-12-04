<?php

declare(strict_types=1);

require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Actions\Reception\CheckOut;
use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\StaffRole;
use App\Enums\TaskStatus;
use App\Enums\TaskType;
use App\Filament\Resources\GuestRequests\Pages\ListGuestRequests;
use App\Filament\Resources\TvRequestItems\Pages\ListTvRequestItems;
use App\Models\Booking;
use App\Models\GuestMessage;
use App\Models\GuestRequest;
use App\Models\Room;
use App\Models\Task;
use App\Models\TvDevice;
use App\Models\TvRequestItem;
use App\Services\Portal\GuestRequests;
use App\Services\SmartTv\TvHome;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    seedFinanceSettings();
    Mail::fake();
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
});

/**
 * A paired TV in the room of $stay; returns [device, token, stay key].
 *
 * @return array{0: TvDevice, 1: string, 2: string}
 */
function tvForStay(Booking $stay): array
{
    $token = '';
    $device = TvDevice::factory()->for(portalRoom($stay))->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();

    return [$device, $token, app(TvHome::class)->stayKey($device, $stay)];
}

function tvCall(string $method, string $route, string $token, array $data = []): TestResponse
{
    return test()->json($method, route($route), $data, ['Authorization' => 'Bearer '.$token]);
}

function tvMenuItem(string $name, ?TaskType $task = null): TvRequestItem
{
    return TvRequestItem::query()->where('name', $name)->first()
        ?? TvRequestItem::factory()->create(['name' => $name, 'task_type' => $task]);
}

it('TV-10 starts with the DEMO request menu and shows only enabled items to a TV in an occupied room', function (): void {
    [, $token] = tvForStay(portalStay());
    TvRequestItem::query()->where('name', 'Wake-up call')->update(['is_enabled' => false]);

    $menu = tvCall('GET', 'api.tv.requests', $token)->assertOk()->json();

    expect(collect($menu['menu'])->pluck('name')->all())->toBe(['Towels', 'Extra blankets', 'Toilet paper', 'Room cleaning', 'Maintenance', 'Wi-Fi help', 'Late checkout', 'Other'])
        ->and(TvRequestItem::query()->where('is_demo', false)->count())->toBe(0)
        ->and($menu['notes'])->not->toBeEmpty();

    [, $emptyToken] = [null, ''];
    $empty = TvDevice::factory()->for(Room::factory()->create())->withToken(function (string $plain) use (&$emptyToken): void {
        $emptyToken = $plain;
    })->create();
    tvCall('GET', 'api.tv.requests', $emptyToken)->assertStatus(409)->assertJson(['error' => 'no_stay']);
});

it('TV-10 turns a TV request into a guest request for the room, once, even when the TV sends it twice', function (): void {
    $stay = portalStay();
    [$device, $token, $stayKey] = tvForStay($stay);
    $towels = tvMenuItem('Towels');
    $key = (string) Str::uuid();
    $payload = ['item_id' => $towels->id, 'quantity' => 9, 'note' => 'Please knock first', 'idempotency_key' => $key, 'stay_key' => $stayKey];

    $first = tvCall('POST', 'api.tv.requests.store', $token, $payload)->assertCreated()->json('request');
    tvCall('POST', 'api.tv.requests.store', $token, $payload)->assertOk()->assertJson(['request' => ['id' => $first['id']]]);

    $request = GuestRequest::query()->sole();
    expect($request)
        ->booking_id->toBe($stay->id)
        ->room_id->toBe($device->room_id)
        ->tv_device_id->toBe($device->id)
        ->source->toBe(GuestRequest::SOURCE_TV)
        ->type->toBe(GuestRequestType::Towels)
        // At most the item's limit (4), whatever the TV sends.
        ->details->toBe('Towels × 4 · Please knock first')
        ->and($first['status'])->toBe('Sent')
        ->and(Task::query()->count())->toBe(0);
});

it('TV-10 makes a task for room cleaning and shows Being done while it is in progress, then Done', function (): void {
    $stay = portalStay();
    [, $token, $stayKey] = tvForStay($stay);
    $cleaning = tvMenuItem('Room cleaning');

    tvCall('POST', 'api.tv.requests.store', $token, ['item_id' => $cleaning->id, 'quantity' => 1, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey])->assertCreated();

    $request = GuestRequest::query()->sole();
    $task = Task::query()->sole();
    expect($request->task_id)->toBe($task->id)
        ->and($task)->type->toBe(TaskType::DailyClean)->room_id->toBe($request->room_id)->booking_id->toBe($stay->id)->source->toBe(Task::SOURCE_GUEST_REQUEST);

    app(GuestRequests::class)->acknowledge($request, staffUser(StaffRole::Receptionist));
    expect(tvCall('GET', 'api.tv.requests', $token)->json('requests.0.status'))->toBe('On its way');

    $task->forceFill(['status' => TaskStatus::InProgress])->save();
    expect(tvCall('GET', 'api.tv.requests', $token)->json('requests.0.status'))->toBe('Being done');

    app(GuestRequests::class)->complete($request->fresh(), staffUser(StaffRole::Receptionist));
    expect(tvCall('GET', 'api.tv.requests', $token)->json('requests.0'))->status->toBe('Done')->open->toBeFalse();
});

it('TV-10 TV-11 refuses actions for a stay that has ended or another stay, and items switched off', function (): void {
    $stay = portalStay();
    [, $token, $stayKey] = tvForStay($stay);
    $towels = tvMenuItem('Towels');

    tvCall('POST', 'api.tv.requests.store', $token, ['item_id' => $towels->id, 'quantity' => 1, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => str_repeat('a', 64)])
        ->assertStatus(409)->assertJson(['error' => 'no_stay']);

    $towels->update(['is_enabled' => false]);
    tvCall('POST', 'api.tv.requests.store', $token, ['item_id' => $towels->id, 'quantity' => 1, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey])
        ->assertStatus(422)->assertJson(['error' => 'not_on_menu']);

    app(CheckOut::class)->handle($stay->fresh(), staffUser(StaffRole::Manager));

    tvCall('POST', 'api.tv.messages.store', $token, ['body' => 'Hello', 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey])
        ->assertStatus(409);
    tvCall('GET', 'api.tv.messages', $token)->assertStatus(409);

    expect(GuestRequest::query()->count())->toBe(0)->and(GuestMessage::query()->count())->toBe(0);
});

it('TV-11 sends a message to reception once, shows the reply and counts it unread until the TV shows it', function (): void {
    $stay = portalStay();
    [$device, $token, $stayKey] = tvForStay($stay);
    $key = (string) Str::uuid();

    tvCall('POST', 'api.tv.messages.store', $token, ['body' => 'Please call my room', 'idempotency_key' => $key, 'stay_key' => $stayKey])->assertCreated();
    tvCall('POST', 'api.tv.messages.store', $token, ['body' => 'Please call my room', 'idempotency_key' => $key, 'stay_key' => $stayKey])->assertOk();

    expect(GuestMessage::query()->sole())->channel->toBe(GuestMessage::CHANNEL_TV)->tv_device_id->toBe($device->id)->direction->toBe(GuestMessage::IN);

    app(GuestRequests::class)->reply($stay, 'We will call you in 5 minutes.', staffUser(StaffRole::Receptionist));

    $home = fn (): array => tvCall('GET', 'api.tv.home', $token)->json();
    expect($home()['unread_messages'])->toBe(1);

    $conversation = tvCall('GET', 'api.tv.messages', $token)->assertOk()->json();
    expect(collect($conversation['messages'])->pluck('from')->all())->toBe(['guest', 'reception'])
        ->and($conversation['messages'][1]['body'])->toBe('We will call you in 5 minutes.')
        ->and($conversation['presets'])->not->toBeEmpty()
        ->and($home()['unread_messages'])->toBe(0);
});

it('TV-11 shows each TV only its own stay\'s conversation', function (): void {
    $mine = portalStay();
    [, $myToken] = tvForStay($mine);
    $other = portalStay();
    app(GuestRequests::class)->messageReception($other, 'Private message from another room');

    expect(tvCall('GET', 'api.tv.messages', $myToken)->json('messages'))->toBe([]);
});

it('TV-10 limits how fast one TV can send requests', function (): void {
    $stay = portalStay();
    [, $token, $stayKey] = tvForStay($stay);

    foreach (range(1, 10) as $try) {
        tvCall('POST', 'api.tv.messages.store', $token, ['body' => 'Hi '.$try, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey])->assertCreated();
    }

    tvCall('POST', 'api.tv.messages.store', $token, ['body' => 'One too many', 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey])->assertTooManyRequests();
});

it('TV-10 lets the Manager edit the request menu but not reception', function (): void {
    Livewire::actingAs(staffUser(StaffRole::Manager))->test(ListTvRequestItems::class)->assertOk()->assertCanSeeTableRecords(TvRequestItem::query()->get());

    Livewire::actingAs(staffUser(StaffRole::Receptionist))->test(ListTvRequestItems::class)->assertForbidden();
});

it('TV-10 shows reception that a request came from the TV, at once', function (): void {
    $stay = portalStay();
    [, $token, $stayKey] = tvForStay($stay);

    tvCall('POST', 'api.tv.requests.store', $token, ['item_id' => tvMenuItem('Toilet paper')->id, 'quantity' => 2, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey])->assertCreated();

    expect(GuestRequest::query()->sole()->status)->toBe(GuestRequestStatus::New);
    Livewire::actingAs(staffUser(StaffRole::Receptionist))->test(ListGuestRequests::class)
        ->assertSee('Toilet paper × 2')->assertSee('from the TV');
});
