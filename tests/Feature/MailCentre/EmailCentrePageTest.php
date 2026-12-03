<?php

declare(strict_types=1);

require_once __DIR__.'/MailCentreTestHelpers.php';

use App\Enums\StaffRole;
use App\Filament\Pages\EmailCentre;
use App\Filament\Resources\Mailboxes\Pages\CreateMailbox;
use App\Filament\Resources\Mailboxes\Pages\EditMailbox;
use App\Models\MailAttachment;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailMessage;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\Server\FakeMailServer;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    FakeMailServer::reset();
    Storage::fake('local');
    config(['mail_centre.disk' => 'local']);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Africa/Johannesburg'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

/**
 * A mailbox with the given sample emails already checked.
 */
function syncedMailbox(string ...$samples): Mailbox
{
    $mailbox = testMailbox();

    foreach ($samples as $sample) {
        FakeMailServer::deliver($mailbox->address, 'INBOX', eml($sample));
    }

    app(MailboxSync::class)->run($mailbox);

    return $mailbox->fresh();
}

it('MAIL-01 shows the Email Centre to owners and managers, and to receptionists only for mailboxes they were given', function (StaffRole $role, bool $given, int $status): void {
    $mailbox = syncedMailbox('enquiry');
    $user = staffUser($role);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    if ($given) {
        $mailbox->users()->attach($user);
    }

    $this->actingAs($user)->get('/admin/email-centre')->assertStatus($status);
})->with([
    'owner' => [StaffRole::Owner, false, 200],
    'manager' => [StaffRole::Manager, false, 200],
    'receptionist given the mailbox' => [StaffRole::Receptionist, true, 200],
    'receptionist not given it' => [StaffRole::Receptionist, false, 403],
    'housekeeping, even if given it' => [StaffRole::HousekeepingWorker, true, 403],
    'maintenance, even if given it' => [StaffRole::MaintenanceWorker, true, 403],
    'content editor, even if given it' => [StaffRole::ContentEditor, true, 403],
]);

it('MAIL-01 lists conversations with unread ones in bold and marks them read when opened', function (): void {
    $mailbox = syncedMailbox('enquiry');
    $conversation = MailConversation::query()->sole();

    $page = Livewire::actingAs(staffUser(StaffRole::Manager))->test(EmailCentre::class)
        ->assertSee($conversation->subject)
        ->assertSeeHtml('font-semibold')
        ->call('open', $conversation->id)
        ->assertSet('conversation', $conversation->id)
        ->assertDontSee('Choose a conversation to read it.');

    expect(MailMessage::query()->where('is_read', false)->count())->toBe(0)
        ->and($page->get('mailbox'))->toBe($mailbox->id);
});

it('MAIL-01 never opens a conversation of a mailbox the receptionist was not given', function (): void {
    $given = syncedMailbox('enquiry');
    $other = Mailbox::factory()->create(['address' => 'other@mail.example.test']);
    FakeMailServer::gmail($other->address);
    FakeMailServer::deliver($other->address, 'INBOX', eml('malicious-html'));
    app(MailboxSync::class)->run($other);
    $secret = MailConversation::query()->where('mailbox_id', $other->id)->sole();

    $receptionist = staffUser(StaffRole::Receptionist);
    $given->users()->attach($receptionist);

    Livewire::actingAs($receptionist)->test(EmailCentre::class)
        ->call('selectMailbox', $other->id)
        ->assertSet('mailbox', $given->id)
        ->call('open', $secret->id)
        ->assertSet('conversation', null)
        ->assertDontSee($secret->subject);

    expect($secret->messages()->value('is_read'))->toBeFalse();
});

it('MAIL-01 finds conversations by exact sender address, subject and unread', function (): void {
    syncedMailbox('enquiry', 'malicious-html');

    Livewire::actingAs(staffUser(StaffRole::Owner))->test(EmailCentre::class)
        ->set('filters.sender', 'SOMEONE@attacker.example.test')
        ->assertSee('Special offer')
        ->assertDontSee('Room for 12-14 December?')
        ->set('filters.sender', '')
        ->set('filters.subject', 'offer')
        ->assertSee('Special offer')
        ->call('clearFilters')
        ->set('filters.unread', true)
        ->assertSee('Special offer');
});

it('MAIL-01 serves email HTML cleaned, without scripts, in a sandbox, and blocks internet pictures until asked', function (): void {
    syncedMailbox('malicious-html');
    $message = MailMessage::query()->sole();
    $manager = staffUser(StaffRole::Manager);

    $response = $this->actingAs($manager)->get(route('email-centre.body', $message))->assertOk();
    $html = $response->getContent();

    expect($response->headers->get('Content-Security-Policy'))->toContain('sandbox')->toContain("default-src 'none'")->toContain('img-src data:;')
        ->and($html)->not->toContain('<script')->not->toContain('onload')->not->toContain('onerror')
        ->not->toContain('javascript:')->not->toContain('<iframe')->not->toContain('<form')
        ->not->toContain('tracker.example.test/pixel.gif')
        ->toContain('<b>friend</b>')->toContain('https://example.test/offer');

    $shown = $this->actingAs($manager)->get(route('email-centre.body', ['message' => $message, 'images' => 1]));

    expect($shown->headers->get('Content-Security-Policy'))->toContain('img-src data: https: http:')
        ->and($shown->getContent())->toContain('tracker.example.test/pixel.gif')->not->toContain('<script');
});

it('MAIL-01 refuses email HTML and attachments to users who may not open the mailbox', function (StaffRole $role): void {
    syncedMailbox('attachment');
    $message = MailMessage::query()->sole();
    $attachment = MailAttachment::query()->where('is_inline', false)->sole();
    $user = staffUser($role);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $this->actingAs($user)->get(route('email-centre.body', $message))->assertForbidden();
    $this->actingAs($user)->get(route('email-centre.attachment', $attachment))->assertForbidden();
})->with([StaffRole::Receptionist, StaffRole::HousekeepingWorker]);

it('MAIL-01 opens a PDF attachment in the browser after scanning it and logs who opened it', function (): void {
    syncedMailbox('attachment');
    $attachment = MailAttachment::query()->where('is_inline', false)->sole();
    $manager = staffUser(StaffRole::Manager);

    $response = $this->actingAs($manager)->get(route('email-centre.attachment', $attachment))->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and($response->headers->get('Content-Disposition'))->toContain('inline')
        ->and($attachment->fresh()->scan_status)->not->toBeNull()
        ->and(Activity::query()->where('event', 'attachment_opened')->where('causer_id', $manager->id)->exists())->toBeTrue();
});

it('MAIL-01 keeps Mailbox settings for the administrator only', function (StaffRole $role, int $status): void {
    $user = staffUser($role);
    $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');

    $this->actingAs($user)->get('/admin/mailboxes')->assertStatus($status);
})->with([
    'administrator' => [StaffRole::Administrator, 200],
    'owner' => [StaffRole::Owner, 403],
    'manager' => [StaffRole::Manager, 403],
    'receptionist' => [StaffRole::Receptionist, 403],
]);

it('MAIL-01 stores the mailbox password encrypted, never shows it and keeps it when left empty', function (): void {
    $admin = staffUser(StaffRole::Administrator);
    $this->actingAs($admin);

    Livewire::test(CreateMailbox::class)->fillForm([
        'address' => 'Lodge@Mail.Example.test',
        'name' => 'Lodge@Nyala (test)',
        'is_active' => false,
        'import_days' => 30,
        'imap_host' => 'imap.example.test', 'imap_port' => 993, 'imap_security' => 'ssl',
        'smtp_host' => 'smtp.example.test', 'smtp_port' => 465, 'smtp_security' => 'ssl',
        'username' => 'lodge@mail.example.test',
        'password' => 'first-secret-value',
    ])->call('create')->assertHasNoFormErrors();

    $mailbox = Mailbox::query()->sole();
    $stored = (string) DB::table('mailboxes')->where('id', $mailbox->id)->value('password');

    expect($mailbox->address)->toBe('lodge@mail.example.test')
        ->and($mailbox->driver)->toBe(Mailbox::DRIVER_IMAP)
        ->and($stored)->not->toContain('first-secret-value')
        ->and($mailbox->password)->toBe('first-secret-value');

    Livewire::test(EditMailbox::class, ['record' => $mailbox->id])
        ->assertSchemaStateSet(['password' => null])
        ->assertDontSee('first-secret-value')
        ->fillForm(['name' => 'Reservations'])
        ->call('save')->assertHasNoFormErrors();

    expect($mailbox->fresh()->password)->toBe('first-secret-value')
        ->and($mailbox->fresh()->name)->toBe('Reservations')
        ->and(Activity::query()->get()->pluck('properties')->toJson())->not->toContain('first-secret-value');
});

it('MAIL-01 tests the connection without sending, and never shows the password in an error', function (): void {
    $this->actingAs(staffUser(StaffRole::Administrator));
    $mailbox = testMailbox(['password' => 'hunter-secret-2']);

    Livewire::test(EditMailbox::class, ['record' => $mailbox->id])
        ->callAction('testConnection')
        ->assertNotified('Connection works');

    FakeMailServer::failWith($mailbox->address, 'LOGIN failed for password hunter-secret-2');

    Livewire::test(EditMailbox::class, ['record' => $mailbox->id])
        ->callAction('testConnection')
        ->assertNotified('Connection failed');

    expect(collect(session('filament.notifications'))->toJson())->not->toContain('hunter-secret-2');
});

it('MAIL-01 lets the administrator choose a folder by hand, which discovery then keeps', function (): void {
    $this->actingAs(staffUser(StaffRole::Administrator));
    $mailbox = testMailbox();
    FakeMailServer::addFolder($mailbox->address, 'Lodge/Handled', []);

    Livewire::test(EditMailbox::class, ['record' => $mailbox->id])
        ->callAction('chooseFolders', data: ['archive' => 'Lodge/Handled'])
        ->assertHasNoActionErrors();

    app(MailboxSync::class)->run($mailbox->fresh());

    expect($mailbox->folders()->where('role', 'archive')->first())
        ->path->toBe('Lodge/Handled')
        ->chosen_by_hand->toBeTrue();
});
