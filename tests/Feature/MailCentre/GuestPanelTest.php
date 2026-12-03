<?php

declare(strict_types=1);

require_once __DIR__.'/MailCentreTestHelpers.php';
require_once __DIR__.'/../Finance/FinanceTestHelpers.php';

use App\Actions\MailCentre\Data\OutgoingEmail;
use App\Actions\MailCentre\SendEmail;
use App\Enums\ComposeMode;
use App\Enums\StaffRole;
use App\Filament\Pages\EmailCentre;
use App\Filament\Resources\Bookings\Pages\CreateBooking;
use App\Filament\Resources\Quotations\Pages\CreateQuotation;
use App\Models\Guest;
use App\Models\MailConversation;
use App\Models\Quotation;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\Server\FakeMailServer;
use App\Services\MailCentre\Server\MailTransports;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\Repeater;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    FakeMailServer::reset();
    MailTransports::reset();
    Storage::fake('local');
    Mail::fake();
    config(['mail_centre.disk' => 'local', 'mail_centre.allowed_recipients' => []]);
    $this->travelTo(CarbonImmutable::parse('2027-06-01 10:00', 'Africa/Johannesburg'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * The guest's enquiry, checked into a test mailbox.
 */
function enquiryConversation(): MailConversation
{
    $mailbox = testMailbox(['import_days' => 365]);
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);

    return MailConversation::query()->sole();
}

it('MAIL-03 creates the guest from the sender, or links the one guest who already has the address', function (int $existing): void {
    Guest::factory()->count($existing)->create(['email' => 'thandi@guest.example.test']);
    $conversation = enquiryConversation();
    $manager = staffUser(StaffRole::Manager);

    Livewire::actingAs($manager)->test(EmailCentre::class)->call('open', $conversation->id)
        ->mountAction('createGuest')
        ->assertSchemaStateSet(['first_name' => 'Thandi', 'last_name' => 'Demo', 'email' => 'thandi@guest.example.test'], 'mountedActionSchema0')
        ->callMountedAction()
        ->assertHasNoActionErrors();

    expect(Guest::query()->count())->toBe(max(1, $existing))
        ->and($conversation->fresh()->guest_id)->toBe(Guest::query()->orderBy('id')->first()->id)
        ->and(Activity::query()->where('event', 'guest_linked')->where('causer_id', $manager->id)->exists())->toBeTrue();
})->with(['new guest' => [0], 'guest on file' => [1]]);

it('MAIL-03 links a guest found by name and a booking, and shows their bookings and invoices', function (): void {
    $booking = reserve(email: 'thandi.other@example.test');
    $guest = $booking->guest;
    $conversation = enquiryConversation();
    $manager = staffUser(StaffRole::Manager);

    $page = Livewire::actingAs($manager)->test(EmailCentre::class)->call('open', $conversation->id)
        ->callAction('linkBooking', ['booking_id' => $booking->id])
        ->assertHasNoActionErrors();

    expect($conversation->fresh())->booking_id->toBe($booking->id)->guest_id->toBe($guest->id);

    $page->assertSee($booking->reference)->assertSee($booking->currentInvoice()->number);

    $page->call('unlinkGuest')->call('unlinkBooking');
    expect($conversation->fresh())->guest_id->toBeNull()->booking_id->toBeNull();

    $page->mountAction('linkGuest')
        ->setActionData(['guest_id' => $guest->id])
        ->callMountedAction();

    expect($conversation->fresh()->guest_id)->toBe($guest->id);
});

it('MAIL-03 starts a booking and a quotation with the guest from the email and links them to it', function (): void {
    $undoRepeaterFake = Repeater::fake();
    $conversation = enquiryConversation();
    $this->actingAs(staffUser(StaffRole::Manager));

    Livewire::withQueryParams(['email_conversation' => $conversation->id])->test(CreateBooking::class)
        ->assertSchemaStateSet(['first_name' => 'Thandi', 'last_name' => 'Demo', 'email' => 'thandi@guest.example.test']);

    $type = financeRoomType();

    Livewire::withQueryParams(['email_conversation' => $conversation->id])->test(CreateQuotation::class)
        ->assertSchemaStateSet(['recipient_name' => 'Thandi Demo', 'recipient_email' => 'thandi@guest.example.test'])
        ->fillForm([
            'arrival' => '2027-06-10', 'departure' => '2027-06-12',
            'rooms' => [['accommodation_type_id' => $type->id, 'rooms' => 1, 'adults' => 2, 'children' => 0]], 'extras' => [], 'services' => [],
            'valid_days' => 7,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($conversation->fresh()->quotation_id)->toBe(Quotation::query()->sole()->id);

    $undoRepeaterFake();
});

it('MAIL-03 never fills a form from a conversation the user may not open', function (): void {
    $conversation = enquiryConversation();
    $this->actingAs(staffUser(StaffRole::Receptionist));

    Livewire::withQueryParams(['email_conversation' => $conversation->id])->test(CreateBooking::class)
        ->assertSchemaStateSet(['first_name' => null, 'email' => null]);
});

it('MAIL-03 attaches the guest\'s invoice as a PDF to a reply', function (): void {
    $booking = reserve(email: 'thandi@guest.example.test');
    $conversation = enquiryConversation();
    $invoice = $booking->currentInvoice();
    $manager = staffUser(StaffRole::Manager);

    expect($conversation->guest_id)->toBe($booking->guest_id);

    app(SendEmail::class)->handle(new OutgoingEmail(
        mailbox: $conversation->mailbox, sender: $manager, mode: ComposeMode::Reply,
        to: ['thandi@guest.example.test'], cc: [], bcc: [], subject: 'Your invoice', html: '<p>Attached.</p>',
        replyTo: $conversation->messages()->first(), documents: ['invoice:'.$invoice->id],
    ));

    expect(MailTransports::sent()[0]['raw'])->toContain('Content-Type: application/pdf')->toContain($invoice->number);
});
