<?php

declare(strict_types=1);

require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Actions\Bookings\ReassignRoom;
use App\Actions\Reception\CheckIn;
use App\Actions\Reception\CheckOut;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Enums\TvGreetingStyle;
use App\Enums\TvInstallType;
use App\Enums\TvOperatingMode;
use App\Enums\TvTile;
use App\Filament\Pages\SmartTvSettings;
use App\Filament\Resources\TvDevices\Pages\ListTvDevices;
use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Room;
use App\Models\TvDevice;
use App\Models\TvPairingCode;
use App\Services\Payments\PaymentLedger;
use App\Services\SmartTv\DevicePairing;
use App\Services\SmartTv\TvSettings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * A paid stay checked in to one of $type's rooms, for a guest with the given name and title.
 */
function tvStay(AccommodationType $type, string $first, string $last, ?string $title = null, string $email = 'guest@example.test'): Booking
{
    $booking = reserve($type, email: $email);
    // Each stay gets its own guest (test bookings otherwise share one, matched by phone number).
    $booking->guest()->associate(Guest::factory()->create(['first_name' => $first, 'last_name' => $last, 'title' => $title]))->save();
    app(PaymentLedger::class)->recordAtReception($booking, PaymentMethod::Cash, $booking->deposit_due_cents, staffUser(StaffRole::Receptionist));
    app(CheckIn::class)->handle($booking->fresh(), staffUser(StaffRole::Receptionist), ['full_name' => $first.' '.$last]);

    return $booking->fresh();
}

function tvIn(Room $room, ?string &$token): TvDevice
{
    return TvDevice::factory()->for($room)->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();
}

function tvHome(string $token): array
{
    return test()->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->assertOk()->json();
}

it('TV-02 pairs a TV with the code it shows; the TV collects its token once and can then load its home screen', function (): void {
    $room = Room::factory()->create(['name' => 'Room 3']);

    $started = $this->postJson(route('api.tv.pairing.start'), ['make' => 'MECOOL', 'model' => 'KM7 Plus', 'android_version' => '11', 'api_level' => 30, 'app_version' => '0.1.0'])
        ->assertCreated()->json();

    expect($started['code'])->toMatch('/^[A-HJ-NP-Z2-9]{6}$/')
        ->and(TvPairingCode::query()->sole()->code_hash)->not->toContain($started['code']);

    $this->postJson(route('api.tv.pairing.status'), ['pairing_id' => $started['pairing_id'], 'secret' => $started['secret']])
        ->assertOk()->assertJson(['status' => 'waiting']);

    Livewire::actingAs(staffUser(StaffRole::Manager))->test(ListTvDevices::class)
        ->callAction('pair', ['code' => strtolower($started['code']), 'room_id' => $room->id, 'name' => 'Room 3 TV', 'install_type' => TvInstallType::Box->value])
        ->assertHasNoActionErrors();

    $device = TvDevice::query()->sole();
    expect($device)->room_id->toBe($room->id)->model->toBe('KM7 Plus')->api_level->toBe(30)
        ->and(Activity::query()->where('description', 'TV paired')->where('subject_id', $device->id)->exists())->toBeTrue();

    $collected = $this->postJson(route('api.tv.pairing.status'), ['pairing_id' => $started['pairing_id'], 'secret' => $started['secret']])
        ->assertOk()->assertJson(['status' => 'paired', 'device_id' => $device->id])->json();

    expect($device->fresh()->token_hash)->toBe(hash('sha256', $collected['token']))
        ->and(TvPairingCode::query()->sole()->token_ciphertext)->toBeNull();

    // Handed over once only.
    $this->postJson(route('api.tv.pairing.status'), ['pairing_id' => $started['pairing_id'], 'secret' => $started['secret']])->assertStatus(410);

    expect(tvHome($collected['token']))->room->toBe(['name' => 'Room 3'])->greeting->toBe('Welcome to Lodge@Nyala');
});

it('TV-02 refuses an expired code, a used code and a TV without the pairing secret', function (): void {
    $room = Room::factory()->create();
    $manager = staffUser(StaffRole::Manager);
    $pairing = app(DevicePairing::class);

    $expired = $pairing->start([]);
    $this->travel(11)->minutes();
    expect(fn () => $pairing->pair($expired['code'], $room, 'TV', TvInstallType::Box, $manager))->toThrow(InvalidArgumentException::class);

    $used = $pairing->start([]);
    $pairing->pair($used['code'], $room, 'TV', TvInstallType::Box, $manager);
    expect(fn () => $pairing->pair($used['code'], $room, 'TV again', TvInstallType::Box, $manager))->toThrow(InvalidArgumentException::class);

    // Someone guessing the secret gets nothing, and after five tries the pairing is spent.
    foreach (range(1, TvPairingCode::MAX_ATTEMPTS) as $try) {
        $this->postJson(route('api.tv.pairing.status'), ['pairing_id' => $used['pairing_id'], 'secret' => str_repeat('x', 64)])->assertStatus(410);
    }
    $this->postJson(route('api.tv.pairing.status'), ['pairing_id' => $used['pairing_id'], 'secret' => $used['secret']])->assertStatus(410);

    expect(TvDevice::query()->count())->toBe(1);
});

it('TV-02 lets only the Administrator, Owner and Manager pair TVs', function (StaffRole $role, bool $allowed): void {
    $code = app(DevicePairing::class)->start([])['code'];
    $pair = fn () => app(DevicePairing::class)->pair($code, Room::factory()->create(), 'TV', TvInstallType::Box, staffUser($role));

    $allowed ? expect($pair())->toBeInstanceOf(TvDevice::class) : expect($pair)->toThrow(AuthorizationException::class);
})->with([
    'administrator' => [StaffRole::Administrator, true],
    'manager' => [StaffRole::Manager, true],
    'receptionist' => [StaffRole::Receptionist, false],
    'housekeeping' => [StaffRole::HousekeepingWorker, false],
]);

it('TV-02 limits how fast TVs can ask for pairing codes', function (): void {
    foreach (range(1, 20) as $request) {
        $this->postJson(route('api.tv.pairing.start'))->assertCreated();
    }

    $this->postJson(route('api.tv.pairing.start'))->assertStatus(429);
});

it('TV-03 refuses devices without a token, with a revoked token or disabled, and asks for HTTPS in production', function (): void {
    $device = tvIn(Room::factory()->create(), $token);
    $manager = staffUser(StaffRole::Manager);

    $this->getJson(route('api.tv.home'))->assertUnauthorized();
    $this->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.str_repeat('a', 64)])->assertUnauthorized();

    app(DevicePairing::class)->setDisabled($device, true, $manager);
    $this->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->assertForbidden()->assertJson(['error' => 'disabled']);

    app(DevicePairing::class)->setDisabled($device, false, $manager);
    tvHome($token);

    app()->detectEnvironment(fn (): string => 'production');
    $this->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->assertForbidden()->assertJson(['error' => 'https_required']);
    app()->detectEnvironment(fn (): string => 'testing');

    app(DevicePairing::class)->revoke($device, $manager);
    $this->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->assertUnauthorized()->assertJson(['error' => 'unpaired']);
});

it('TV-03 TV-05 shows each TV only the guest in its own room', function (): void {
    $type = AccommodationType::factory()->withRooms(2)->create(['base_nightly_rate_cents' => 100_000, 'base_occupancy' => 2, 'max_occupancy' => 2]);
    $smith = tvStay($type, 'John', 'Smith', 'Mr', 'smith@example.test');
    $naidoo = tvStay($type, 'Priya', 'Naidoo', 'Dr', 'naidoo@example.test');

    tvIn(portalRoom($smith), $smithToken);
    tvIn(portalRoom($naidoo), $naidooToken);

    $smithHome = tvHome($smithToken);
    $naidooHome = tvHome($naidooToken);

    expect($smithHome['greeting'])->toBe('Welcome, Mr Smith')
        ->and($naidooHome['greeting'])->toBe('Welcome, Dr Naidoo')
        ->and(json_encode($smithHome))->not->toContain('Naidoo')->not->toContain('Priya')->not->toContain('smith@example.test')
        ->and($smithHome['stay_key'])->not->toBe($naidooHome['stay_key']);
});

it('TV-05 greets by title and surname, first name or no name, and the empty room generically', function (): void {
    $stay = tvStay(financeRoomType(), 'Thandi', 'Mokoena', 'Ms');
    tvIn(portalRoom($stay), $token);
    tvIn(Room::factory()->create(), $emptyToken);
    $setStyle = fn (TvGreetingStyle $style) => app(TvSettings::class)->save(['greeting_style' => $style->value, 'tiles' => array_map(fn (TvTile $tile): string => $tile->value, TvTile::cases()), 'background_photos' => [], 'poll_seconds' => 20]);

    expect(tvHome($token)['greeting'])->toBe('Welcome, Ms Mokoena');

    $stay->guest->forceFill(['title' => null])->save();
    expect(tvHome($token)['greeting'])->toBe('Welcome, Thandi');

    $setStyle(TvGreetingStyle::FirstName);
    expect(tvHome($token)['greeting'])->toBe('Welcome, Thandi');

    $setStyle(TvGreetingStyle::NoName);
    expect(tvHome($token)['greeting'])->toBe('Welcome to Lodge@Nyala');

    $empty = tvHome($emptyToken);
    expect($empty)->greeting->toBe('Welcome to Lodge@Nyala')->occupied->toBeFalse()->stay_key->toBeNull()
        ->and(collect($empty['tiles'])->pluck('key')->all())->toBe(['entertainment', 'lodge_info']);
});

it('TV-05 follows the guest on a room move and drops them at checkout', function (): void {
    $type = AccommodationType::factory()->withRooms(2)->create(['base_nightly_rate_cents' => 100_000, 'base_occupancy' => 2, 'max_occupancy' => 2]);
    $stay = tvStay($type, 'John', 'Smith', 'Mr');
    $first = portalRoom($stay);
    $second = $type->rooms()->whereKeyNot($first->id)->sole();
    tvIn($first, $firstToken);
    tvIn($second, $secondToken);

    expect(tvHome($firstToken)['greeting'])->toBe('Welcome, Mr Smith')
        ->and(tvHome($secondToken)['greeting'])->toBe('Welcome to Lodge@Nyala');

    app(ReassignRoom::class)->handle($stay->activeBookingRooms()->sole(), $second, 'Air conditioner broken', staffUser(StaffRole::Manager));

    expect(tvHome($firstToken)['greeting'])->toBe('Welcome to Lodge@Nyala')
        ->and(tvHome($secondToken)['greeting'])->toBe('Welcome, Mr Smith');

    app(CheckOut::class)->handle($stay->fresh(), staffUser(StaffRole::Manager));

    expect(tvHome($secondToken))->greeting->toBe('Welcome to Lodge@Nyala')->occupied->toBeFalse()->stay_key->toBeNull();
});

it('TV-06 keeps the technical facts a TV reports and shows it online or offline', function (): void {
    $device = tvIn(Room::factory()->create(), $token);
    $device->forceFill(['last_seen_at' => now()->subHour()])->save();
    expect($device->fresh()->statusLabel())->toBe('Offline');

    $this->postJson(route('api.tv.heartbeat'), [
        'app_version' => '0.2.0',
        'android_version' => '11',
        'api_level' => 30,
        'capabilities' => [
            'can_be_home' => false,
            'play_services' => true,
            'microphone' => true,
            'installed_packages' => ['com.google.android.youtube.tv', 'not a package'],
        ],
    ], ['Authorization' => 'Bearer '.$token])->assertOk()->assertJson(['ok' => true, 'operating_mode' => 'compatibility']);

    $device->refresh();
    expect($device)->app_version->toBe('0.2.0')
        ->and($device->capabilities)->toBe(['can_be_home' => false, 'play_services' => true, 'installed_packages' => ['com.google.android.youtube.tv']])
        ->and($device->statusLabel())->toBe('Online');
});

it('TV-04 saves the tiles and their order from the Smart TV settings page', function (): void {
    tvIn(Room::factory()->create(), $token);

    Livewire::actingAs(staffUser(StaffRole::Administrator))->test(SmartTvSettings::class)
        ->fillForm(['greeting_style' => TvGreetingStyle::FirstName->value, 'poll_seconds' => 30])
        // A simple repeater keeps each item under its own key, as the browser sends it.
        ->set('data.tiles', ['first' => ['tile' => 'wifi'], 'second' => ['tile' => 'entertainment']])
        ->set('data.wifi_networks', ['Test Guest Network'])
        ->call('save')
        ->assertHasNoErrors();

    expect(tvHome($token))->poll_seconds->toBe(30)
        ->and(collect(tvHome($token)['tiles'])->pluck('key')->all())->toBe(['wifi', 'entertainment']);

    expect(SmartTvSettings::canAccess())->toBeTrue();
    $this->actingAs(staffUser(StaffRole::Receptionist));
    expect(SmartTvSettings::canAccess())->toBeFalse();
});

it('TV-07 shows a selected mode as working only once the TV reports it is in that mode', function (): void {
    $device = tvIn(Room::factory()->create(), $token);
    $device->forceFill(['operating_mode' => TvOperatingMode::Launcher])->save();
    $beat = fn (array $capabilities) => $this->postJson(route('api.tv.heartbeat'), ['capabilities' => $capabilities], ['Authorization' => 'Bearer '.$token])->assertOk();

    expect($device->fresh()->modeCheckLabel())->toBe('Not reported by the TV yet');

    $beat(['can_be_home' => true, 'is_home' => false, 'device_owner' => false, 'lock_task' => false]);
    expect($device->fresh())->verifiedMode()->toBe(TvOperatingMode::Compatibility)
        ->modeCheckLabel()->toBe('Selected, not active on the TV');

    $beat(['is_home' => true, 'device_owner' => false, 'lock_task' => false]);
    expect($device->fresh())->verifiedMode()->toBe(TvOperatingMode::Launcher)
        ->modeCheckLabel()->toBe('Working');

    $device->forceFill(['operating_mode' => TvOperatingMode::Managed])->save();
    expect($device->fresh()->modeCheckLabel())->toBe('Selected, not active on the TV');

    $beat(['is_home' => true, 'device_owner' => true, 'lock_task' => true]);
    expect($device->fresh()->modeCheckLabel())->toBe('Working');

    Livewire::actingAs(staffUser(StaffRole::Manager))->test(ListTvDevices::class)->assertSee('Working');
});

it('REVIEW M-08 hands the token only to a TV that collects it soon after pairing, and cancels a token nobody collected', function (): void {
    $pairing = app(DevicePairing::class);
    $manager = staffUser(StaffRole::Manager);

    $prompt = $pairing->start([]);
    $pairing->pair($prompt['code'], Room::factory()->create(), 'TV', TvInstallType::Box, $manager);
    $this->travel(1)->minutes();
    $collected = $pairing->collect($prompt['pairing_id'], $prompt['secret']);

    expect($collected['status'])->toBe('paired')
        ->and(TvDevice::query()->find($collected['device_id'])->canConnect())->toBeTrue();

    $late = $pairing->start([]);
    $device = $pairing->pair($late['code'], Room::factory()->create(), 'TV 2', TvInstallType::Box, $manager);
    $this->travel(DevicePairing::COLLECT_MINUTES + 1)->minutes();

    expect($pairing->collect($late['pairing_id'], $late['secret']))->toBe(['status' => 'expired'])
        ->and($pairing->collect($late['pairing_id'], $late['secret']))->toBe(['status' => 'expired'])
        ->and($device->fresh()->canConnect())->toBeFalse()
        ->and($device->fresh()->token_hash)->toBeNull();
});

it('VERIFY M-08 hands no token to a TV that was cancelled or switched off between pairing and collection', function (): void {
    $pairing = app(DevicePairing::class);
    $manager = staffUser(StaffRole::Manager);

    $prompt = $pairing->start([]);
    $device = $pairing->pair($prompt['code'], Room::factory()->create(), 'TV', TvInstallType::Box, $manager);
    $device->forceFill(['disabled_at' => now()])->save();

    expect($pairing->collect($prompt['pairing_id'], $prompt['secret']))->toBe(['status' => 'expired'])
        // The pairing is spent: switching the device back on later does not release the old token.
        ->and($pairing->collect($prompt['pairing_id'], $prompt['secret']))->toBe(['status' => 'expired']);
});
