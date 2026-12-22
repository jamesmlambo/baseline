<?php

declare(strict_types=1);

require_once __DIR__.'/FinanceTestHelpers.php';

use App\Enums\BookingStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRecordStatus;
use App\Enums\PaymentStatus;
use App\Http\Controllers\Site\BookingController;
use App\Mail\BookingConfirmedMail;
use App\Mail\BookingReceived;
use App\Models\Booking;
use App\Models\Guest;
use App\Models\Payment;
use App\Services\Payments\GatewayEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function (): void {
    seedFinanceSettings();
    RateLimiter::clear('enquiries');
    Mail::fake();
});

function bookingForm(int $typeId, array $overrides = []): array
{
    return [
        'accommodation_type_id' => $typeId,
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
    ];
}

it('OBK-02 offers card only on the booking page, even with banking details saved', function (): void {
    setBankDetails();
    $type = financeRoomType();

    $this->get(route('book', ['type' => $type->id, 'arrival' => '2027-06-10', 'departure' => '2027-06-12', 'adults' => 2]))
        ->assertOk()
        ->assertSee('value="card"', false)
        ->assertDontSee('EFT')
        ->assertDontSee('bank transfer');
});

it('creates a held booking with guest profile, extras and invoice, and emails the guest', function (): void {
    $type = financeRoomType();
    $extra = breakfast();

    $response = $this->post('/book', bookingForm($type->id, ['extras' => [$extra->id]]));

    $booking = Booking::query()->sole();
    $response->assertRedirect(route('booking.show', $booking->public_token));

    // R2 000 room + breakfast 2 guests x 2 nights x R150 = R2 600
    expect($booking->status)->toBe(BookingStatus::Hold)
        ->and($booking->hold_expires_at->isFuture())->toBeTrue()
        ->and($booking->total_cents->cents)->toBe(260_000)
        ->and($booking->deposit_due_cents->cents)->toBe(260_000)
        ->and($booking->terms_accepted_at)->not->toBeNull()
        ->and($booking->activeBookingRooms)->toHaveCount(1)
        ->and($booking->guest->fullName())->toBe('Lerato Demo')
        ->and($booking->currentInvoice()->total_cents->cents)->toBe(260_000)
        ->and($booking->currentInvoice()->lines)->toHaveCount(2)
        ->and($booking->currentInvoice()->number)->toBe('LN-INV-000001');

    Mail::assertSent(BookingReceived::class, fn (BookingReceived $mail): bool => $mail->hasTo('lerato@example.test'));
});

it('OBK-02 refuses a website booking to be paid by EFT', function (string $method): void {
    setBankDetails();
    $type = financeRoomType();

    $this->post('/book', bookingForm($type->id, ['payment_method' => $method]))
        ->assertSessionHasErrors(['payment_method' => 'Bookings on the website are paid by card.']);

    expect(Booking::query()->count())->toBe(0);
})->with(['eft', 'instant_eft']);

it('OBK-02 shows a card booking no banking details, on its page or in its email, and takes no EFT notice for it', function (): void {
    setBankDetails();
    $type = financeRoomType();
    $this->post('/book', bookingForm($type->id));
    $booking = Booking::query()->sole();

    $this->get(route('booking.show', $booking->public_token))
        ->assertOk()
        ->assertSee('Pay with credit card')
        ->assertSee('Pay with debit card')
        ->assertDontSee('EFT')
        ->assertDontSee('0000000000');
    (new BookingReceived($booking))->assertDontSeeInHtml('EFT')->assertDontSeeInHtml('0000000000');

    $this->post(route('booking.eft', $booking->public_token))->assertRedirect(route('booking.show', $booking->public_token));
    expect(Payment::query()->count())->toBe(0);
});

it('OBK-02 still shows the banking details to a guest who booked by EFT before card became the only way', function (): void {
    setBankDetails();
    $booking = reserve(method: PaymentMethod::Eft);

    $this->get(route('booking.show', $booking->public_token))->assertOk()->assertSee('0000000000');
    (new BookingReceived($booking))->assertSeeInHtml('0000000000');
});

it('sends the guest back to search when the last room has just gone', function (): void {
    $type = financeRoomType();
    reserve($type);

    $this->post('/book', bookingForm($type->id, ['email' => 'second@example.test']))
        ->assertRedirect()
        ->assertSessionHasErrors('arrival');

    expect(Booking::query()->count())->toBe(1);
});

it('pays online end to end through the fake provider and confirms the booking', function (): void {
    $type = financeRoomType();
    $this->post('/book', bookingForm($type->id));
    $booking = Booking::query()->sole();

    $this->get(route('booking.show', $booking->public_token))
        ->assertOk()
        ->assertSee('please pay to confirm')
        ->assertSee('Pay with credit card');

    $redirect = $this->post(route('booking.pay', $booking->public_token), ['card' => 'credit']);
    $payment = Payment::query()->sole();
    $redirect->assertRedirect();
    expect($redirect->headers->get('Location'))->toContain('/dev/fake-gateway');

    sendFakeWebhook(GatewayEvent::SUCCEEDED, $payment)->assertOk()->assertJson(['outcome' => 'succeeded']);

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->payment_status)->toBe(PaymentStatus::VerifiedPaid)
        ->and($payment->fresh()->status)->toBe(PaymentRecordStatus::Succeeded)
        ->and($booking->receipts)->toHaveCount(1)
        ->and($booking->statusHistory->last()->reason)->toBe('Payment received');

    Mail::assertSent(BookingConfirmedMail::class);

    $this->get(route('booking.show', $booking->public_token))->assertSee('Your booking is confirmed');
});

it('serves invoice and receipt PDFs only by their own secret link', function (): void {
    $booking = reserve();
    $payment = startFakePayment($booking);
    sendFakeWebhook(GatewayEvent::SUCCEEDED, $payment);
    $invoice = $booking->currentInvoice();
    $receipt = $booking->receipts()->sole();

    $this->get(route('documents.show', ['invoice', $invoice->public_token]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('documents.show', ['receipt', $receipt->public_token]))->assertOk();
    $this->get(route('documents.show', ['invoice', str_repeat('a', 48)]))->assertNotFound();
});

it('BOOK-06 reuses a returning guest and keeps contact details encrypted', function (): void {
    $type = financeRoomType();
    reserve($type, email: 'Lerato@Example.test');
    reserve($type, email: ' lerato@example.test ', arrival: '2027-07-01', departure: '2027-07-03');

    expect(Guest::query()->count())->toBe(1)
        ->and(Guest::query()->sole()->bookings()->count())->toBe(2);

    $raw = DB::table('guests')->first();
    expect($raw->email)->not->toContain('lerato')
        ->and($raw->phone)->not->toContain('555')
        ->and(Guest::query()->sole()->phone)->toBe('+27825550101');
});

it('records marketing consent only when the guest ticks it', function (): void {
    $type = financeRoomType();
    $this->post('/book', bookingForm($type->id, ['marketing_consent' => '1']));

    $guest = Guest::query()->sole();
    expect($guest->marketing_consent)->toBeTrue()
        ->and($guest->marketing_consent_at)->not->toBeNull();
});

it('takes a part payment as the deposit when configured', function (): void {
    seedFinanceSettings(['payments.deposit_percent' => 50]);
    $booking = reserve();

    expect($booking->deposit_due_cents->cents)->toBe(100_000);

    $payment = startFakePayment($booking);
    sendFakeWebhook(GatewayEvent::SUCCEEDED, $payment);

    expect($booking->fresh())
        ->status->toBe(BookingStatus::Confirmed)
        ->payment_status->toBe(PaymentStatus::PartPaid);
});

it('N5-06 offers no online payment and records none when the fake provider is not switched on', function (string $environment, bool $allowed): void {
    $type = financeRoomType();
    $this->post('/book', bookingForm($type->id));
    $booking = Booking::query()->sole();
    config(['payments.fake_allowed' => $allowed]);
    app()['env'] = $environment;
    // Outside the testing environment the form-token check applies again; it is not what this test is about.
    $this->withoutMiddleware();

    $this->get(route('booking.show', $booking->public_token))
        ->assertOk()
        ->assertDontSee('Pay with credit card')
        ->assertDontSee('Pay with debit card')
        ->assertSee('Card payments are not available at the moment');

    $this->post(route('booking.pay', $booking->public_token), ['card' => 'credit'])
        ->assertRedirect(route('booking.show', $booking->public_token));
    $this->postJson(route('webhooks.payments', 'fake'), ['event' => GatewayEvent::SUCCEEDED])->assertNotFound();

    expect(Payment::query()->count())->toBe(0)
        ->and($booking->fresh()->payment_status)->not->toBe(PaymentStatus::VerifiedPaid);
})->with([
    'switched off' => ['staging', false],
    'switched on, but the site is production' => ['production', true],
]);

it('N5-06 takes no website booking, and says so, when no payment provider can be used', function (string $method): void {
    setBankDetails();
    config(['payments.fake_allowed' => false]);
    $type = financeRoomType();

    $page = $this->get(route('book', ['type' => $type->id, 'arrival' => '2027-06-10', 'departure' => '2027-06-12', 'adults' => 2]))
        ->assertOk()
        ->assertSee('We cannot take website bookings at the moment')
        ->assertDontSee('name="payment_method"', false);
    expect($page->getContent())->toMatch('/<button type="submit" disabled/');

    $this->post('/book', bookingForm($type->id, ['payment_method' => $method]))
        ->assertSessionHasErrors(['payment_method' => 'We cannot take website bookings at the moment. Please contact us and we will help you book.']);
    expect(Booking::query()->count())->toBe(0);
})->with(['card', 'eft']);

it('PAY-05 tells the returning guest the payment is being confirmed, checks again, then thanks them once it is received', function (): void {
    $booking = reserve();
    $payment = startFakePayment($booking);
    $refresh = 'content="5;url='.route('booking.return', [$booking->public_token, 'check' => 1]).'"';

    $this->get(route('booking.return', $booking->public_token))
        ->assertOk()
        ->assertSee('confirming your payment')
        ->assertSee($refresh, false);

    $this->get(route('booking.return', [$booking->public_token, 'check' => BookingController::AFTER_PAYMENT_CHECKS]))
        ->assertSee('Your payment is still being confirmed')
        ->assertDontSee('http-equiv="refresh"', false);

    sendFakeWebhook(GatewayEvent::SUCCEEDED, $payment)->assertOk();

    $this->get(route('booking.return', [$booking->public_token, 'check' => 3]))
        ->assertSee('Thank you, your payment was received')
        ->assertSee($payment->amount_cents->format())
        ->assertDontSee('http-equiv="refresh"', false);
});

it('PAY-05 tells the returning guest when the payment failed, and when they cancelled it', function (): void {
    $booking = reserve();
    sendFakeWebhook(GatewayEvent::FAILED, startFakePayment($booking))->assertOk();

    $this->get(route('booking.return', $booking->public_token))
        ->assertSee('Your payment did not go through')
        ->assertDontSee('http-equiv="refresh"', false);

    $this->get(route('booking.show', [$booking->public_token, 'payment' => 'cancelled']))->assertSee('Payment cancelled');
    $this->get(route('booking.show', $booking->public_token))->assertDontSee('Payment cancelled');
});
