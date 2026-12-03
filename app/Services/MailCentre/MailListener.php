<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\MailFolderRole;
use App\Models\Mailbox;
use App\Services\MailCentre\Server\MailServerFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * MAIL-05: instant delivery. Keeps an IMAP IDLE connection open on the Inbox; when the server says new mail has
 * arrived, the Inbox is checked at once (on its own connection) and open pages are told through Reverb. The
 * 2-minute scheduled check stays as the safety net. Lost connections are retried, waiting longer each time
 * (up to 5 minutes). Runs as one long process per mailbox (`php artisan mail:listen`).
 */
final class MailListener
{
    /** IMAP servers drop an idle connection after about 30 minutes; it is renewed before that. */
    public const IDLE_SECONDS = 25 * 60;

    public function __construct(private readonly MailServerFactory $servers, private readonly MailboxSync $sync) {}

    /**
     * @param  callable(): bool  $shouldStop
     * @param  (callable(string): void)|null  $say
     */
    public function listen(Mailbox $mailbox, callable $shouldStop, ?callable $say = null): void
    {
        $say ??= fn (string $line) => null;
        $failures = 0;

        while (! $shouldStop()) {
            $mailbox->refresh();

            if (! $mailbox->is_active) {
                $say("{$mailbox->address} is switched off; waiting.");
                Sleep::for(60)->seconds();

                continue;
            }

            $server = $this->servers->for($mailbox);

            try {
                $server->connect();

                if (! $server->supportsIdle()) {
                    $say("{$mailbox->address}: the server does not support instant delivery (IDLE); the 2-minute check continues.");
                    $server->disconnect();

                    return;
                }

                // Catch up on anything that arrived while not listening.
                $this->checkInbox($mailbox, $say);
                $failures = 0;

                $server->idle('INBOX', fn () => $this->checkInbox($mailbox, $say), self::IDLE_SECONDS, $shouldStop);
            } catch (Throwable $exception) {
                $failures++;
                $wait = min(300, 5 * 2 ** min($failures, 6));
                Log::warning('Email Centre: instant delivery lost its connection', ['mailbox_id' => $mailbox->id, 'failures' => $failures, 'reason' => $exception->getMessage()]);
                $say("{$mailbox->address}: connection lost ({$exception->getMessage()}); trying again in {$wait} s.");
                Sleep::for($wait)->seconds();
            } finally {
                try {
                    $server->disconnect();
                } catch (Throwable) {
                }
            }
        }
    }

    /**
     * @param  callable(string): void  $say
     */
    private function checkInbox(Mailbox $mailbox, callable $say): void
    {
        $run = $this->sync->run($mailbox->fresh(), MailboxSync::TRIGGER_INSTANT, MailFolderRole::Inbox);

        if ($run->new_messages > 0 || $run->status !== 'ok') {
            $say("{$mailbox->address}: {$run->status}, {$run->new_messages} new");
        }
    }
}
