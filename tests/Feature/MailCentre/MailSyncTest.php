<?php

declare(strict_types=1);

require_once __DIR__.'/MailCentreTestHelpers.php';

use App\Enums\MailFolderRole;
use App\Models\Guest;
use App\Models\MailConversation;
use App\Models\MailHeldMessage;
use App\Models\MailMessage;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\MessageStore;
use App\Services\MailCentre\Server\FakeMailServer;
use App\Services\MailCentre\Server\RemoteMessage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    FakeMailServer::reset();
    Storage::fake('local');
    config(['mail_centre.disk' => 'local']);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00', 'Africa/Johannesburg'));
});

it('MAIL-01 imports the last 30 days on the first sync and finds the Gmail folders by their flags', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    FakeMailServer::deliver($mailbox->address, 'INBOX', str_replace('enquiry-1@', 'old-1@', eml('enquiry', CarbonImmutable::parse('2026-09-01'))));

    $run = app(MailboxSync::class)->run($mailbox);

    expect($run->status)->toBe('ok')
        ->and($run->new_messages)->toBe(1)
        ->and(MailMessage::query()->sole()->message_id)->toBe('<enquiry-1@guest.example.test>')
        ->and($mailbox->folders()->pluck('path', 'role')->all())->toMatchArray([
            'inbox' => 'INBOX', 'sent' => '[Gmail]/Sent Mail', 'drafts' => '[Gmail]/Drafts', 'spam' => '[Gmail]/Spam', 'trash' => '[Gmail]/Trash', 'archive' => '[Gmail]/All Mail',
        ]);
});

it('MAIL-01 reads only new UIDs after the first sync', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $run = app(MailboxSync::class)->run($mailbox->fresh());

    $fetches = collect(FakeMailServer::log($mailbox->address))->where('action', 'fetch')->where('path', 'INBOX')->pluck('uid')->all();

    expect($run->new_messages)->toBe(1)
        ->and($fetches)->toBe([1, 2])
        ->and($mailbox->folders()->where('role', 'inbox')->value('last_uid'))->toBe(2);
});

it('MAIL-01 never saves the same Message-ID twice, also after the server renumbers a folder', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);

    FakeMailServer::renumber($mailbox->address, 'INBOX', 99);
    app(MailboxSync::class)->run($mailbox->fresh());

    expect(MailMessage::query()->count())->toBe(1)
        ->and($mailbox->folders()->where('role', 'inbox')->value('uid_validity'))->toBe(99);
});

it('MAIL-01 keeps a message moved to Trash in another mail program in Trash', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);

    FakeMailServer::deliver($mailbox->address, '[Gmail]/Trash', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox->fresh());

    expect(MailMessage::query()->sole()->location)->toBe(MailFolderRole::Trash);
});

it('MAIL-01 groups an enquiry, our reply and the guest answer into one conversation, in any order', function (bool $replyFirst): void {
    $mailbox = testMailbox();

    if ($replyFirst) {
        FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
        FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    } else {
        FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
        FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    }
    FakeMailServer::deliver($mailbox->address, '[Gmail]/Sent Mail', eml('our-reply'), ['\\Seen']);
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('malicious-html'));

    app(MailboxSync::class)->run($mailbox);

    $thread = MailMessage::query()->where('message_id', '<enquiry-1@guest.example.test>')->sole()->conversation;

    expect(MailConversation::query()->count())->toBe(2)
        ->and($thread->messages()->count())->toBe(3)
        ->and($thread->subject)->toBe($replyFirst ? 'Re: Room for 12-14 December?' : 'Room for 12-14 December?')
        ->and(MailMessage::query()->where('message_id', '<reply-1@mail.example.test>')->sole())
        ->is_outgoing->toBeTrue()
        ->location->toBe(MailFolderRole::Sent);
})->with(['in order' => [false], 'reply first' => [true]]);

it('MAIL-01 links a conversation to a guest only when exactly one guest has that address', function (int $guestsWithAddress): void {
    Guest::factory()->count($guestsWithAddress)->create(['email' => 'thandi@guest.example.test']);
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));

    app(MailboxSync::class)->run($mailbox);

    $conversation = MailConversation::query()->sole();

    expect($conversation->guest_id)->toBe($guestsWithAddress === 1 ? Guest::query()->sole()->id : null);
})->with(['one guest' => [1], 'two guests' => [2], 'no guest' => [0]]);

it('MAIL-01 stores addresses, bodies and the original encrypted', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);

    $row = (array) DB::table('mail_messages')->first();
    $message = MailMessage::query()->sole();

    expect(json_encode($row))->not->toContain('thandi@guest.example.test')->not->toContain('Do you have a room')
        ->and($message->from_address)->toBe('thandi@guest.example.test')
        ->and($message->text_body)->toContain('Do you have a room')
        ->and(Storage::disk('local')->get($message->eml_path))->not->toContain('Do you have a room')
        ->and($message->is_read)->toBeFalse();
});

it('MAIL-01 lists attachments at sync without saving the files', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('attachment'));
    app(MailboxSync::class)->run($mailbox);

    $message = MailMessage::query()->sole();

    expect($message->attachments->map->only(['filename', 'mime_type', 'is_inline'])->all())->toBe([
        ['filename' => 'logo.png', 'mime_type' => 'image/png', 'is_inline' => true],
        ['filename' => 'proof.pdf', 'mime_type' => 'application/pdf', 'is_inline' => false],
    ])->and($message->attachments->first()->getMedia('file'))->toHaveCount(0);
});

it('MAIL-01 gives a message without a Message-ID a stable one so it is saved once', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('no-message-id'));
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('no-message-id'));

    app(MailboxSync::class)->run($mailbox);

    expect(MailMessage::query()->sole()->message_id)->toEndWith('@no-message-id.lodge>');
});

it('MAIL-01 backs off after failures, logs each run and recovers', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::failWith($mailbox->address, 'Connection refused');

    $first = app(MailboxSync::class)->run($mailbox);
    $second = app(MailboxSync::class)->run($mailbox->fresh());

    expect($first->status)->toBe('failed')
        ->and($first->error)->toBe('Connection refused')
        ->and($mailbox->fresh())->sync_failures->toBe(2)
        ->and($mailbox->fresh()->next_sync_at->equalTo(now()->addMinutes(4)))->toBeTrue()
        ->and(app(MailboxSync::class)->due())->toBe([]);

    FakeMailServer::failWith($mailbox->address, null);
    $this->travel(5)->minutes();

    expect(collect(app(MailboxSync::class)->due())->pluck('id')->all())->toBe([$mailbox->id]);

    $third = app(MailboxSync::class)->run($mailbox->fresh());

    expect($third->status)->toBe('ok')
        ->and($mailbox->fresh())->sync_failures->toBe(0)->next_sync_at->toBeNull()->last_sync_error->toBeNull()
        ->and($second->id)->not->toBe($third->id);
});

it('MAIL-01 skips a folder another run is reading, so nothing is saved twice', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $inbox = $mailbox->folders()->where('role', 'inbox')->sole();

    $lock = Cache::lock('mail-centre:sync-folder:'.$inbox->id, 300);
    $lock->get();
    $whileLocked = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);
    $lock->release();
    $afterwards = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($whileLocked->new_messages)->toBe(0)
        ->and($afterwards->new_messages)->toBe(1)
        ->and(MailMessage::query()->count())->toBe(2);
});

it('MAIL-01 finds folders by their usual names on servers without special-use flags and keeps folders chosen by hand', function (): void {
    $mailbox = testMailbox(['imap_host' => 'mail.example.test']);
    FakeMailServer::plain($mailbox->address, ['INBOX', 'INBOX.Sent', 'INBOX.Drafts', 'INBOX.spam', 'INBOX.Trash', 'Old Mail']);
    $mailbox->folders()->create(['role' => MailFolderRole::Archive, 'path' => 'Old Mail', 'chosen_by_hand' => true]);

    app(MailboxSync::class)->run($mailbox);

    expect($mailbox->folders()->pluck('path', 'role')->all())->toMatchArray([
        'inbox' => 'INBOX', 'sent' => 'INBOX.Sent', 'drafts' => 'INBOX.Drafts', 'spam' => 'INBOX.spam', 'trash' => 'INBOX.Trash', 'archive' => 'Old Mail',
    ]);
});

it('MAIL-01 stops reading a folder after its time limit and carries on from there on the next check', function (): void {
    // VERIFY-4 R4-04: the time is checked before every email, the first included, so the limit is reached by a
    // slow server (one answer takes the folder's whole 40 seconds) and no longer by setting the limit to nothing.
    FakeMailServer::onEachFetch(fn () => test()->travel(40)->seconds());
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));

    $first = app(MailboxSync::class)->run($mailbox, only: MailFolderRole::Inbox);
    $second = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($first->new_messages)->toBe(1)
        ->and($second->new_messages)->toBe(1)
        ->and(MailMessage::query()->count())->toBe(2);
});

it('REVIEW H-05 brings in an email over the size limit as a short notice, never whole', function (): void {
    config(['mail_centre.max_message_kb' => 1]);
    $mailbox = testMailbox();
    $huge = str_replace('enquiry-1@', 'huge-1@', eml('enquiry')).str_repeat("PADDING-THAT-MUST-NOT-BE-STORED\r\n", 200);
    FakeMailServer::deliver($mailbox->address, 'INBOX', $huge);
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));

    $run = app(MailboxSync::class)->run($mailbox);
    $notice = MailMessage::query()->where('message_id', '<huge-1@guest.example.test>')->sole();

    expect($run->status)->toBe('ok')
        ->and($run->new_messages)->toBe(2)
        ->and($notice->subject)->toBe('Room for 12-14 December?')
        ->and($notice->text_body)->toContain('too large to show in the Email Centre')
        ->and($notice->text_body)->not->toContain('PADDING-THAT-MUST-NOT-BE-STORED')
        ->and(app(MessageStore::class)->original($notice))->not->toContain('PADDING-THAT-MUST-NOT-BE-STORED');
});

it('REVIEW H-05 leaves an email under the size limit exactly as it was', function (): void {
    config(['mail_centre.max_message_kb' => 10240]);
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('attachment'));

    app(MailboxSync::class)->run($mailbox);
    $message = MailMessage::query()->sole();

    expect((string) $message->text_body)->not->toContain('too large')
        ->and($message->attachments()->count())->toBeGreaterThan(0)
        ->and($message->attachments()->first()->size)->toBeGreaterThan(0);
});

it('REVIEW M-02 asks again for a listed email the server did not hand over, instead of skipping it', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $uid = $inbox->fresh()->last_uid + 1;
    FakeMailServer::withholdFetches($mailbox->address, 'INBOX', $uid, 1);

    $first = app(MailboxSync::class)->run($mailbox->fresh());

    expect($first->new_messages)->toBe(0)
        ->and($inbox->fresh()->last_uid)->toBe($uid - 1);

    $second = app(MailboxSync::class)->run($mailbox->fresh());

    expect($second->new_messages)->toBe(1)
        ->and($inbox->fresh()->last_uid)->toBe($uid);
});

it('REVIEW M-02 moves past an email that stays missing, so one deleted message cannot block the folder', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $uid = $inbox->fresh()->last_uid + 1;
    FakeMailServer::withholdFetches($mailbox->address, 'INBOX', $uid, 99);

    foreach (range(1, MailboxSync::MISSING_MESSAGE_TRIES) as $run) {
        app(MailboxSync::class)->run($mailbox->fresh());
    }

    expect($inbox->fresh()->last_uid)->toBe($uid);
});

it('VERIFY N-06 says in the log which email was passed over, so it can be looked up in the mailbox', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $uid = $inbox->fresh()->last_uid + 1;
    FakeMailServer::withholdFetches($mailbox->address, 'INBOX', $uid, 99);
    Log::spy();

    foreach (range(1, MailboxSync::MISSING_MESSAGE_TRIES) as $run) {
        app(MailboxSync::class)->run($mailbox->fresh());
    }

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $context): bool => str_contains($message, 'passed over') && $context['uid'] === $uid && $context['folder_id'] === $inbox->id)
        ->once();
});

it('VERIFY N-06 starts counting afresh once an email has arrived, so an old count is never carried to another email', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $uid = $inbox->fresh()->last_uid + 1;
    FakeMailServer::withholdFetches($mailbox->address, 'INBOX', $uid, MailboxSync::MISSING_MESSAGE_TRIES - 1);

    foreach (range(1, MailboxSync::MISSING_MESSAGE_TRIES) as $run) {
        app(MailboxSync::class)->run($mailbox->fresh());
    }

    $validity = $inbox->fresh()->uid_validity;

    expect($inbox->fresh()->last_uid)->toBe($uid)
        ->and(MailMessage::query()->where('mailbox_id', $mailbox->id)->count())->toBe(2)
        ->and(Cache::has("mail-centre:missing:{$inbox->id}:{$validity}:{$uid}"))->toBeFalse();
});

it('VERIFY N-04 never fetches an email whole when the server does not say how large it is', function (): void {
    config(['mail_centre.max_message_kb' => 10240]);

    expect(RemoteMessage::exceeds(null))->toBeTrue()
        ->and(RemoteMessage::exceeds(500))->toBeFalse();

    $head = "From: Guest <guest@example.com>\r\nSubject: Booking\r\nX-Padding: ".str_repeat('a', 200_000)."\r\n";
    $first = RemoteMessage::tooLarge(41, $head, null);
    $second = RemoteMessage::tooLarge(42, $head, null);

    // The notice says the size is not known, keeps who and what, and does not carry a huge header block along.
    expect($first->raw)->toContain('did not say how large')
        ->and($first->raw)->toContain('Subject: Booking')
        ->and(strlen($first->raw))->toBeLessThan(2000)
        // Two different emails without a Message-ID stay two emails.
        ->and($first->raw)->not->toBe($second->raw);

    config(['mail_centre.max_message_kb' => 0]);
    expect(RemoteMessage::exceeds(null))->toBeFalse();
});

it('VERIFY-2 R2-09 keeps an email it moved past on record and brings it in once the server hands it over', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $uid = $inbox->fresh()->last_uid + 1;
    // Withheld for the three first asks and for one later ask, then handed over.
    FakeMailServer::withholdFetches($mailbox->address, 'INBOX', $uid, MailboxSync::MISSING_MESSAGE_TRIES + 1);

    foreach (range(1, MailboxSync::MISSING_MESSAGE_TRIES) as $run) {
        app(MailboxSync::class)->run($mailbox->fresh());
    }

    $held = MailHeldMessage::query()->sole();

    expect($inbox->fresh()->last_uid)->toBe($uid)
        ->and($held->only(['mailbox_id', 'mail_folder_id', 'uid_validity', 'uid', 'reason', 'resolved_at']))->toBe([
            'mailbox_id' => $mailbox->id, 'mail_folder_id' => $inbox->id, 'uid_validity' => (int) $inbox->fresh()->uid_validity,
            'uid' => $uid, 'reason' => MailHeldMessage::NOT_HANDED_OVER, 'resolved_at' => null,
        ])
        ->and($mailbox->heldMessages()->waiting()->count())->toBe(1);

    $stillWithheld = app(MailboxSync::class)->run($mailbox->fresh());

    expect($stillWithheld->new_messages)->toBe(0)->and($held->fresh()->attempts)->toBe(1)->and($held->fresh()->resolved_at)->toBeNull();

    $handedOver = app(MailboxSync::class)->run($mailbox->fresh());

    expect($handedOver->new_messages)->toBe(1)
        ->and($held->fresh()->resolved_at)->not->toBeNull()
        ->and($mailbox->heldMessages()->waiting()->count())->toBe(0)
        ->and(MailMessage::query()->where('mailbox_id', $mailbox->id)->where('uid', $uid)->exists())->toBeTrue();
});

it('VERIFY-2 R2-09 stops asking for a held email after the folder is renumbered, but keeps it on record', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();
    $held = MailHeldMessage::query()->create([
        'mailbox_id' => $mailbox->id, 'mail_folder_id' => $inbox->id, 'uid_validity' => (int) $inbox->uid_validity + 1,
        'uid' => 1, 'reason' => MailHeldMessage::NOT_HANDED_OVER,
    ]);

    app(MailboxSync::class)->run($mailbox->fresh());

    // The same number under another numbering is another email: it is never fetched in its place.
    expect($held->fresh()->attempts)->toBe(0)->and($held->fresh()->resolved_at)->toBeNull();
});

it('VERIFY-2 R2-09 records where an oversized email sits and its real size, next to the notice staff see', function (): void {
    config(['mail_centre.max_message_kb' => 1]);
    $mailbox = testMailbox();
    $huge = str_replace('enquiry-1@', 'huge-2@', eml('enquiry')).str_repeat("PADDING\r\n", 400);
    FakeMailServer::deliver($mailbox->address, 'INBOX', $huge);

    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();
    $held = MailHeldMessage::query()->sole();

    expect($held->reason)->toBe(MailHeldMessage::TOO_LARGE)
        ->and($held->size_bytes)->toBe(strlen($huge))
        ->and($held->mail_folder_id)->toBe($inbox->id)
        ->and($held->uid_validity)->toBe((int) $inbox->uid_validity)
        ->and($held->uid)->toBe($inbox->last_uid);

    $notice = RemoteMessage::tooLarge(7, '', null);

    expect($notice->tooLarge)->toBeTrue()->and($notice->bytes)->toBeNull();
});

/**
 * A mailbox with one email already saved, $held emails on record as moved past, and one new email waiting.
 *
 * @return array{0: AppModelsMailbox, 1: AppModelsMailFolder}
 */
function mailboxWithHeldAndNewMail(int $held): array
{
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();

    foreach (range(1, $held) as $number) {
        $uid = FakeMailServer::deliver($mailbox->address, 'INBOX', str_replace('enquiry-1@', "held-{$number}@", eml('enquiry')));
        MailHeldMessage::query()->create([
            'mailbox_id' => $mailbox->id, 'mail_folder_id' => $inbox->id, 'uid_validity' => (int) $inbox->uid_validity,
            'uid' => $uid, 'reason' => MailHeldMessage::NOT_HANDED_OVER,
        ]);
        $inbox->forceFill(['last_uid' => $uid])->save();
    }

    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));

    return [$mailbox, $inbox];
}

it('VERIFY-3 R3-04 counts asking again for held emails against the folder time limit, and still reads new mail', function (): void {
    [$mailbox, $inbox] = mailboxWithHeldAndNewMail(held: 4);
    $before = count(FakeMailServer::log($mailbox->address));
    // A slow server: every answer takes 25 of the folder's 40 seconds.
    FakeMailServer::onEachFetch(fn () => test()->travel(25)->seconds());
    // VERIFY-4 R4-04: held emails and new mail take turns at going first; this run it is the held emails' turn.
    Cache::put('mail-centre:held-first:'.$inbox->id, true, now()->addDay());

    $run = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    $fetched = collect(array_slice(FakeMailServer::log($mailbox->address), $before))->where('action', 'fetch')->pluck('uid')->all();

    // One held email (their share, half the time, is used up by it), then the one new email. Not all four held.
    expect($fetched)->toHaveCount(2)
        ->and($fetched[1])->toBe($inbox->fresh()->last_uid)
        ->and($run->new_messages)->toBe(2)
        ->and($mailbox->heldMessages()->waiting()->count())->toBe(3);
});

it('VERIFY-3 R3-04 keeps the folder locked for as long as a slow step can take, so a second run cannot start meanwhile', function (): void {
    [$mailbox, $inbox] = mailboxWithHeldAndNewMail(held: 1);
    $taken = [];
    // The listing takes one long wait and the email after it two. The old lock (time limit plus 20 seconds)
    // would have run out during the second step. VERIFY-4 R4-04: no third step is begun, the time being up.
    FakeMailServer::onEachListing(function () use (&$taken, $inbox): void {
        test()->travel(MailboxSync::SERVER_ANSWER_SECONDS)->seconds();
        $taken[] = Cache::lock('mail-centre:sync-folder:'.$inbox->id, 10)->get();
    });
    FakeMailServer::onEachFetch(function () use (&$taken, $inbox): void {
        test()->travel(MailboxSync::SERVER_ANSWER_SECONDS * 2)->seconds();
        $other = Cache::lock('mail-centre:sync-folder:'.$inbox->id, 10);
        $taken[] = $other->get();
    });

    app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($taken)->toBe([false, false])
        ->and(MailboxSync::lockSeconds(40))->toBeGreaterThan(40 + MailboxSync::SERVER_ANSWER_SECONDS * 2 + 20)
        // Released at the end, so the next run is not kept waiting.
        ->and(Cache::lock('mail-centre:sync-folder:'.$inbox->id, 10)->get())->toBeTrue();
});

it('VERIFY-3 R3-04 writes nothing once its lock may have run out, and reads that email on the next run instead', function (): void {
    [$mailbox, $inbox] = mailboxWithHeldAndNewMail(held: 1);
    $lastUid = $inbox->fresh()->last_uid;
    $messages = MailMessage::query()->count();
    Log::spy();
    // The server takes longer over one answer than the whole lock lasts.
    FakeMailServer::onEachFetch(fn () => test()->travel(MailboxSync::lockSeconds(40) + 1)->seconds());

    $slow = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($slow->status)->toBe('ok')
        ->and($slow->new_messages)->toBe(0)
        ->and(MailMessage::query()->count())->toBe($messages)
        ->and($inbox->fresh()->last_uid)->toBe($lastUid)
        ->and($mailbox->heldMessages()->waiting()->sole()->attempts)->toBe(0);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'answered too slowly'))->once();

    FakeMailServer::onEachFetch(null);
    $next = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($next->new_messages)->toBe(2)
        ->and(MailMessage::query()->count())->toBe($messages + 2)
        ->and($mailbox->heldMessages()->waiting()->count())->toBe(0);
});

it('VERIFY-4 R4-04 asks the server for nothing more once listing the folder has used up its time', function (): void {
    [$mailbox, $inbox] = mailboxWithHeldAndNewMail(held: 2);
    $lastUid = $inbox->fresh()->last_uid;
    $before = count(FakeMailServer::log($mailbox->address));
    Log::spy();
    // The listing alone takes the folder's whole 40 seconds.
    FakeMailServer::onEachListing(fn () => test()->travel(41)->seconds());

    $run = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    $fetched = collect(array_slice(FakeMailServer::log($mailbox->address), $before))->where('action', 'fetch');

    expect($fetched)->toBeEmpty()
        ->and($run->status)->toBe('ok')
        ->and($run->new_messages)->toBe(0)
        ->and($inbox->fresh()->last_uid)->toBe($lastUid);
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message): bool => str_contains($message, 'no time left'))->once();
});

it('VERIFY-4 R4-04 lets held emails and new mail take turns at going first, so a slow server starves neither', function (): void {
    [$mailbox, $inbox] = mailboxWithHeldAndNewMail(held: 2);
    // One answer takes the whole 40 seconds: only whoever goes first is served in a run.
    FakeMailServer::onEachFetch(fn () => test()->travel(40)->seconds());
    $firstServed = [];

    foreach (range(1, 2) as $run) {
        $before = count(FakeMailServer::log($mailbox->address));
        app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);
        $fetched = collect(array_slice(FakeMailServer::log($mailbox->address), $before))->where('action', 'fetch')->pluck('uid')->all();
        $firstServed[] = MailHeldMessage::query()->where('uid', $fetched[0] ?? 0)->exists() ? 'held' : 'new';

        expect($fetched)->toHaveCount(1);
    }

    sort($firstServed);

    expect($firstServed)->toBe(['held', 'new']);
});

it('VERIFY-4 R4-04 a run that lost the folder to another run while the server answered writes nothing', function (): void {
    [$mailbox, $inbox] = mailboxWithHeldAndNewMail(held: 1);
    $lastUid = $inbox->fresh()->last_uid;
    $messages = MailMessage::query()->count();
    // While this run waits for an answer, its lock is gone and a second run holds the folder. No time passes on
    // the clock, so only the check of who holds the lock can stop it.
    FakeMailServer::onEachFetch(function () use ($inbox): void {
        Cache::lock('mail-centre:sync-folder:'.$inbox->id)->forceRelease();
        Cache::lock('mail-centre:sync-folder:'.$inbox->id, 600)->get();
    });

    $run = app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($run->new_messages)->toBe(0)
        ->and(MailMessage::query()->count())->toBe($messages)
        ->and($inbox->fresh()->last_uid)->toBe($lastUid)
        ->and($mailbox->heldMessages()->waiting()->sole()->attempts)->toBe(0)
        // The second run's lock is left alone.
        ->and(Cache::lock('mail-centre:sync-folder:'.$inbox->id, 10)->get())->toBeFalse();
});

it('VERIFY-4 R4-04 never moves a folder backwards past the place another run has already reached', function (): void {
    $mailbox = testMailbox();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('enquiry'));
    app(MailboxSync::class)->run($mailbox);
    $inbox = $mailbox->folders()->where('path', 'INBOX')->sole();
    FakeMailServer::deliver($mailbox->address, 'INBOX', eml('guest-reply'));
    $ahead = $inbox->last_uid + 50;
    // Between this run's listing and its write, the folder's place in the database has moved further on.
    FakeMailServer::onEachFetch(fn () => DB::table('mail_folders')->where('id', $inbox->id)->update(['last_uid' => $ahead]));

    app(MailboxSync::class)->run($mailbox->fresh(), only: MailFolderRole::Inbox);

    expect($inbox->fresh()->last_uid)->toBe($ahead)
        ->and(MailMessage::query()->count())->toBe(2);
});
