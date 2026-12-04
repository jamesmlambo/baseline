<?php

declare(strict_types=1);

require_once __DIR__.'/../Portal/PortalTestHelpers.php';

use App\Actions\Reception\AddCharge;
use App\Actions\Reception\CheckOut;
use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\PaymentMethod;
use App\Enums\StaffRole;
use App\Mail\InvoiceMail;
use App\Models\Booking;
use App\Models\GuestRequest;
use App\Models\Room;
use App\Models\TvDevice;
use App\Services\Payments\PaymentLedger;
use App\Services\SmartTv\TvHome;
use App\Services\SmartTv\TvInfo;
use App\Services\SmartTv\TvStay;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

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
function stayTv(Booking $stay): array
{
    $token = '';
    $device = TvDevice::factory()->for(portalRoom($stay))->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();

    return [$device, $token, app(TvHome::class)->stayKey($device, $stay)];
}

function stayCall(string $method, string $route, string $token, array $data = []): TestResponse
{
    return test()->json($method, route($route), $data, ['Authorization' => 'Bearer '.$token]);
}

/**
 * A checked-in stay with R100 of minibar on top of the paid room, so something is still owed.
 */
function stayOwing(): Booking
{
    $stay = portalStay();
    app(AddCharge::class)->handle($stay, 'Minibar', 2, Money::cents(5_000), staffUser(StaffRole::Receptionist));

    return $stay->fresh();
}

function stayAction(string $token, string $stayKey, string $action, array $extra = []): TestResponse
{
    return stayCall('POST', 'api.tv.stay.act', $token, ['action' => $action, 'idempotency_key' => (string) Str::uuid(), 'stay_key' => $stayKey] + $extra);
}

it('TV-13 shows the stay dates, nights left, the bill and a pay code that opens the room portal', function (): void {
    $stay = stayOwing();
    [$device, $token] = stayTv($stay);

    $myStay = stayCall('GET', 'api.tv.stay', $token)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->json();
    $balance = $stay->balanceDue();

    expect($myStay)
        ->arrival->toBe($stay->arrival_date->format('D j M'))
        ->departure->toBe($stay->departure_date->format('D j M'))
        ->nights->toBe($stay->nights())
        ->nights_left->toBe($stay->nights())
        ->total->toBe($stay->owedTotal()->format())
        ->balance->toBe($balance->format())
        ->and($balance->cents)->toBe(10_000)
        ->and($myStay['charges'])->toContain(['label' => 'Minibar × 2', 'amount' => Money::cents(10_000)->format()])
        ->and($myStay)
        ->settled->toBeFalse()
        ->and($myStay['charges'])->not->toBeEmpty()
        ->and($myStay['payments'])->not->toBeEmpty()
        ->and($myStay['pay_qr'])->toBe(TvInfo::qrRows($device->room->portalUrl()))
        ->and(json_encode($myStay))->not->toContain('guest@example.test')->not->toContain((string) $stay->public_token);

    $this->travelTo(CarbonImmutable::parse($stay->departure_date->toDateString().' 08:00', 'Africa/Johannesburg'));
    expect(stayCall('GET', 'api.tv.stay', $token)->json('nights_left'))->toBe(0);
});

it('TV-13 hides the pay code once the bill is settled', function (): void {
    $stay = stayOwing();
    [, $token] = stayTv($stay);
    app(PaymentLedger::class)->recordAtReception($stay, PaymentMethod::Cash, $stay->balanceDue(), staffUser(StaffRole::Receptionist));

    expect(stayCall('GET', 'api.tv.stay', $token)->json())->settled->toBeTrue()->pay_qr->toBe([]);
});

it('TV-13 emails the statement to the address on the booking once, however often it is pressed', function (): void {
    $stay = portalStay();
    [, $token, $stayKey] = stayTv($stay);
    $key = (string) Str::uuid();

    stayCall('POST', 'api.tv.stay.act', $token, ['action' => 'email_statement', 'idempotency_key' => $key, 'stay_key' => $stayKey])->assertOk();
    // The same press again (a retry) is answered as sent; a new press within the cooldown is refused.
    stayCall('POST', 'api.tv.stay.act', $token, ['action' => 'email_statement', 'idempotency_key' => $key, 'stay_key' => $stayKey])->assertOk();
    stayAction($token, $stayKey, 'email_statement')->assertUnprocessable();

    Mail::assertSent(InvoiceMail::class, 1);
    Mail::assertSent(InvoiceMail::class, fn (InvoiceMail $mail): bool => $mail->hasTo($stay->guest->email) && $mail->invoice->is($stay->currentInvoice()));

    $this->travel(TvStay::STATEMENT_COOLDOWN_MINUTES)->minutes();
    stayAction($token, $stayKey, 'email_statement')->assertOk();
    Mail::assertSent(InvoiceMail::class, 2);
});

it('TV-13 tells reception about more nights or a late checkout without changing the booking', function (): void {
    $stay = portalStay();
    [$device, $token, $stayKey] = stayTv($stay);
    $departure = $stay->departure_date->toDateString();
    $key = (string) Str::uuid();

    stayCall('POST', 'api.tv.stay.act', $token, ['action' => 'extend', 'nights' => 2, 'idempotency_key' => $key, 'stay_key' => $stayKey])->assertCreated();
    stayCall('POST', 'api.tv.stay.act', $token, ['action' => 'extend', 'nights' => 2, 'idempotency_key' => $key, 'stay_key' => $stayKey])->assertOk();
    stayAction($token, $stayKey, 'late_checkout')->assertCreated();
    stayAction($token, $stayKey, 'extend', ['nights' => 30])->assertUnprocessable();

    $asked = GuestRequest::query()->where('booking_id', $stay->id)->orderBy('id')->get();

    expect($asked->pluck('details')->all())->toBe(['Would like to stay 2 more nights (please confirm with the guest)', 'Would like a late checkout (please confirm with the guest)'])
        ->and($asked->every(fn (GuestRequest $request): bool => $request->type === GuestRequestType::Other && $request->status === GuestRequestStatus::New
            && $request->source === GuestRequest::SOURCE_TV && $request->tv_device_id === $device->id))->toBeTrue()
        ->and($stay->fresh()->departure_date->toDateString())->toBe($departure);
});

it('TV-13 shows nothing and accepts nothing without a checked-in stay or with an old stay key', function (): void {
    $stay = portalStay();
    [, $token, $stayKey] = stayTv($stay);
    $emptyToken = '';
    TvDevice::factory()->for(Room::factory())->withToken(function (string $plain) use (&$emptyToken): void {
        $emptyToken = $plain;
    })->create();

    stayCall('GET', 'api.tv.stay', $emptyToken)->assertConflict();
    stayAction($token, str_repeat('a', 64), 'late_checkout')->assertConflict();

    app(CheckOut::class)->handle($stay->fresh(), staffUser(StaffRole::Receptionist));

    stayCall('GET', 'api.tv.stay', $token)->assertConflict();
    stayAction($token, $stayKey, 'email_statement')->assertConflict();
    Mail::assertNotSent(InvoiceMail::class);
    $this->getJson(route('api.tv.stay'))->assertUnauthorized();
});
