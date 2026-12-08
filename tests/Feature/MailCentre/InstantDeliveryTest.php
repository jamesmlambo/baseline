<?php

declare(strict_types=1);

require_once __DIR__.'/MailCentreTestHelpers.php';

use App\Enums\StaffRole;
use App\Events\MailCentre\MailboxUpdated;
use App\Events\MailCentre\NewMailSaved;
use App\Filament\Pages\EmailCentre;
use App\Models\MailMessage;
use App\Models\MailSyncRun;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\MailListener;
use App\Services\MailCentre\Server\FakeMailServer;
use App\Services\Operations\StopSignal;
use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Sleep;
use Livewire\Livewire;

beforeEach(function (): void {
    FakeMailServer::reset();
    Storage::fake('local');
    Sleep::fake();
    config(['mail_centre.disk' => 'local']);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Africa/Johannesburg'));
});

it('MAIL-05 saves new mail the moment the server announces it and tells open pages', function (): void {
    Event::fake([NewMailSaved::class]);
    $mailbox = testMailbox();
    app(MailboxSync::class)->run($mailbox);
    $delivered = false;
    $idles = fn (): int => collect(FakeMailServer::log($mailbox->address))->where('action', 'idle')->count();

    // While the listener waits, the guest's email arrives and the server announces it.
    app(MailListener::class)->listen($mailbox, function () use ($mailbox, $idles, &$delivered): bool {
        if ($idles() === 1 && ! $delivered) {
            FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
            $delivered = true;

            return false;
        }

        return $idles() >= 1;
    });

    expect(MailMessage::query()->count())->toBe(1)
        ->and(MailSyncRun::query()->where('trigger', MailboxSync::TRIGGER_INSTANT)->where('new_messages', 1)->exists())->toBeTrue();

    Event::assertDispatched(NewMailSaved::class, fn (NewMailSaved $event): bool => $event->mailboxId === $mailbox->id);
});

it('MAIL-05 leaves servers without IDLE to the 2-minute check', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::withoutIdle($mailbox->address);
    $said = [];

    app(MailListener::class)->listen($mailbox, fn (): bool => false, function (string $line) use (&$said): void {
        $said[] = $line;
    });

    expect($said)->toHaveCount(1)
        ->and($said[0])->toContain('does not support instant delivery')
        ->and(collect(FakeMailServer::log($mailbox->address))->where('action', 'idle'))->toBeEmpty();
});

it('MAIL-05 tries again, waiting longer, when the connection is lost', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::failWith($mailbox->address, 'Connection reset');
    $attempts = 0;

    app(MailListener::class)->listen($mailbox, function () use (&$attempts, $mailbox): bool {
        if (++$attempts === 3) {
            FakeMailServer::failWith($mailbox->address, null);
        }

        return $attempts > 3 && collect(FakeMailServer::log($mailbox->address))->where('action', 'idle')->isNotEmpty();
    });

    Sleep::assertSequence([Sleep::for(10)->seconds(), Sleep::for(20)->seconds()]);
});

it('MAIL-05 announces new mail through Reverb only when Reverb is on, with no email content', function (): void {
    Event::fake([MailboxUpdated::class]);
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));

    config(['broadcasting.default' => 'log']);
    app(MailboxSync::class)->run($mailbox);
    Event::assertNotDispatched(MailboxUpdated::class);

    config(['broadcasting.default' => 'reverb']);
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    app(MailboxSync::class)->run($mailbox->fresh());

    Event::assertDispatched(MailboxUpdated::class, function (MailboxUpdated $event) use ($mailbox): bool {
        return $event->broadcastOn()->name === 'private-mail-centre.mailbox.'.$mailbox->id
            && $event->broadcastWith() === ['mailbox' => $mailbox->id, 'new' => 1];
    });
});

it('MAIL-05 lets only people who may open the mailbox listen to it', function (StaffRole $role, bool $given, bool $allowed): void {
    $mailbox = testMailbox();
    $user = staffUser($role);

    if ($given) {
        $mailbox->users()->attach($user);
    }

    $channel = Broadcast::driver()->getChannels()['mail-centre.mailbox.{mailbox}'];

    expect($channel($user, $mailbox))->toBe($allowed);
})->with([
    'manager' => [StaffRole::Manager, false, true],
    'receptionist given it' => [StaffRole::Receptionist, true, true],
    'receptionist not given it' => [StaffRole::Receptionist, false, false],
    'housekeeping' => [StaffRole::HousekeepingWorker, true, false],
]);

it('MAIL-05 refreshes the open Email Centre when new mail is announced', function (): void {
    config(['broadcasting.default' => 'reverb']);
    Filament::setCurrentPanel(Filament::getPanel('admin'));
    $mailbox = testMailbox();

    $page = Livewire::actingAs(staffUser(StaffRole::Manager))->test(EmailCentre::class)->assertDontSee('Room for 12-14 December?');

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);

    $page->dispatch('echo-private:mail-centre.mailbox.'.$mailbox->id.',.mail.new', ['mailbox' => $mailbox->id, 'new' => 1])
        ->assertSee('Room for 12-14 December?');
});

it('MAIL-05 waits for a mailbox to be switched on instead of stopping, so a Cloud background process does not restart over and over', function (): void {
    Sleep::fake(syncWithCarbon: true);

    $this->artisan('mail:listen', ['--max-time' => 150])
        ->expectsOutput('No switched-on mailbox yet; checking again every minute.')
        ->assertExitCode(0);

    Sleep::assertSleptTimes(3);
});

it('REVIEW H-04 stops listening once a shutdown has been requested, also when the request comes after the loop was set up', function (): void {
    $mailbox = testMailbox();
    $stop = new StopSignal;
    $checks = 0;

    // Built before the request, exactly as mail:listen builds it; the request arrives while it is listening.
    $shouldStop = function () use ($stop, &$checks): bool {
        if (++$checks === 2) {
            $stop->request();
        }

        return $stop->requested();
    };

    app(MailListener::class)->listen($mailbox, $shouldStop);

    expect($stop->requested())->toBeTrue()
        ->and(collect(FakeMailServer::log($mailbox->address))->where('action', 'idle')->count())->toBeLessThanOrEqual(1);
});
