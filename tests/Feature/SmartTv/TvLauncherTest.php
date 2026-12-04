<?php

declare(strict_types=1);

use App\Enums\StaffRole;
use App\Filament\Pages\SmartTvSettings;
use App\Models\Room;
use App\Models\Setting;
use App\Models\TvDevice;
use App\Services\SmartTv\TvSettings;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * A paired TV in $room; returns its token.
 */
function launcherTv(Room $room): string
{
    $token = '';
    TvDevice::factory()->for($room)->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();

    return $token;
}

function launcherHome(string $token): array
{
    return test()->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->assertOk()->json();
}

function maintenancePin(string $token, string $pin): TestResponse
{
    return test()->postJson(route('api.tv.maintenance'), ['pin' => $pin], ['Authorization' => 'Bearer '.$token]);
}

it('TV-08 offers YouTube until an admin sets the apps, then the apps in their order, and hides Entertainment in rooms switched off', function (): void {
    $lounge = Room::factory()->create(['name' => 'Room 1']);
    $quiet = Room::factory()->create(['name' => 'Room 2']);
    $loungeToken = launcherTv($lounge);
    $quietToken = launcherTv($quiet);

    expect(launcherHome($loungeToken)['apps'])->toBe([['label' => 'YouTube', 'package' => TvSettings::YOUTUBE_PACKAGE], ['label' => 'Spotify', 'package' => TvSettings::SPOTIFY_PACKAGE]]);

    Livewire::actingAs(staffUser(StaffRole::Manager))->test(SmartTvSettings::class)
        ->set('data.entertainment_apps', [
            'a' => ['label' => 'YouTube Kids', 'package' => 'com.google.android.youtube.tvkids'],
            'b' => ['label' => 'YouTube', 'package' => TvSettings::YOUTUBE_PACKAGE],
        ])
        ->set('data.entertainment_off_rooms', [$quiet->id])
        ->call('save')
        ->assertHasNoErrors();

    $loungeHome = launcherHome($loungeToken);
    $quietHome = launcherHome($quietToken);

    expect(collect($loungeHome['apps'])->pluck('package')->all())->toBe(['com.google.android.youtube.tvkids', TvSettings::YOUTUBE_PACKAGE])
        ->and(collect($loungeHome['tiles'])->pluck('key'))->toContain('entertainment')
        ->and($quietHome['apps'])->toBe([])
        ->and(collect($quietHome['tiles'])->pluck('key'))->not->toContain('entertainment');
});

it('TV-08 refuses an app that is not an Android package name', function (): void {
    Livewire::actingAs(staffUser(StaffRole::Manager))->test(SmartTvSettings::class)
        ->set('data.entertainment_apps', ['a' => ['label' => 'Bad', 'package' => 'not a package; rm -rf']])
        ->call('save')
        ->assertHasErrors(['data.entertainment_apps.a.package']);
});

it('TV-07 keeps maintenance mode locked until a PIN is set, then opens it with the right PIN only', function (): void {
    $token = launcherTv(Room::factory()->create());

    expect(launcherHome($token)['maintenance_pin_set'])->toBeFalse();
    maintenancePin($token, '1234')->assertStatus(423)->assertJson(['error' => 'no_pin']);

    Livewire::actingAs(staffUser(StaffRole::Administrator))->test(SmartTvSettings::class)
        ->set('data.new_pin', '482913')
        ->set('data.new_pin_confirmation', '482913')
        ->call('save')
        ->assertHasNoErrors();

    expect(launcherHome($token)['maintenance_pin_set'])->toBeTrue();
    maintenancePin($token, '111111')->assertStatus(422)->assertJson(['error' => 'wrong_pin', 'attempts_left' => 4]);
    maintenancePin($token, '482913')->assertOk()->assertJson(['ok' => true]);

    $this->postJson(route('api.tv.maintenance'), ['pin' => '482913'])->assertUnauthorized();

    expect(Activity::query()->where('description', 'TV maintenance mode opened')->count())->toBe(1)
        ->and(Activity::query()->where('description', 'Wrong TV maintenance PIN')->count())->toBe(1)
        ->and(Activity::query()->where('description', 'TV maintenance PIN changed')->count())->toBe(1);
});

it('TV-07 locks maintenance mode on a TV for 15 minutes after five wrong PINs', function (): void {
    $token = launcherTv(Room::factory()->create());
    $other = launcherTv(Room::factory()->create());
    app(TvSettings::class)->setMaintenancePin('482913', staffUser(StaffRole::Administrator));

    foreach (range(1, 5) as $try) {
        maintenancePin($token, '000000')->assertStatus(422);
    }

    maintenancePin($token, '482913')->assertStatus(429)->assertJson(['error' => 'locked']);
    // Another TV is not locked by this one.
    maintenancePin($other, '482913')->assertOk();

    $this->travel(16)->minutes();
    maintenancePin($token, '482913')->assertOk();
});

it('TV-07 lets only the Administrator and Owner set the PIN, and keeps only a hash out of the history', function (): void {
    Livewire::actingAs(staffUser(StaffRole::Manager))->test(SmartTvSettings::class)
        ->set('data.new_pin', '482913')
        ->set('data.new_pin_confirmation', '482913')
        ->call('save');

    expect(app(TvSettings::class)->hasMaintenancePin())->toBeFalse();

    Livewire::actingAs(staffUser(StaffRole::Owner))->test(SmartTvSettings::class)
        ->set('data.new_pin', '482913')
        ->set('data.new_pin_confirmation', '482913')
        ->call('save')
        ->assertHasNoErrors();

    $stored = (string) Setting::query()->where('key', TvSettings::MAINTENANCE_PIN)->value('value');

    expect(app(TvSettings::class)->maintenancePinMatches('482913'))->toBeTrue()
        ->and($stored)->not->toContain('482913')
        ->and(Activity::query()->where('log_name', 'settings')->get()->toJson())->not->toContain(json_encode($stored));
});

it('TV-07 asks for the PIN twice and only digits', function (): void {
    Livewire::actingAs(staffUser(StaffRole::Administrator))->test(SmartTvSettings::class)
        ->set('data.new_pin', '12ab')
        ->set('data.new_pin_confirmation', '12ab')
        ->call('save')
        ->assertHasErrors(['data.new_pin']);

    Livewire::actingAs(staffUser(StaffRole::Administrator))->test(SmartTvSettings::class)
        ->set('data.new_pin', '482913')
        ->set('data.new_pin_confirmation', '482914')
        ->call('save')
        ->assertHasErrors(['data.new_pin_confirmation']);

    expect(app(TvSettings::class)->hasMaintenancePin())->toBeFalse();
});
