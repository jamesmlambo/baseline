<?php

declare(strict_types=1);

require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Actions\Reception\AddCharge;
use App\Enums\BookingStatus;
use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\KitchenTicketStatus;
use App\Enums\ReviewStatus;
use App\Enums\StaffRole;
use App\Enums\TvCheckoutMode;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Models\Booking;
use App\Models\GuestRequest;
use App\Models\KitchenTicket;
use App\Models\MenuCategoryRule;
use App\Models\MenuItem;
use App\Models\Review;
use App\Models\TvDevice;
use App\Services\Leisure\KitchenTickets;
use App\Services\Portal\GuestRequests;
use App\Services\SmartTv\TvHome;
use App\Services\SmartTv\TvSettings;
use App\Support\Money;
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
 * A paired TV in the room of $stay; returns [token, stay key].
 *
 * @return array{0: string, 1: string}
 */
function foodRoomTv(Booking $stay): array
{
    $token = '';
    $device = TvDevice::factory()->for(portalRoom($stay))->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();

    return [$token, app(TvHome::class)->stayKey($device, $stay)];
}

function foodTvCall(string $method, string $route, string $token, array $data = []): TestResponse
{
    return test()->json($method, route($route), $data, ['Authorization' => 'Bearer '.$token]);
}

function foodToastie(): MenuItem
{
    return MenuItem::query()->create(['category' => 'Light meals', 'name' => 'Toastie', 'allergens' => 'Gluten', 'price_cents' => 7_000, 'is_available' => true, 'is_demo' => true]);
}

function foodPlaceOrder(string $token, string $stayKey, array $items, array $extra = []): TestResponse
{
    return foodTvCall('POST', 'api.tv.food.store', $token, $extra + ['items' => $items, 'charge_to_room' => true, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey]);
}

function foodPressCheckout(string $token, string $stayKey, array $extra = []): TestResponse
{
    return foodTvCall('POST', 'api.tv.checkout.store', $token, $extra + ['idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey]);
}

function foodCheckoutMode(TvCheckoutMode $mode): void
{
    app(TvSettings::class)->save(['greeting_style' => 'title_surname', 'tiles' => ['food', 'check_out'], 'background_photos' => [], 'poll_seconds' => 20, 'checkout_mode' => $mode->value]);
}

// --- Order food (TV-12) -----------------------------------------------------------------------

it('TV-12 shows the menu with rand prices and marks categories outside their ordering hours', function (): void {
    $stay = portalStay();
    [$token] = foodRoomTv($stay);
    foodToastie();
    MenuItem::query()->create(['category' => 'Breakfast', 'name' => 'Eggs', 'price_cents' => 8_000, 'is_available' => true, 'is_demo' => true]);
    MenuItem::query()->create(['category' => 'Light meals', 'name' => 'Off the menu', 'price_cents' => 1_000, 'is_available' => false, 'is_demo' => true]);
    MenuCategoryRule::query()->create(['category' => 'Breakfast', 'orders_open_at' => '06:00', 'orders_close_at' => '10:30']);

    $menu = collect(foodTvCall('GET', 'api.tv.food', $token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json('menu'))->keyBy('name');

    expect($menu->keys()->all())->toEqualCanonicalizing(['Toastie', 'Eggs'])
        ->and($menu['Toastie'])->toMatchArray(['price' => Money::cents(7_000)->format(), 'orderable' => true, 'allergens' => 'Gluten'])
        ->and($menu['Eggs'])->toMatchArray(['orderable' => false, 'closed_note' => 'Breakfast orders are taken between 06:00–10:30.']);
});

it('TV-12 offers breakfast for the mornings still open and orders it for the chosen one', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);
    $breakfast = MenuItem::query()->create(['category' => 'Breakfast', 'name' => 'Breakfast', 'price_cents' => 15_000, 'is_available' => true, 'is_demo' => true]);
    MenuCategoryRule::query()->create(['category' => 'Breakfast', 'order_ahead_until' => '06:00']);

    foodTvCall('GET', 'api.tv.food', $token)->assertOk()
        ->assertJsonPath('menu.0.orderable', true)
        ->assertJsonPath('menu.0.serve_days', [['date' => '2027-06-11', 'label' => 'Fri 11 Jun'], ['date' => '2027-06-12', 'label' => 'Sat 12 Jun']]);

    foodPlaceOrder($token, $stayKey, [['id' => $breakfast->id, 'quantity' => 2]], ['served_on' => '2027-06-12'])
        ->assertCreated()->assertJsonPath('order.served_on', 'for Sat 12 Jun');
    foodPlaceOrder($token, $stayKey, [['id' => $breakfast->id, 'quantity' => 1]], ['served_on' => '2027-06-10'])
        ->assertUnprocessable()->assertJsonPath('error', 'refused');

    $this->travelTo(CarbonImmutable::parse('2027-06-12 06:00', 'Africa/Johannesburg'));
    foodTvCall('GET', 'api.tv.food', $token)->assertJsonPath('menu.0.orderable', false)->assertJsonPath('menu.0.serve_days', []);
});
it('TV-12 sends an order to the kitchen once, however often the TV sends it, and shows where it is', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);
    $item = foodToastie();
    $key = (string) Str::uuid();

    foodPlaceOrder($token, $stayKey, [['id' => $item->id, 'quantity' => 2]], ['idempotency_key' => $key, 'note' => 'No butter'])
        ->assertCreated()->assertJsonPath('order.status', 'Sent to the kitchen')->assertJsonPath('order.items', ['2 × Toastie']);
    foodPlaceOrder($token, $stayKey, [['id' => $item->id, 'quantity' => 2]], ['idempotency_key' => $key, 'note' => 'No butter'])->assertOk();

    $order = GuestRequest::query()->sole();
    expect($order)->type->toBe(GuestRequestType::Meal)->source->toBe(GuestRequest::SOURCE_TV)->charge_to_room->toBeTrue()->details->toBe('No butter')
        ->and($order->total_cents->cents)->toBe(14_000)
        ->and(KitchenTicket::query()->where('guest_request_id', $order->id)->count())->toBe(1);

    app(KitchenTickets::class)->advance(KitchenTicket::query()->sole(), KitchenTicketStatus::Preparing, staffUser(StaffRole::Manager));
    foodTvCall('GET', 'api.tv.food', $token)->assertOk()->assertJsonPath('orders.0.status', 'Being prepared')->assertJsonPath('orders.0.open', true);
});

it('TV-12 bills a room-charged order once, when reception marks it delivered', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);
    foodPlaceOrder($token, $stayKey, [['id' => foodToastie()->id, 'quantity' => 1]])->assertCreated();

    app(GuestRequests::class)->complete(GuestRequest::query()->sole(), staffUser(StaffRole::Receptionist));

    expect($stay->fresh()->balanceDue()->cents)->toBe(7_000);
    foodTvCall('GET', 'api.tv.food', $token)->assertJsonPath('orders.0.status', 'Delivered')->assertJsonPath('orders.0.open', false);
});

it('TV-12 refuses closed or unavailable items and orders meant for a stay that has ended', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);
    $eggs = MenuItem::query()->create(['category' => 'Breakfast', 'name' => 'Eggs', 'price_cents' => 8_000, 'is_available' => true, 'is_demo' => true]);
    MenuCategoryRule::query()->create(['category' => 'Breakfast', 'orders_open_at' => '06:00', 'orders_close_at' => '10:30']);
    $gone = MenuItem::query()->create(['category' => 'Light meals', 'name' => 'Gone', 'price_cents' => 1_000, 'is_available' => false, 'is_demo' => true]);

    foodPlaceOrder($token, $stayKey, [['id' => $eggs->id, 'quantity' => 1]])->assertUnprocessable()->assertJsonPath('error', 'refused');
    foodPlaceOrder($token, $stayKey, [['id' => $gone->id, 'quantity' => 1]])->assertUnprocessable()->assertJsonPath('error', 'refused');
    foodPlaceOrder($token, str_repeat('a', 64), [['id' => foodToastie()->id, 'quantity' => 1]])->assertStatus(409)->assertJsonPath('error', 'no_stay');

    expect(GuestRequest::query()->count())->toBe(0);
});

// --- Check out (TV-14) and feedback (TV-15) ---------------------------------------------------

it('TV-14 asks reception by default, once however often the guest presses, and leaves the stay checked in', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);

    foodTvCall('GET', 'api.tv.checkout', $token)->assertOk()->assertJsonPath('mode', 'reception')->assertJsonPath('can_check_out_now', false)->assertJsonPath('requested', false);

    foodPressCheckout($token, $stayKey)->assertStatus(202)->assertJsonPath('checked_out', false)->assertJsonPath('requested', true);
    foodPressCheckout($token, $stayKey)->assertStatus(202);

    $request = GuestRequest::query()->sole();
    expect($request)->type->toBe(GuestRequestType::Checkout)->source->toBe(GuestRequest::SOURCE_TV)->status->toBe(GuestRequestStatus::New)
        ->and($stay->fresh()->status)->toBe(BookingStatus::CheckedIn);
    foodTvCall('GET', 'api.tv.checkout', $token)->assertJsonPath('requested', true);
});

it('TV-14 checks a settled stay out at once in automatic mode, and a repeated press gets the same answer', function (): void {
    foodCheckoutMode(TvCheckoutMode::Automatic);
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);
    $key = (string) Str::uuid();

    foodTvCall('GET', 'api.tv.checkout', $token)->assertJsonPath('can_check_out_now', true)->assertJsonPath('farewell.text', TvSettings::DEFAULT_FAREWELL);

    foodPressCheckout($token, $stayKey, ['idempotency_key' => $key])->assertOk()->assertJsonPath('checked_out', true)->assertJsonPath('farewell.seconds', 20);
    foodPressCheckout($token, $stayKey, ['idempotency_key' => $key])->assertOk()->assertJsonPath('checked_out', true);

    expect($stay->fresh()->status)->toBe(BookingStatus::CheckedOut)
        ->and($stay->fresh()->statusHistory()->where('to_status', BookingStatus::CheckedOut->value)->value('reason'))->toContain('on the room TV');
    foodTvCall('GET', 'api.tv.checkout', $token)->assertStatus(409);
    foodTvCall('GET', 'api.tv.home', $token)->assertJsonPath('stay_key', null);
    foodPressCheckout($token, $stayKey)->assertStatus(409);
});

it('TV-14 sends a stay that owes money or has a food order open to reception, even in automatic mode', function (): void {
    foodCheckoutMode(TvCheckoutMode::Automatic);
    $owing = portalStay();
    app(AddCharge::class)->handle($owing, 'Minibar', 1, Money::cents(5_000), staffUser(StaffRole::Receptionist));
    [$token, $stayKey] = foodRoomTv($owing);

    foodTvCall('GET', 'api.tv.checkout', $token)->assertJsonPath('can_check_out_now', false)->assertJsonPath('reasons.0', 'There is '.Money::cents(5_000)->format().' still to pay.');
    foodPressCheckout($token, $stayKey)->assertStatus(202)->assertJsonPath('checked_out', false);
    expect($owing->fresh()->status)->toBe(BookingStatus::CheckedIn);

    $hungry = portalStay();
    [$hungryToken, $hungryKey] = foodRoomTv($hungry);
    foodPlaceOrder($hungryToken, $hungryKey, [['id' => foodToastie()->id, 'quantity' => 1]], ['charge_to_room' => false])->assertCreated();

    foodPressCheckout($hungryToken, $hungryKey)->assertStatus(202)->assertJsonPath('message', 'Reception has been told you would like to check out. A food order is still on its way.');
    expect($hungry->fresh()->status)->toBe(BookingStatus::CheckedIn);
});

it('TV-14 follows the stay\'s own TV checkout choice set by reception on the booking', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);
    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::test(ViewBooking::class, ['record' => $stay->getRouteKey()])
        ->callAction('tvCheckout', ['tv_checkout_mode' => TvCheckoutMode::Automatic->value])
        ->assertHasNoActionErrors();

    expect($stay->fresh()->tv_checkout_mode)->toBe(TvCheckoutMode::Automatic);
    foodPressCheckout($token, $stayKey)->assertOk()->assertJsonPath('checked_out', true);
});

it('TV-15 keeps optional stars and a comment as the stay\'s review for moderation, without blocking checkout', function (): void {
    $stay = portalStay();
    [$token, $stayKey] = foodRoomTv($stay);

    foodPressCheckout($token, $stayKey, ['rating' => 5, 'comment' => 'Lovely stay'])->assertStatus(202);
    foodPressCheckout($token, $stayKey, ['rating' => 1])->assertStatus(202);

    expect(Review::query()->sole())->booking_id->toBe($stay->id)->rating->toBe(5)->comment->toBe('Lovely stay')
        ->status->toBe(ReviewStatus::Pending)->consent_to_publish->toBeFalse();
    foodTvCall('GET', 'api.tv.checkout', $token)->assertJsonPath('can_review', false);
    foodPressCheckout($token, $stayKey, ['rating' => 9])->assertUnprocessable();
});

it('TV-14 saves the checkout mode and goodbye screen in the Smart TV settings', function (): void {
    app(TvSettings::class)->save(['greeting_style' => 'title_surname', 'tiles' => ['check_out'], 'background_photos' => [], 'poll_seconds' => 20,
        'checkout_mode' => 'automatic', 'farewell_text' => '  Go well!  ', 'farewell_seconds' => 500]);

    $settings = app(TvSettings::class);
    expect($settings->checkoutMode())->toBe(TvCheckoutMode::Automatic)
        ->and($settings->farewellText())->toBe('Go well!')
        ->and($settings->farewellSeconds())->toBe(TvSettings::MAX_FAREWELL_SECONDS);
});
