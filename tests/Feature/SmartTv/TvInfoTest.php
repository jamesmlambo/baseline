<?php

declare(strict_types=1);

use App\Enums\AmenityCategory;
use App\Enums\StaffRole;
use App\Filament\Pages\SmartTvSettings;
use App\Models\Amenity;
use App\Models\Room;
use App\Models\Setting;
use App\Models\TvDevice;
use App\Services\SmartTv\TvInfo;
use Filament\Facades\Filament;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

function infoTv(): string
{
    $token = '';
    TvDevice::factory()->for(Room::factory())->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();

    return $token;
}

it('TV-19 needs a paired TV for the info screens', function (): void {
    $this->getJson(route('api.tv.info'))->assertUnauthorized();
    $this->getJson(route('api.tv.info'), ['Authorization' => 'Bearer not-a-token'])->assertUnauthorized();
});

it('TV-19 saves the Wi-Fi networks and password from the TV settings page and shows them with a QR code on the TV', function (): void {
    $token = infoTv();

    Livewire::actingAs(staffUser(StaffRole::Manager))->test(SmartTvSettings::class)
        ->set('data.wifi_networks', ['Guest North', 'Guest South', 'Guest North'])
        ->set('data.new_wifi_password', 'test-wifi-secret')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('data.new_wifi_password', null);

    $wifi = $this->getJson(route('api.tv.info'), ['Authorization' => 'Bearer '.$token])
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('wifi');

    expect(collect($wifi['networks'])->pluck('name')->all())->toBe(['Guest North', 'Guest South'])
        ->and($wifi['password'])->toBe('test-wifi-secret')
        ->and(collect($wifi['networks'][0]['qr'])->every(fn (string $row): bool => preg_match('/^[01]+$/', $row) === 1))->toBeTrue()
        ->and(count($wifi['networks'][0]['qr']))->toBe(strlen($wifi['networks'][0]['qr'][0]))
        ->and(collect(launcherHomeTiles($token)))->toContain('wifi');

    // Saving again with the password left empty keeps it; the guest portal reads the same settings.
    Livewire::actingAs(staffUser(StaffRole::Manager))->test(SmartTvSettings::class)->call('save')->assertHasNoErrors();

    expect(app(TvInfo::class)->wifiPassword())->toBe('test-wifi-secret')
        ->and(app(TvInfo::class)->wifiNetworks())->toBe(['Guest North', 'Guest South']);
});

it('TV-19 keeps the Wi-Fi password out of the settings history and logs only who changed it', function (): void {
    $manager = staffUser(StaffRole::Manager);

    Livewire::actingAs($manager)->test(SmartTvSettings::class)
        ->set('data.wifi_networks', ['Guest North'])
        ->set('data.new_wifi_password', 'test-wifi-secret')
        ->call('save');

    expect(Activity::query()->get()->toJson())->not->toContain('test-wifi-secret')
        ->and(Activity::query()->where('log_name', 'smart_tv')->where('description', 'Guest Wi-Fi password changed')->where('causer_id', $manager->id)->exists())->toBeTrue();
});

it('TV-19 hides the Wi-Fi tile until a network is set', function (): void {
    $token = infoTv();

    expect(launcherHomeTiles($token))->not->toContain('wifi')->toContain('lodge_info');
});

it('TV-19 shows only the lodge information that is set and leaves DEMO amenities out', function (): void {
    $token = infoTv();
    Setting::query()->updateOrCreate(['key' => 'portal.welcome'], ['group' => 'portal', 'label' => 'Welcome', 'type' => 'string', 'value' => '  Make yourself at home.  ']);
    Setting::query()->updateOrCreate(['key' => 'booking.check_out_time'], ['group' => 'booking', 'label' => 'Check-out', 'type' => 'string', 'value' => '10:00:00']);
    Setting::query()->updateOrCreate(['key' => 'portal.facility_hours'], ['group' => 'portal', 'label' => 'Hours', 'type' => 'string', 'value' => '   ']);
    Amenity::query()->create(['name' => 'Real pool', 'category' => AmenityCategory::Property, 'is_published' => true, 'is_demo' => false, 'sort_order' => 1]);
    Amenity::query()->create(['name' => 'Demo spa', 'category' => AmenityCategory::Property, 'is_published' => true, 'is_demo' => true, 'sort_order' => 2]);
    Amenity::query()->create(['name' => 'Hidden gym', 'category' => AmenityCategory::Property, 'is_published' => false, 'is_demo' => false, 'sort_order' => 3]);

    $info = $this->getJson(route('api.tv.info'), ['Authorization' => 'Bearer '.$token])->assertOk()->json('info');

    expect($info['welcome'])->toBe('Make yourself at home.')
        ->and($info['check_out'])->toBe('10:00')
        ->and($info['facility_hours'])->toBeNull()
        ->and(collect($info['amenities'])->pluck('name')->all())->toBe(['Real pool']);
});

/**
 * @return list<string>
 */
function launcherHomeTiles(string $token): array
{
    return collect(test()->getJson(route('api.tv.home'), ['Authorization' => 'Bearer '.$token])->assertOk()->json('tiles'))->pluck('key')->all();
}
