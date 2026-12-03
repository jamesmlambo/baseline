<?php

declare(strict_types=1);

require_once __DIR__.'/MailCentreTestHelpers.php';

use App\Enums\ConversationStatus;
use App\Enums\StaffRole;
use App\Enums\TaskType;
use App\Filament\Pages\EmailCentre;
use App\Models\MailConversation;
use App\Models\MailNote;
use App\Models\Task;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\Server\FakeMailServer;
use App\Services\MailCentre\Server\MailTransports;
use App\Services\MailCentre\Teamwork;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function (): void {
    FakeMailServer::reset();
    MailTransports::reset();
    Storage::fake('local');
    config(['mail_centre.disk' => 'local', 'mail_centre.allowed_recipients' => []]);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Africa/Johannesburg'));
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $this->mailbox = testMailbox();
    FakeMailServer::deliver($this->mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($this->mailbox);
    $this->conversation = MailConversation::query()->sole();
});

it('MAIL-04 gives a conversation to someone who may open the mailbox and finds it under "Me"', function (): void {
    $manager = staffUser(StaffRole::Manager);
    $receptionist = staffUser(StaffRole::Receptionist);
    $this->mailbox->users()->attach($receptionist);
    $outsider = staffUser(StaffRole::Receptionist);

    Livewire::actingAs($manager)->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->callAction('assign', ['assigned_to' => $outsider->id])
        ->assertHasActionErrors(['assigned_to']);

    Livewire::actingAs($manager)->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->callAction('assign', ['assigned_to' => $receptionist->id]);

    expect($this->conversation->fresh()->assigned_to)->toBe($receptionist->id);

    Livewire::actingAs($receptionist)->test(EmailCentre::class)
        ->set('filters.assigned', 'me')->assertSee('Room for 12-14 December?')
        ->set('filters.assigned', 'nobody')->assertDontSee('Room for 12-14 December?');
});

it('MAIL-04 sets the status, and a new email from the guest opens the conversation again', function (): void {
    Livewire::actingAs(staffUser(StaffRole::Manager))->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->call('setStatus', 'done')
        ->call('closeConversation')
        ->set('filters.status', 'done')->assertSee('Room for 12-14 December?')
        ->set('filters.status', 'open')->assertDontSee('Room for 12-14 December?');

    expect($this->conversation->fresh()->status)->toBe(ConversationStatus::Done);

    FakeMailServer::deliver($this->mailbox->address, 'INBOX', eml('guest-reply'));
    app(MailboxSync::class)->run($this->mailbox->fresh());

    expect($this->conversation->fresh()->status)->toBeNull();
});

it('MAIL-04 keeps internal notes encrypted, shows them with the history and never emails them', function (): void {
    $manager = staffUser(StaffRole::Manager);

    Livewire::actingAs($manager)->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->callAction('addNote', ['body' => 'Guest is a returning visitor'])
        ->call('setStatus', 'waiting')
        ->assertSee('Guest is a returning visitor')
        ->assertSee('Marked Waiting for guest');

    expect(MailNote::query()->sole()->user_id)->toBe($manager->id)
        ->and((string) DB::table('mail_notes')->value('body'))->not->toContain('returning visitor')
        ->and(MailTransports::sent())->toBeEmpty();
});

it('MAIL-04 makes a task from an email, linked back to the conversation', function (): void {
    Livewire::actingAs(staffUser(StaffRole::Manager))->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->callAction('createTask', ['type' => TaskType::General->value, 'title' => 'Prepare welcome note'])
        ->assertHasNoActionErrors()
        ->assertSee('Tasks from this email');

    expect(Task::query()->sole())
        ->source->toBe(Task::SOURCE_EMAIL)
        ->mail_conversation_id->toBe($this->conversation->id)
        ->title->toBe('Prepare welcome note');
});

it('MAIL-04 warns when someone else is writing a reply, and stops when they send or leave it', function (): void {
    $first = staffUser(StaffRole::Manager);
    $second = staffUser(StaffRole::Owner);
    $message = $this->conversation->messages()->first();

    Livewire::actingAs($first)->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->mountAction('compose', ['mode' => 'reply', 'message' => $message->id]);

    Livewire::actingAs($second)->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->assertSee($first->name.' is writing a reply to this conversation right now.');

    app(Teamwork::class)->stopReplying($this->conversation, $first);

    Livewire::actingAs($second)->test(EmailCentre::class)->call('open', $this->conversation->id)
        ->assertDontSee('is writing a reply');

    app(Teamwork::class)->startReplying($this->conversation, $first);
    $this->travel(Teamwork::REPLYING_SECONDS + 1)->seconds();

    expect(app(Teamwork::class)->othersReplying($this->conversation, $second))->toBe([]);
});
