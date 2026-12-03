<?php

declare(strict_types=1);

require_once __DIR__.'/MailCentreTestHelpers.php';

use App\Actions\MailCentre\Data\OutgoingEmail;
use App\Actions\MailCentre\EmailNotSent;
use App\Actions\MailCentre\SendEmail;
use App\Enums\ComposeMode;
use App\Enums\MailFolderRole;
use App\Enums\MessageChannel;
use App\Enums\StaffRole;
use App\Filament\Pages\EmailCentre;
use App\Filament\Resources\MessageTemplates\Pages\ListMessageTemplates;
use App\Models\Guest;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailDraft;
use App\Models\MailMessage;
use App\Models\MessageTemplate;
use App\Models\SentEmail;
use App\Models\User;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\Server\FakeMailServer;
use App\Services\MailCentre\Server\MailTransports;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    FakeMailServer::reset();
    MailTransports::reset();
    Storage::fake('local');
    config(['mail_centre.disk' => 'local', 'mail_centre.allowed_recipients' => []]);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Africa/Johannesburg'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * A mailbox holding the guest's enquiry, already checked.
 *
 * @param  array<string, mixed>  $attributes
 */
function mailboxWithEnquiry(array $attributes = [], string $sample = 'enquiry'): Mailbox
{
    $mailbox = testMailbox($attributes);
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml($sample));
    app(MailboxSync::class)->run($mailbox);

    return $mailbox->fresh();
}

/**
 * @param  array<string, mixed>  $overrides
 */
function outgoing(Mailbox $mailbox, User $sender, array $overrides = []): OutgoingEmail
{
    return new OutgoingEmail(...[
        'mailbox' => $mailbox,
        'sender' => $sender,
        'mode' => ComposeMode::New,
        'to' => ['guest@guest.example.test'],
        'cc' => [],
        'bcc' => [],
        'subject' => 'Your stay',
        'html' => '<p>Hello</p>',
        ...$overrides,
    ]);
}

it('MAIL-02 sends a reply from the mailbox into the same conversation and keeps it in Sent straight away', function (): void {
    $mailbox = mailboxWithEnquiry();
    $enquiry = MailMessage::query()->sole();
    $manager = staffUser(StaffRole::Manager);

    $sent = app(SendEmail::class)->handle(outgoing($mailbox, $manager, [
        'mode' => ComposeMode::Reply,
        'to' => ['Thandi@Guest.example.test'],
        'bcc' => ['owner@lodge.example.test'],
        'subject' => 'Re: Room for 12-14 December?',
        'html' => '<p>Yes, we have a room.</p><script>alert(1)</script>',
        'replyTo' => $enquiry,
    ]));

    $raw = MailTransports::sent()[0]['raw'];

    expect(MailTransports::sent())->toHaveCount(1)
        ->and(MailTransports::sent()[0]['recipients'])->toBe(['thandi@guest.example.test', 'owner@lodge.example.test'])
        ->and($raw)->toContain('From: "Lodge@Nyala (test)" <lodge@mail.example.test>')
        ->toContain('In-Reply-To: <enquiry-1@guest.example.test>')
        ->toContain('References: <enquiry-1@guest.example.test>')
        ->not->toContain('<script')->not->toContain('Bcc:')
        ->and($sent->mail_conversation_id)->toBe($enquiry->mail_conversation_id)
        ->and($sent->location)->toBe(MailFolderRole::Sent)
        ->and($sent->is_outgoing)->toBeTrue()
        ->and($sent->sent_by)->toBe($manager->id)
        ->and($sent->bcc_addresses)->toBe([['email' => 'owner@lodge.example.test', 'name' => null]])
        ->and(SentEmail::query()->where('kind', 'email_centre')->sole()->recipients)->toBe('thandi@guest.example.test')
        ->and(Activity::query()->where('event', 'email_sent')->where('causer_id', $manager->id)->exists())->toBeTrue()
        // Gmail keeps its own copy of sent mail: nothing is appended.
        ->and(collect(FakeMailServer::log($mailbox->address))->where('action', 'append'))->toBeEmpty();

    // When Gmail's copy arrives in Sent it is recognised, not saved twice.
    FakeMailServer::deliver($mailbox->address, '[Gmail]/Sent Mail', $raw, ['\\Seen']);
    app(MailboxSync::class)->run($mailbox->fresh());

    expect(MailMessage::query()->count())->toBe(2)
        ->and($sent->fresh()->uid)->not->toBeNull();
});

it('MAIL-02 saves a copy in Sent with IMAP APPEND on servers other than Gmail', function (): void {
    $mailbox = Mailbox::factory()->create(['address' => 'booking@mail.example.test', 'save_sent_copy' => true]);
    FakeMailServer::plain($mailbox->address);
    app(MailboxSync::class)->run($mailbox);

    $sent = app(SendEmail::class)->handle(outgoing($mailbox->fresh(), staffUser(StaffRole::Owner)));

    expect(FakeMailServer::messagesIn($mailbox->address, 'Sent'))->toHaveCount(1)
        ->and($sent->fresh()->uid)->toBe(1);
});

it('MAIL-02 refuses addresses outside the test allow-list and sends nothing', function (): void {
    config(['mail_centre.allowed_recipients' => ['emaildethings@gmail.com']]);
    $mailbox = mailboxWithEnquiry();

    expect(fn () => app(SendEmail::class)->handle(outgoing($mailbox, staffUser(StaffRole::Manager), ['to' => ['emaildethings@gmail.com'], 'cc' => ['someone@guest.example.test']])))
        ->toThrow(EmailNotSent::class, 'Not sent to: someone@guest.example.test');

    expect(MailTransports::sent())->toBeEmpty();

    app(SendEmail::class)->handle(outgoing($mailbox, staffUser(StaffRole::Manager), ['to' => ['EmailDeThings@gmail.com']]));

    expect(MailTransports::sent())->toHaveCount(1);
});

it('MAIL-02 checks recipients, the mailbox and who is sending', function (array $overrides, string $error): void {
    $mailbox = mailboxWithEnquiry();

    expect(fn () => app(SendEmail::class)->handle(outgoing($mailbox, staffUser(StaffRole::Manager), $overrides)))->toThrow(EmailNotSent::class, $error);
    expect(MailTransports::sent())->toBeEmpty();
})->with([
    'no To' => [['to' => []], 'Add at least one address in To.'],
    'invalid address' => [['to' => ['not an address']], 'is not a valid email address'],
]);

it('MAIL-02 sends only from a mailbox the user may open, and only when it is switched on', function (): void {
    $mailbox = mailboxWithEnquiry();

    expect(fn () => app(SendEmail::class)->handle(outgoing($mailbox, staffUser(StaffRole::Receptionist))))->toThrow(AuthorizationException::class);

    $mailbox->update(['is_active' => false]);

    expect(fn () => app(SendEmail::class)->handle(outgoing($mailbox->fresh(), staffUser(StaffRole::Owner))))->toThrow(EmailNotSent::class, 'switched off');
    expect(MailTransports::sent())->toBeEmpty();
});

it('MAIL-02 forwards the original attachments and attaches uploaded files', function (): void {
    $mailbox = mailboxWithEnquiry(sample: 'attachment');
    $original = MailMessage::query()->with('attachments')->sole();
    $pdf = $original->attachments->firstWhere('is_inline', false);
    Storage::disk('local')->put('mail-centre/outgoing/upload.txt', 'room list');

    app(SendEmail::class)->handle(outgoing($mailbox, staffUser(StaffRole::Manager), [
        'mode' => ComposeMode::Forward,
        'replyTo' => $original,
        'forwardedAttachmentIds' => [$pdf->id],
        'uploads' => [['path' => 'mail-centre/outgoing/upload.txt', 'name' => 'Rooms.txt']],
    ]));

    $raw = MailTransports::sent()[0]['raw'];

    expect($raw)->toContain('filename=proof.pdf')->toContain('filename=Rooms.txt')
        ->not->toContain('In-Reply-To')
        ->and(Storage::disk('local')->exists('mail-centre/outgoing/upload.txt'))->toBeFalse();
});

it('MAIL-02 archives, deletes to Trash, stars and marks read at once and on the server at the next check', function (): void {
    $mailbox = mailboxWithEnquiry();
    $conversation = MailConversation::query()->sole();
    $manager = staffUser(StaffRole::Manager);

    $page = Livewire::actingAs($manager)->test(EmailCentre::class)->call('open', $conversation->id);
    $message = MailMessage::query()->sole();
    $page->call('toggleStar', $message->id)->call('moveTo', 'archive');

    expect($message->fresh())->location->toBe(MailFolderRole::Archive)->is_read->toBeTrue()->is_starred->toBeTrue()
        ->and(FakeMailServer::messagesIn($mailbox->address, 'INBOX'))->toHaveCount(1);

    app(MailboxSync::class)->run($mailbox->fresh());

    $log = collect(FakeMailServer::log($mailbox->address));

    expect($log->where('action', 'flags')->pluck('add')->flatten()->all())->toContain('\\Seen', '\\Flagged')
        ->and($log->where('action', 'move')->sole()['to'])->toBe('[Gmail]/All Mail')
        ->and(FakeMailServer::messagesIn($mailbox->address, 'INBOX'))->toBeEmpty()
        ->and($message->fresh()->pending_move)->toBeNull()
        ->and($message->fresh()->pending_flags)->toBeNull();

    Livewire::actingAs($manager)->test(EmailCentre::class, ['folder' => 'archive'])->call('open', $conversation->id)->call('moveTo', 'trash');
    app(MailboxSync::class)->run($mailbox->fresh());

    expect($message->fresh()->location)->toBe(MailFolderRole::Trash)
        ->and(FakeMailServer::messagesIn($mailbox->address, '[Gmail]/Trash'))->toHaveCount(1)
        ->and(MailMessage::query()->count())->toBe(1);
});

it('MAIL-02 archives, deletes and marks several ticked conversations at once', function (): void {
    $mailbox = testMailbox();
    foreach (['enquiry', 'attachment', 'malicious-html'] as $sample) {
        FakeMailServer::deliver($mailbox->address, 'INBOX', eml($sample));
    }
    app(MailboxSync::class)->run($mailbox);
    $bySubject = MailConversation::query()->get()->keyBy('subject');
    $enquiry = $bySubject['Room for 12-14 December?'];
    $payment = $bySubject['Proof of payment'];
    $offer = $bySubject['Special offer'];

    $page = Livewire::actingAs(staffUser(StaffRole::Manager))->test(EmailCentre::class)
        ->call('toggleSelectPage')->assertSet('selected', fn (array $ticked): bool => count($ticked) === 3)
        ->call('toggleSelectPage')->assertSet('selected', [])
        ->set('selected', [(string) $enquiry->id, (string) $payment->id])
        ->call('markSelected', true)->assertSet('selected', []);

    expect($enquiry->messages()->sole()->is_read)->toBeTrue()
        ->and($offer->messages()->sole()->is_read)->toBeFalse();

    $page->set('selected', [(string) $enquiry->id, (string) $payment->id])->call('moveSelected', 'archive')
        ->assertSet('selected', [])
        ->assertDontSee('Room for 12-14 December?')
        ->assertSee('Special offer');

    expect($enquiry->messages()->sole()->location)->toBe(MailFolderRole::Archive)
        ->and($payment->messages()->sole()->location)->toBe(MailFolderRole::Archive)
        ->and($offer->messages()->sole()->location)->toBe(MailFolderRole::Inbox);

    $page->call('selectFolder', 'archive')->set('selected', [(string) $payment->id])->call('moveSelected', 'trash');

    expect($payment->messages()->sole()->location)->toBe(MailFolderRole::Trash)
        ->and($enquiry->messages()->sole()->location)->toBe(MailFolderRole::Archive);
});

it('MAIL-02 leaves a ticked conversation alone when it is not in the open mailbox', function (): void {
    $mailbox = mailboxWithEnquiry();
    $other = Mailbox::factory()->gmail()->create(['address' => 'other@mail.example.test']);
    FakeMailServer::gmail($other->address);
    FakeMailServer::deliver($other->address, 'INBOX', eml('attachment'));
    app(MailboxSync::class)->run($other);
    $elsewhere = MailConversation::query()->where('mailbox_id', $other->id)->sole();
    $receptionist = staffUser(StaffRole::Receptionist);
    $mailbox->users()->attach($receptionist);

    Livewire::actingAs($receptionist)->test(EmailCentre::class)
        ->set('selected', [(string) $elsewhere->id])
        ->call('moveSelected', 'trash');

    expect($elsewhere->messages()->sole()->location)->toBe(MailFolderRole::Inbox);
});

it('MAIL-02 writes, saves a draft and sends it from the Email Centre', function (): void {
    $mailbox = mailboxWithEnquiry(['signature' => 'Reservations team']);
    $enquiry = MailMessage::query()->sole();
    $manager = staffUser(StaffRole::Manager);

    Livewire::actingAs($manager)->test(EmailCentre::class)
        ->mountAction('compose', ['mode' => 'reply', 'message' => $enquiry->id])
        ->assertSchemaStateSet(['to' => ['thandi@guest.example.test'], 'subject' => 'Re: Room for 12-14 December?'], 'mountedActionSchema0')
        ->callMountedAction(['saveDraft' => true]);

    $draft = MailDraft::query()->sole();

    expect($draft->to_addresses)->toBe(['thandi@guest.example.test'])
        ->and($draft->body)->toContain('Reservations team')->toContain('Thandi Demo')
        ->and(MailTransports::sent())->toBeEmpty();

    Livewire::actingAs($manager)->test(EmailCentre::class, ['folder' => 'drafts'])
        ->assertSee('Your drafts (not sent)')
        ->mountAction('compose', ['draft' => $draft->id])
        ->callMountedAction();

    expect(MailTransports::sent())->toHaveCount(1)
        ->and(MailDraft::query()->count())->toBe(0)
        ->and(MailMessage::query()->where('is_outgoing', true)->sole()->mail_conversation_id)->toBe($enquiry->mail_conversation_id);
});

it('MAIL-02 keeps the write window open and explains why when an email cannot be sent', function (): void {
    config(['mail_centre.allowed_recipients' => ['emaildethings@gmail.com']]);
    mailboxWithEnquiry();

    Livewire::actingAs(staffUser(StaffRole::Manager))->test(EmailCentre::class)
        ->callAction('compose', ['to' => ['someone@guest.example.test'], 'subject' => 'Hi', 'body' => '<p>Hi</p>'])
        ->assertNotified('Not sent')
        ->assertActionMounted('compose');

    expect(MailTransports::sent())->toBeEmpty();
});

it('MAIL-02 lets managers add email templates that fill in the guest for the conversation', function (): void {
    Guest::factory()->create(['email' => 'thandi@guest.example.test', 'first_name' => 'Thandi', 'last_name' => 'Demo']);
    $mailbox = mailboxWithEnquiry();
    $enquiry = MailMessage::query()->sole();
    $manager = staffUser(StaffRole::Manager);
    // A plain-letter name: the check reads the raw email, where letters such as "ü" are encoded.
    $manager->forceFill(['name' => 'Janine Smith'])->save();

    Livewire::actingAs($manager)->test(ListMessageTemplates::class)
        ->callAction('create', ['name' => 'Room available', 'body' => 'Dear {{ guest_first_name }}, a room is available. {{ staff_name }}'])
        ->assertHasNoActionErrors();

    $template = MessageTemplate::query()->where('channel', MessageChannel::Email)->sole();

    expect($template->key)->toBe('email.room_available');

    Livewire::actingAs($manager)->test(EmailCentre::class)
        ->mountAction('compose', ['mode' => 'reply', 'message' => $enquiry->id])
        ->setActionData(['template' => $template->id])
        ->callMountedAction();

    expect(MailTransports::sent()[0]['raw'])->toContain('Dear Thandi, a room is available. '.$manager->name);

    expect(staffUser(StaffRole::Receptionist)->can('create', MessageTemplate::class))->toBeFalse();
});
