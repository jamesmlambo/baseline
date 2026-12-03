<?php

declare(strict_types=1);

require_once __DIR__.'/BookingTestHelpers.php';

use App\Actions\Inventory\BlockRoom;
use App\Enums\RoomBlockReason;
use App\Enums\StaffRole;
use App\Filament\Resources\AccommodationTypes\Pages\EditAccommodationType;
use App\Filament\Resources\AccommodationTypes\Pages\ListAccommodationTypes;
use App\Models\AccommodationType;
use App\Models\Room;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->travelTo(now('Africa/Johannesburg')->setDate(2027, 9, 1)->setTime(9, 0));
});

it('INV-08 deletes the ticked room types that were never booked, keeps booked ones and says so', function (): void {
    $this->actingAs(staffUser(StaffRole::Owner));
    $unused = AccommodationType::factory()->withRooms(2)->create(['name' => 'Old Annex', 'sort_order' => 1]);
    $blocked = AccommodationType::factory()->withRooms(1)->create(['name' => 'Garden Cottage', 'sort_order' => 2]);
    app(BlockRoom::class)->handle($blocked->rooms()->first(), stay('2027-10-01', '2027-10-03'), RoomBlockReason::Maintenance);
    $booked = AccommodationType::factory()->withRooms(1)->create(['name' => 'Luxury Room', 'sort_order' => 3]);
    bookType($booked, stay('2027-10-02', '2027-10-04'));

    Livewire::test(ListAccommodationTypes::class)
        ->callTableBulkAction('deleteSelected', [$unused, $blocked, $booked])
        ->assertNotified(Notification::make()->title('Deleted: Old Annex, Garden Cottage')->success()->persistent()
            ->body('Not deleted: Luxury Room. They have bookings, so they are kept for the booking history. Switch off "Bookable" to hide them from guests.'));

    expect(AccommodationType::query()->pluck('name')->all())->toBe(['Luxury Room'])
        ->and(Room::query()->count())->toBe(1)
        ->and(DB::table('room_blocks')->count())->toBe(0);
});

it('INV-08 deletes one room type from its edit page, and greys the button out for a booked one', function (): void {
    $this->actingAs(staffUser(StaffRole::Manager));
    $unused = AccommodationType::factory()->withRooms(1)->create(['name' => 'Old Annex']);
    $booked = AccommodationType::factory()->withRooms(1)->create();
    bookType($booked, stay('2027-10-02', '2027-10-04'));

    Livewire::test(EditAccommodationType::class, ['record' => $booked->getRouteKey()])
        ->assertActionDisabled('delete');

    Livewire::test(EditAccommodationType::class, ['record' => $unused->getRouteKey()])
        ->callAction('delete')
        ->assertNotified('Deleted: Old Annex')
        ->assertRedirect();

    expect(AccommodationType::query()->whereKey($unused->id)->exists())->toBeFalse()
        ->and(AccommodationType::query()->whereKey($booked->id)->exists())->toBeTrue();
});

it('INV-08 does not let reception delete room types', function (): void {
    $this->actingAs(staffUser(StaffRole::Receptionist));
    $type = AccommodationType::factory()->withRooms(1)->create();

    Livewire::test(ListAccommodationTypes::class)
        ->assertTableBulkActionHidden('deleteSelected');

    expect(AccommodationType::query()->whereKey($type->id)->exists())->toBeTrue();
});

it('INV-08 deletes a never-booked room type from the command line, and keeps a booked one', function (): void {
    staffUser(StaffRole::Owner);
    AccommodationType::factory()->withRooms(2)->create(['slug' => 'old-duplicate']);
    $booked = AccommodationType::factory()->withRooms(1)->create(['slug' => 'garden-room']);
    bookType($booked, stay('2027-05-01', '2027-05-03'));

    $this->artisan('app:delete-room-type', ['slug' => 'old-duplicate', '--force' => true])->expectsOutputToContain('Deleted')->assertSuccessful();
    $this->artisan('app:delete-room-type', ['slug' => 'garden-room', '--force' => true])->expectsOutputToContain('has been booked before')->assertFailed();
    $this->artisan('app:delete-room-type', ['slug' => 'no-such-room', '--force' => true])->expectsOutputToContain('nothing to delete')->assertSuccessful();

    expect(AccommodationType::query()->where('slug', 'old-duplicate')->exists())->toBeFalse()
        ->and(AccommodationType::query()->where('slug', 'garden-room')->exists())->toBeTrue();
});
