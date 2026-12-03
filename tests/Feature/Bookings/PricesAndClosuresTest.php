<?php

declare(strict_types=1);

require_once __DIR__.'/BookingTestHelpers.php';

use App\Actions\Inventory\BlockRoom;
use App\Actions\Inventory\ChangeRoomTypePrice;
use App\Actions\Inventory\ReopenRoom;
use App\Enums\RoomBlockReason;
use App\Enums\StaffRole;
use App\Filament\Pages\PricesAndRoomClosures;
use App\Models\AccommodationType;
use App\Models\RoomBlock;
use App\Models\SeasonalRate;
use App\Services\Availability\AvailabilityService;
use App\Services\Pricing\RateCalculator;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-06-01 09:00', 'Africa/Johannesburg'));
});

function sastDay(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date, 'Africa/Johannesburg');
}

/**
 * @return array<string, int>
 */
function nightlyPrices(AccommodationType $type, string $arrival, string $departure): array
{
    return array_map(fn (Money $rate): int => $rate->cents, app(RateCalculator::class)->quote($type->fresh(), stay($arrival, $departure), 1)->nightlyRates);
}

it('INV-09 prices a room type differently for a period only, then the standard price again', function (): void {
    $type = AccommodationType::factory()->create(['base_nightly_rate_cents' => Money::cents(100000)]);

    app(ChangeRoomTypePrice::class)->handle($type, Money::cents(150000), sastDay('2027-06-10'), sastDay('2027-06-11'), staffUser(StaffRole::Manager));

    expect(nightlyPrices($type, '2027-06-09', '2027-06-13'))->toBe([
        '2027-06-09' => 100000, '2027-06-10' => 150000, '2027-06-11' => 150000, '2027-06-12' => 100000,
    ]);
});

it('INV-09 changes the standard price from today until changed', function (): void {
    $type = AccommodationType::factory()->create(['base_nightly_rate_cents' => Money::cents(100000)]);

    app(ChangeRoomTypePrice::class)->handle($type, Money::cents(120000), sastDay('2027-06-01'), null, staffUser(StaffRole::Manager));

    expect($type->fresh()->base_nightly_rate_cents->cents)->toBe(120000)
        ->and(fn () => app(ChangeRoomTypePrice::class)->handle($type, Money::cents(130000), sastDay('2027-06-05'), null, staffUser(StaffRole::Manager)))
        ->toThrow(InvalidArgumentException::class, 'starts today');
});

it('INV-09 lets a new period price win over an existing season, keeping the season around it', function (): void {
    $type = AccommodationType::factory()->create(['base_nightly_rate_cents' => Money::cents(100000)]);
    SeasonalRate::query()->create(['accommodation_type_id' => $type->id, 'name' => 'Festive', 'starts_on' => '2027-06-05', 'ends_on' => '2027-06-20', 'nightly_rate_cents' => Money::cents(200000)]);

    app(ChangeRoomTypePrice::class)->handle($type, Money::cents(90000), sastDay('2027-06-10'), sastDay('2027-06-12'), staffUser(StaffRole::Manager));

    expect(nightlyPrices($type, '2027-06-09', '2027-06-14'))->toBe([
        '2027-06-09' => 200000, '2027-06-10' => 90000, '2027-06-11' => 90000, '2027-06-12' => 90000, '2027-06-13' => 200000,
    ])->and(SeasonalRate::query()->where('name', 'Festive')->count())->toBe(2);
});

it('INV-09 stops a period price: removed if not started, ended last night if running', function (): void {
    $type = AccommodationType::factory()->create();
    $manager = staffUser(StaffRole::Manager);
    $coming = app(ChangeRoomTypePrice::class)->handle($type, Money::cents(150000), sastDay('2027-06-10'), sastDay('2027-06-12'), $manager);
    $running = SeasonalRate::query()->create(['accommodation_type_id' => $type->id, 'name' => 'Price change', 'starts_on' => '2027-05-28', 'ends_on' => '2027-06-05', 'nightly_rate_cents' => Money::cents(80000)]);

    app(ChangeRoomTypePrice::class)->end($coming, $manager);
    app(ChangeRoomTypePrice::class)->end($running, $manager);

    expect(SeasonalRate::query()->find($coming->id))->toBeNull()
        ->and($running->fresh()->ends_on->toDateString())->toBe('2027-05-31');
});

it('INV-09 refuses prices in the past, at zero, or from staff', function (): void {
    $type = AccommodationType::factory()->create();
    $change = app(ChangeRoomTypePrice::class);

    expect(fn () => $change->handle($type, Money::cents(100000), sastDay('2027-05-30'), sastDay('2027-06-02'), staffUser(StaffRole::Manager)))->toThrow(InvalidArgumentException::class, 'past')
        ->and(fn () => $change->handle($type, Money::cents(0), sastDay('2027-06-02'), sastDay('2027-06-03'), staffUser(StaffRole::Manager)))->toThrow(InvalidArgumentException::class, 'above zero')
        ->and(fn () => $change->handle($type, Money::cents(100000), sastDay('2027-06-02'), sastDay('2027-06-03'), staffUser(StaffRole::Receptionist)))->toThrow(AuthorizationException::class);
});

it('INV-09 reopens a closed room from a night, keeping the nights before closed', function (): void {
    $type = AccommodationType::factory()->withRooms(1)->create();
    $room = $type->rooms()->first();
    $block = app(BlockRoom::class)->handle($room, stay('2027-06-01', '2027-06-10'), RoomBlockReason::Maintenance);
    $availability = app(AvailabilityService::class);

    app(ReopenRoom::class)->handle($block, sastDay('2027-06-05'), staffUser(StaffRole::Manager));

    expect($availability->availableRooms($type, stay('2027-06-04', '2027-06-05')))->toBeEmpty()
        ->and($availability->availableRooms($type, stay('2027-06-05', '2027-06-10')))->toHaveCount(1)
        ->and($block->fresh()->ends_on->toDateString())->toBe('2027-06-05')
        ->and($block->fresh()->released_at)->toBeNull();

    app(ReopenRoom::class)->handle($block->fresh(), sastDay('2027-06-01'), staffUser(StaffRole::Manager));

    expect($block->fresh()->released_at)->not->toBeNull()
        ->and($availability->availableRooms($type, stay('2027-06-01', '2027-06-05')))->toHaveCount(1);
});

it('INV-09 changes a price and closes and reopens a room on the page, for management only', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $type = AccommodationType::factory()->withRooms(1)->create(['name' => 'Garden Room', 'base_nightly_rate_cents' => Money::cents(100000)]);
    $room = $type->rooms()->first();
    $this->actingAs(staffUser(StaffRole::Manager));

    $page = Livewire::test(PricesAndRoomClosures::class)->assertOk()->assertSee('Garden Room')->assertSee('All rooms are open.')
        ->callAction('changePrice', ['accommodation_type_id' => $type->id, 'price' => '1500.00', 'duration' => 'period', 'first_night' => '2027-06-10', 'last_night' => '2027-06-12'])
        ->assertHasNoActionErrors()
        ->callAction('closeRoom', ['room_id' => $room->id, 'first_night' => '2027-06-02', 'last_night' => '2027-06-04', 'reason' => RoomBlockReason::Maintenance->value])
        ->assertHasNoActionErrors()
        ->assertSee('Closed rooms')
        ->assertSee('2 Jun 2027 – 4 Jun 2027');

    $block = RoomBlock::query()->sole();
    $page->callAction('reopenRoom', ['from_night' => '2027-06-02'], ['block' => $block->id])->assertHasNoActionErrors();

    expect(nightlyPrices($type, '2027-06-10', '2027-06-11'))->toBe(['2027-06-10' => 150000])
        ->and($block->ends_on->toDateString())->toBe('2027-06-05')
        ->and($block->fresh()->released_at)->not->toBeNull();

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(PricesAndRoomClosures::class)->assertForbidden();
});
