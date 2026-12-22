<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Models\Booking;
use App\Models\Payment;
use App\Services\Payments\Gateways\PayfastGateway;
use App\Services\Payments\PaymentGatewayManager;
use App\Support\Money;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/** PayFast's published sandbox test merchant (developers.payfast.co.za, "Test transaction setup"). */
const PAYFAST_TEST_PASSPHRASE = 'jt7NOE43FZPn';

const PAYFAST_SOURCE_IP = '197.97.145.150';

beforeEach(function (): void {
    seedFinanceSettings();
    RateLimiter::clear('enquiries');
    Mail::fake();

    config([
        'payments.gateway' => 'payfast',
        'payments.gateways.payfast' => [
            'merchant_id' => '10000100',
            'merchant_key' => '46f0cd694581a',
            'passphrase' => PAYFAST_TEST_PASSPHRASE,
            'sandbox' => true,
        ],
    ]);

    Http::preventStrayRequests();
});

function payfastBooking(array $overrides = []): Booking
{
    $type = financeRoomType();

    test()->post('/book', [
        'accommodation_type_id' => $type->id,
        'arrival' => '2027-06-10',
        'departure' => '2027-06-12',
        'adults' => 2,
        'children' => 0,
        'first_name' => 'Lerato',
        'last_name' => 'Demo',
        'email' => 'Lerato@Example.test',
        'phone' => '082 555 0101',
        'id_number' => '8001015009087',
        'country' => 'ZA',
        'payment_method' => 'card',
        'accept_terms' => '1',
        ...$overrides,
    ]);

    return Booking::query()->sole();
}

/**
 * PayFast's documented signature, written out separately from the gateway: non-blank fields in order,
 * values trimmed and urlencode()d, then "&passphrase=…", MD5.
 *
 * @param  array<string, string>  $fields
 */
function payfastDocumentedSignature(array $fields, bool $trimAndSkipBlank = true): string
{
    $string = '';

    foreach ($fields as $key => $value) {
        if ($trimAndSkipBlank && trim($value) === '') {
            continue;
        }

        $string .= $key.'='.urlencode($trimAndSkipBlank ? trim($value) : $value).'&';
    }

    return md5($string.'passphrase='.urlencode(PAYFAST_TEST_PASSPHRASE));
}

/**
 * Post an ITN as PayFast does: form-encoded, fields in PayFast's order, signature last.
 *
 * @param  array<string, string>  $overrides
 */
function sendPayfastItn(Payment $payment, array $overrides = [], ?string $signature = null, string $ip = PAYFAST_SOURCE_IP): TestResponse
{
    $fields = [
        'm_payment_id' => $payment->gateway_reference,
        'pf_payment_id' => '1089250',
        'payment_status' => 'COMPLETE',
        'item_name' => 'Booking '.$payment->payer_reference,
        'item_description' => '',
        'amount_gross' => number_format($payment->amount_cents->cents / 100, 2, '.', ''),
        'amount_fee' => '-4.60',
        'amount_net' => '195.40',
        'custom_str1' => '',
        'name_first' => 'Test',
        'name_last' => 'Buyer',
        'email_address' => 'buyer@example.test',
        'merchant_id' => '10000100',
        ...$overrides,
    ];

    $fields['signature'] = $signature ?? payfastDocumentedSignature($fields, trimAndSkipBlank: false);

    return test()->call('POST', '/webhooks/payments/payfast', [], [], [], [
        'CONTENT_TYPE' => 'application/x-www-form-urlencoded',
        'REMOTE_ADDR' => $ip,
    ], http_build_query($fields));
}

function payfastConfirms(string $answer = 'VALID'): void
{
    Http::fake(['https://sandbox.payfast.co.za/eng/query/validate' => Http::response($answer)]);
}

function startPayfastPayment(): array
{
    $booking = payfastBooking();
    $redirect = test()->post(route('booking.pay', $booking->public_token), ['card' => 'credit']);

    return [$booking, Payment::query()->sole(), (string) $redirect->headers->get('Location')];
}

it('PAY-05 sends the guest to PayFast with a correctly signed form and confirms the booking on a verified ITN', function (): void {
    [$booking, $payment, $location] = startPayfastPayment();

    expect($payment->gateway)->toBe('payfast')
        ->and($payment->status)->toBe(PaymentRecordStatus::Initiated)
        ->and($location)->toContain('/payments/payfast/'.$payment->gateway_reference);

    $page = test()->get($location)->assertOk()->assertSee('https://sandbox.payfast.co.za/eng/process', false);

    $expected = [
        'merchant_id' => '10000100',
        'merchant_key' => '46f0cd694581a',
        'return_url' => route('booking.return', $booking->public_token),
        'cancel_url' => route('booking.show', [$booking->public_token, 'payment' => 'cancelled']),
        'notify_url' => route('webhooks.payments', 'payfast'),
        'm_payment_id' => $payment->gateway_reference,
        'amount' => number_format($payment->amount_cents->cents / 100, 2, '.', ''),
        'item_name' => 'Booking '.$booking->reference,
        'payment_method' => 'cc',
    ];

    foreach ([...$expected, 'signature' => payfastDocumentedSignature($expected)] as $name => $value) {
        $page->assertSee('name="'.$name.'" value="'.e($value).'"', false);
    }

    $page->assertDontSee('Lerato')->assertDontSee('Example.test');

    payfastConfirms();
    sendPayfastItn($payment)->assertOk()->assertJson(['outcome' => 'succeeded']);

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($payment->fresh()->status)->toBe(PaymentRecordStatus::Succeeded);

    Http::assertSent(fn (HttpRequest $request): bool => $request->url() === 'https://sandbox.payfast.co.za/eng/query/validate'
        && ! str_contains($request->body(), 'signature='));
});

it('PAY-06 records a repeated PayFast ITN once', function (): void {
    [, $payment] = startPayfastPayment();
    payfastConfirms();

    sendPayfastItn($payment)->assertOk()->assertJson(['outcome' => 'succeeded']);
    sendPayfastItn($payment)->assertOk()->assertJson(['outcome' => 'duplicate']);

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::Succeeded);
});

it('PAY-06 refuses a PayFast ITN that fails a security check, and the booking stays unpaid', function (array $overrides, ?string $signature, string $ip, string $confirmation): void {
    [$booking, $payment] = startPayfastPayment();
    payfastConfirms($confirmation);

    sendPayfastItn($payment, $overrides, $signature, $ip)->assertUnauthorized();

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::Initiated)
        ->and($booking->fresh()->status)->not->toBe(BookingStatus::Confirmed);
})->with([
    'tampered signature' => [[], str_repeat('0', 32), PAYFAST_SOURCE_IP, 'VALID'],
    'another merchant' => [['merchant_id' => '10000101'], null, PAYFAST_SOURCE_IP, 'VALID'],
    'PayFast does not confirm it' => [[], null, PAYFAST_SOURCE_IP, 'INVALID'],
]);

it('PAY-06 flags a PayFast payment whose amount differs instead of confirming the booking', function (): void {
    [$booking, $payment] = startPayfastPayment();
    payfastConfirms();

    sendPayfastItn($payment, ['amount_gross' => '1.00'])->assertOk()->assertJson(['outcome' => 'amount_mismatch']);

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::ReconciliationRequired)
        ->and($booking->fresh()->status)->not->toBe(BookingStatus::Confirmed);
});

it('PAY-05 marks the payment cancelled when PayFast reports it cancelled', function (): void {
    [, $payment] = startPayfastPayment();
    payfastConfirms();

    sendPayfastItn($payment, ['payment_status' => 'CANCELLED'])->assertOk()->assertJson(['outcome' => 'cancelled']);

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::Cancelled);
});

it('PAY-05 opens the PayFast hand-off only through its signed link and only while the payment is open', function (): void {
    [, $payment, $location] = startPayfastPayment();

    test()->get(route('payments.payfast.redirect', $payment->gateway_reference))->assertForbidden();

    $payment->forceFill(['status' => PaymentRecordStatus::Cancelled])->save();
    test()->get($location)->assertNotFound();
});

it('PAY-05 takes no online payments while PayFast is not fully set up, or when the sandbox is set on the live site', function (array $settings, string $environment): void {
    config(['payments.gateways.payfast' => [...config('payments.gateways.payfast'), ...$settings]]);
    app()['env'] = $environment;

    expect(app(PaymentGatewayManager::class)->takesOnlinePayments())->toBeFalse();
})->with([
    'no passphrase' => [['passphrase' => null], 'testing'],
    'no merchant key' => [['merchant_key' => ''], 'testing'],
    'sandbox on the live site' => [['sandbox' => true], 'production'],
]);

it('PAY-08 refunds a PayFast payment back to how it was paid, and leaves bank payouts to the PayFast dashboard', function (string $method, bool $refunded): void {
    [, $payment] = startPayfastPayment();
    payfastConfirms();
    sendPayfastItn($payment)->assertOk();

    Http::fake([
        'https://api.payfast.co.za/refunds/query/1089250*' => Http::response([
            'status' => 'REFUNDABLE',
            'refund_full' => ['method' => $method],
            'refund_partial' => ['method' => $method],
        ]),
        'https://api.payfast.co.za/refunds/1089250*' => Http::response(['code' => 200, 'status' => 'success']),
    ]);

    $refund = fn (): string => app(PaymentGatewayManager::class)->driver('payfast')->refund($payment->fresh(), Money::cents(10_000));

    if (! $refunded) {
        expect($refund)->toThrow(RuntimeException::class, 'PayFast dashboard');
        Http::assertNotSent(fn (HttpRequest $request): bool => $request->method() === 'POST' && str_contains($request->url(), 'api.payfast.co.za'));

        return;
    }

    expect($refund())->toStartWith('payfast_refund_1089250_');

    Http::assertSent(function (HttpRequest $request): bool {
        if ($request->method() !== 'POST' || ! str_starts_with($request->url(), 'https://api.payfast.co.za/refunds/1089250')) {
            return false;
        }

        $signed = [
            'amount' => '10000',
            'merchant-id' => '10000100',
            'notify_buyer' => '1',
            'passphrase' => PAYFAST_TEST_PASSPHRASE,
            'reason' => $request['reason'],
            'timestamp' => $request->header('timestamp')[0],
            'version' => 'v1',
        ];

        return $request['amount'] === 10_000
            && str_contains($request->url(), 'testing=true')
            && $request->header('signature')[0] === md5(http_build_query($signed));
    });
})->with([
    'back to the card or account' => ['PAYMENT_SOURCE', true],
    'needs the payer\'s bank details' => ['BANK_PAYOUT', false],
]);

it('converts PayFast rand amounts to cents exactly', function (string $rand, int $cents): void {
    expect(PayfastGateway::toCents($rand))->toBe($cents);
})->with([
    ['200.00', 20_000],
    ['0.29', 29],
    ['1234.56', 123_456],
]);

/** Test mode: PayFast set up, not switched on for guests, test e-mail set. */
function payfastTestMode(): void
{
    setBankDetails();
    config([
        'payments.gateway' => 'fake',
        'payments.fake_allowed' => false,
        'payments.gateways.payfast.test_email' => 'owner@example.test, lerato@example.TEST ',
    ]);
}

it('PAY-05 test mode lets a test e-mail in the list pay through PayFast, charging R5, and the booking stays unconfirmed', function (): void {
    payfastTestMode();
    $booking = payfastBooking();

    test()->get(route('booking.show', $booking->public_token))
        ->assertOk()
        ->assertSee('PayFast test payment')
        ->assertSee('R 5.00', false)
        ->assertSee('Pay with debit card');

    $location = (string) test()->post(route('booking.pay', $booking->public_token), ['card' => 'debit'])->headers->get('Location');
    $payment = Payment::query()->sole();

    expect($payment->gateway)->toBe('payfast')
        ->and($payment->amount_cents->cents)->toBe(500)
        ->and($location)->toContain('/payments/payfast/');

    test()->get($location)->assertOk()->assertSee('name="amount" value="5.00"', false);

    payfastConfirms();
    sendPayfastItn($payment)->assertOk()->assertJson(['outcome' => 'succeeded']);

    expect($payment->fresh()->status)->toBe(PaymentRecordStatus::Succeeded)
        ->and($booking->fresh()->status)->not->toBe(BookingStatus::Confirmed);
});

it('PAY-05 test mode takes no booking from any other e-mail', function (string $email): void {
    payfastTestMode();
    $type = financeRoomType();

    test()->get(route('book', ['type' => $type->id, 'arrival' => '2027-06-10', 'departure' => '2027-06-12', 'adults' => 2]))
        ->assertOk()
        ->assertSee('We cannot take website bookings at the moment');

    test()->post('/book', [
        'accommodation_type_id' => $type->id, 'arrival' => '2027-06-10', 'departure' => '2027-06-12', 'adults' => 2, 'children' => 0,
        'first_name' => 'Lerato', 'last_name' => 'Demo', 'email' => $email, 'phone' => '082 555 0101', 'id_number' => '8001015009087',
        'country' => 'ZA', 'payment_method' => 'card', 'accept_terms' => '1',
    ])->assertSessionHasErrors('payment_method');

    expect(Booking::query()->count())->toBe(0);
})->with(['someone.else@example.test', 'erato@example.test']);

it('PAY-05 locks the PayFast page to the kind of card the guest chose', function (string $card, string $code): void {
    $booking = payfastBooking();

    $location = (string) test()->post(route('booking.pay', $booking->public_token), ['card' => $card])->headers->get('Location');

    test()->get($location)->assertOk()->assertSee('name="payment_method" value="'.$code.'"', false);
    expect(Payment::query()->sole()->method)->toBe(PaymentMethod::Card);
})->with([['credit', 'cc'], ['debit', 'dc']]);

it('PAY-05 charges the real amount once PayFast is switched on for everyone, even for the test e-mail', function (): void {
    config(['payments.gateways.payfast.test_email' => 'lerato@example.test']);
    [$booking, $payment] = startPayfastPayment();

    expect($payment->amount_cents->cents)->toBeGreaterThan(500)
        ->and(app(PaymentGatewayManager::class)->isPayfastTestBooking($booking))->toBeFalse();
});

it('PAY-06 accepts a PayFast-confirmed ITN from outside the published addresses, and logs the address', function (): void {
    [, $payment] = startPayfastPayment();
    payfastConfirms();
    Log::spy();

    sendPayfastItn($payment, ip: '13.245.74.88')->assertOk()->assertJson(['outcome' => 'succeeded']);

    Log::shouldHaveReceived('info')->withArgs(fn (string $message, array $context): bool => $context === ['ip' => '13.245.74.88'])->once();
});
