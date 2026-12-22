<?php

declare(strict_types=1);

require_once __DIR__.'/PortalTestHelpers.php';

use App\Enums\BookingStatus;
use App\Enums\StaffRole;
use App\Filament\Pages\SendBreakfastLink;
use App\Filament\Resources\Bookings\Pages\ViewBooking;
use App\Filament\Resources\BreakfastOrders\Pages\ListBreakfastOrders;
use App\Mail\BreakfastLinkMail;
use App\Models\Booking;
use App\Models\BreakfastOrder;
use App\Models\TvDevice;
use App\Services\Portal\BreakfastOrders;
use App\Services\SmartTv\TvHome;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

/*
| Custom breakfast (client, 22 Dec 2026): one plate per guest (one choice from sections 1–4, two meats), ordered
| from a signed link (WhatsApp, the portal or the TV QR) until 22:00 the evening before, and listed for reception.
*/

beforeEach(function (): void {
    seedFinanceSettings();
    Mail::fake();
    // portalStay(): two adults, 10–12 June 2027, so breakfast on the mornings of 11 and 12 June.
    $this->travelTo(CarbonImmutable::parse('2027-06-10 14:00', 'Africa/Johannesburg'));
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function breakfastPlate(array $overrides = []): array
{
    return $overrides + ['starter' => 'Oats', 'bread' => 'Brown toast', 'eggs' => 'Omelette', 'fruit' => 'Apple', 'meats' => ['Bacon strip', 'Pork vienna']];
}

function breakfastLink(Booking $booking, ?string $morning = null, string $via = BreakfastOrder::SOURCE_LINK): string
{
    return app(BreakfastOrders::class)->linkFor($booking, $morning, $via);
}

it('BRK-01 sends one plate per guest to reception from the WhatsApp link', function (): void {
    $stay = portalStay();
    $link = breakfastLink($stay);

    $this->get($link)->assertOk()
        ->assertSee('Breakfast Menu')
        ->assertSee('Friday 11 June')
        ->assertSee('Guest 2')
        ->assertSee('Choose two');

    $this->post($link, [
        'served_on' => '2027-06-11',
        'plates' => [breakfastPlate(), breakfastPlate(['eggs' => 'Scrambled eggs', 'meats' => ['Beef patty', 'Chicken vienna'], 'include' => '1'])],
        'notes' => 'No pork for guest 2',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $order = BreakfastOrder::query()->sole();
    expect($order->served_on->toDateString())->toBe('2027-06-11')
        ->and($order->source)->toBe(BreakfastOrder::SOURCE_LINK)
        ->and($order->notes)->toBe('No pork for guest 2')
        ->and($order->plateSummaries())->toBe([
            'Oats · Brown toast · Omelette · Apple · Bacon strip + Pork vienna',
            'Oats · Brown toast · Scrambled eggs · Apple · Beef patty + Chicken vienna',
        ]);
});

it('BRK-01 leaves out a guest who is not having breakfast and replaces the order when it is changed', function (): void {
    $stay = portalStay();
    $link = breakfastLink($stay, '2027-06-11');

    $this->post($link, ['served_on' => '2027-06-11', 'plates' => [breakfastPlate(), breakfastPlate(['include' => '1'])]])->assertSessionHasNoErrors();
    $this->post($link, ['served_on' => '2027-06-11', 'plates' => [breakfastPlate(['fruit' => 'Banana']), breakfastPlate()]])->assertSessionHasNoErrors();

    expect(BreakfastOrder::query()->sole()->plateSummaries())->toBe(['Oats · Brown toast · Omelette · Banana · Bacon strip + Pork vienna']);
});

it('BRK-02 refuses a plate that does not follow the menu', function (array $plate, string $message): void {
    $stay = portalStay();
    $link = breakfastLink($stay);

    $this->post($link, ['served_on' => '2027-06-11', 'plates' => [breakfastPlate($plate)]])
        ->assertSessionHasErrors(['plates' => $message]);

    expect(BreakfastOrder::query()->count())->toBe(0);
})->with([
    'one meat' => [['meats' => ['Bacon strip']], 'Guest 1: please choose 2 options under Meats.'],
    'three meats' => [['meats' => ['Bacon strip', 'Pork vienna', 'Beef patty']], 'Guest 1: please choose 2 options under Meats.'],
    'no eggs' => [['eggs' => null], 'Guest 1: please choose one option under Eggs.'],
    'not on the menu' => [['bread' => 'Croissant'], 'Guest 1: please choose one option under Bread.'],
]);

it('BRK-03 closes ordering for a morning at 22:00 the evening before', function (): void {
    $stay = portalStay();
    $orders = app(BreakfastOrders::class);

    $this->travelTo(CarbonImmutable::parse('2027-06-10 21:59', 'Africa/Johannesburg'));
    expect(array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $orders->openMornings($stay)))->toBe(['2027-06-11', '2027-06-12']);

    $this->travelTo(CarbonImmutable::parse('2027-06-10 22:00', 'Africa/Johannesburg'));
    expect(array_map(fn (CarbonImmutable $day): string => $day->toDateString(), $orders->openMornings($stay)))->toBe(['2027-06-12']);

    $this->post(breakfastLink($stay), ['served_on' => '2027-06-11', 'plates' => [breakfastPlate()]])
        ->assertSessionHasErrors(['plates' => 'Breakfast for that morning can no longer be ordered or changed: orders close at 22:00 the evening before.']);

    $this->travelTo(CarbonImmutable::parse('2027-06-11 22:00', 'Africa/Johannesburg'));
    $this->get(breakfastLink($stay))->assertOk()->assertSee("Breakfast can't be ordered on this link any more", false);
});

it('BRK-04 rejects a link that was not signed by the lodge', function (): void {
    $stay = portalStay();

    $this->get(route('breakfast.show', ['booking' => $stay->id]))->assertForbidden();
    $this->post(route('breakfast.show', ['booking' => $stay->id]), ['served_on' => '2027-06-11', 'plates' => [breakfastPlate()]])->assertForbidden();

    expect(BreakfastOrder::query()->count())->toBe(0);
});

it('BRK-05 opens the breakfast form from the guest portal and records where it came from', function (): void {
    $stay = portalStay();
    captureSms();
    signInToPortal(portalRoom($stay));

    $form = $this->get(route('portal.breakfast'))->assertRedirect()->headers->get('Location');
    $this->post($form, ['served_on' => '2027-06-11', 'plates' => [breakfastPlate()]])->assertSessionHasNoErrors();

    expect(BreakfastOrder::query()->sole()->source)->toBe(BreakfastOrder::SOURCE_PORTAL);
});

it('BRK-06 shows the room TV a QR code for the breakfast form while a morning can still be ordered', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();
    $token = '';
    $device = TvDevice::factory()->for(portalRoom($stay))->withToken(function (string $plain) use (&$token): void {
        $token = $plain;
    })->create();
    app(TvHome::class)->stayKey($device, $stay);
    BreakfastOrder::factory()->for($stay)->create(['served_on' => '2027-06-11']);

    $breakfast = $this->getJson(route('api.tv.food'), ['Authorization' => 'Bearer '.$token])->assertOk()->json('breakfast');
    expect($breakfast['qr'])->not->toBeEmpty()
        ->and($breakfast['ordered'])->toBe(['Fri 11 Jun']);

    $this->travelTo(CarbonImmutable::parse('2027-06-11 22:00', 'Africa/Johannesburg'));
    $this->getJson(route('api.tv.food'), ['Authorization' => 'Bearer '.$token])->assertOk()->assertJsonPath('breakfast', null);
});

it('BRK-07 lists breakfast orders for reception with the plates, requests and what was paid for', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();
    $order = BreakfastOrder::factory()->for($stay)->create(['served_on' => '2027-06-11', 'notes' => 'No mushrooms']);

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ListBreakfastOrders::class)
        ->assertCanSeeTableRecords([$order])
        ->assertSee('Oats · Brown toast · Omelette · Apple · Bacon strip + Pork vienna')
        ->assertSee('No mushrooms')
        ->assertSee('No breakfast on the booking · 2 staying');
});

it('BRK-07 keeps breakfast orders away from staff outside the front desk', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->actingAs(staffUser(StaffRole::HousekeepingWorker))->get(route('filament.admin.resources.breakfast-orders.index'))->assertForbidden();
});

it('BRK-08 lets reception send the breakfast link by WhatsApp from the booking', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ViewBooking::class, ['record' => $stay->getRouteKey()])
        ->callAction('breakfastLink', ['send_by' => 'whatsapp', 'phone' => null])
        ->assertHasNoActionErrors();

    Mail::assertNotSent(BreakfastLinkMail::class);
    expect(app(BreakfastOrders::class)->whatsAppText($stay))
        ->toContain('Hi Lerato, choose your Lodge@Nyala breakfast here:')
        ->toContain('/breakfast/'.$stay->id.'?')
        ->toContain('Please order by 22:00 the evening before.');
});

it('BRK-08 emails the breakfast link to the address reception enters', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ViewBooking::class, ['record' => $stay->getRouteKey()])
        ->callAction('breakfastLink', ['send_by' => 'email', 'email' => 'lerato@example.test'])
        ->assertHasNoActionErrors()
        ->assertNotified('Breakfast link emailed to lerato@example.test');

    Mail::assertSent(BreakfastLinkMail::class, fn (BreakfastLinkMail $mail): bool => $mail->hasTo('lerato@example.test')
        && $mail->booking->is($stay)
        && str_contains($mail->breakfastLink, '/breakfast/'.$stay->id.'?'));
});

it('BRK-08 needs an email address to send by email', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ViewBooking::class, ['record' => $stay->getRouteKey()])
        ->callAction('breakfastLink', ['send_by' => 'email', 'email' => ''])
        ->assertHasActionErrors(['email' => 'required']);

    Mail::assertNotSent(BreakfastLinkMail::class);
});

it('BRK-08 sends the link from Breakfast orders after choosing a stay that can still order', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();
    $cancelled = reserve(email: 'other@example.test');

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ListBreakfastOrders::class)
        ->mountAction('sendBreakfastLink')
        ->assertFormFieldExists('booking_id', function ($field) use ($stay, $cancelled): bool {
            $options = $field->getOptions();

            return array_key_exists($stay->id, $options) && ! array_key_exists($cancelled->id, $options);
        })
        ->setActionData(['booking_id' => $stay->id, 'send_by' => 'email', 'email' => 'lerato@example.test'])
        ->callMountedAction()
        ->assertHasNoActionErrors();

    Mail::assertSent(BreakfastLinkMail::class, fn (BreakfastLinkMail $mail): bool => $mail->hasTo('lerato@example.test') && $mail->booking->is($stay));
});

it('BRK-09 sends the breakfast link from the Send breakfast link page', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();

    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::test(SendBreakfastLink::class)
        ->assertSee('Send a guest the breakfast link')
        ->fillForm(['booking_id' => $stay->id, 'send_by' => 'email', 'email' => 'lerato@example.test'])
        ->call('send')
        ->assertHasNoFormErrors()
        ->assertNotified('Breakfast link emailed to lerato@example.test');

    Mail::assertSent(BreakfastLinkMail::class, fn (BreakfastLinkMail $mail): bool => $mail->hasTo('lerato@example.test') && $mail->booking->is($stay));
});

it('BRK-09 keeps the Send breakfast link page from staff outside the front desk', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->actingAs(staffUser(StaffRole::HousekeepingWorker))->get(SendBreakfastLink::getUrl())->assertForbidden();
});

it('BRK-10 lets a guest still checked in after the booked departure order for tomorrow', function (): void {
    $stay = portalStay();
    $this->travelTo(CarbonImmutable::parse('2027-06-14 09:00', 'Africa/Johannesburg'));

    expect(array_map(fn (CarbonImmutable $day): string => $day->toDateString(), app(BreakfastOrders::class)->openMornings($stay)))->toBe(['2027-06-15'])
        ->and(app(BreakfastOrders::class)->staysToInvite()->pluck('id')->all())->toBe([$stay->id]);

    $this->post(breakfastLink($stay), ['served_on' => '2027-06-15', 'plates' => [breakfastPlate()]])->assertSessionHasNoErrors();
    expect(BreakfastOrder::query()->sole()->served_on->toDateString())->toBe('2027-06-15');
});

it('BRK-10 shows the breakfast link button on a stay with no morning left and explains why', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $stay = portalStay();
    $stay->forceFill(['status' => BookingStatus::Confirmed])->save();
    $this->travelTo(CarbonImmutable::parse('2027-06-12 09:00', 'Africa/Johannesburg'));

    $this->actingAs(staffUser(StaffRole::Receptionist));
    Livewire::test(ViewBooking::class, ['record' => $stay->getRouteKey()])
        ->assertActionVisible('breakfastLink')
        ->callAction('breakfastLink', ['send_by' => 'email', 'email' => 'lerato@example.test'])
        ->assertNotified('No breakfast can be ordered for this stay any more');

    Mail::assertNotSent(BreakfastLinkMail::class);
});
