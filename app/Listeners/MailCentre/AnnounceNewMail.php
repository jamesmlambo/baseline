<?php

declare(strict_types=1);

namespace App\Listeners\MailCentre;

use App\Events\MailCentre\MailboxUpdated;
use App\Events\MailCentre\NewMailSaved;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * MAIL-05: after a sync saved new mail, pushes a "new mail" signal to open Email Centre pages. Only when Reverb
 * is the broadcaster; if Reverb is down, the mail is still saved and pages pick it up on their 30-second refresh.
 */
final class AnnounceNewMail
{
    public function handle(NewMailSaved $event): void
    {
        if (config('broadcasting.default') !== 'reverb') {
            return;
        }

        try {
            broadcast(new MailboxUpdated($event->mailboxId, $event->newMessages));
        } catch (Throwable $exception) {
            Log::warning('Email Centre: new mail could not be announced to open pages', ['mailbox_id' => $event->mailboxId, 'reason' => $exception->getMessage()]);
        }
    }
}
