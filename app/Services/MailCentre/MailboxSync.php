<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\MailFolderRole;
use App\Events\MailCentre\NewMailSaved;
use App\Models\Mailbox;
use App\Models\MailFolder;
use App\Models\MailHeldMessage;
use App\Models\MailSyncRun;
use App\Services\MailCentre\Server\MailServer;
use App\Services\MailCentre\Server\MailServerFactory;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\Lock as OwnedLock;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * MAIL-01: brings new mail in. One connection per run; for each folder only messages above the last UID saved
 * (the first run imports the last N days). A new UIDVALIDITY means the server renumbered the folder, so it is
 * read again and already-saved messages are recognised by their Message-ID. Each folder is locked while it is
 * read, so the scheduled sync and instant delivery never save the same message twice. Failures back off
 * (2, 4, 8 … minutes) and every run is logged in mail_sync_runs.
 */
class MailboxSync
{
    public const TRIGGER_SCHEDULE = 'schedule';

    public const TRIGGER_MANUAL = 'manual';

    public const TRIGGER_INSTANT = 'instant';

    public function __construct(
        private readonly MailServerFactory $servers,
        private readonly FolderDiscovery $discovery,
        private readonly MessageStore $store,
        private readonly MailboxChanges $changes,
    ) {}

    /**
     * Mailboxes whose turn it is (active and not backing off after errors).
     *
     * @return list<Mailbox>
     */
    public function due(): array
    {
        return Mailbox::query()->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('next_sync_at')->orWhere('next_sync_at', '<=', now()))
            ->get()->all();
    }

    public function run(Mailbox $mailbox, string $trigger = self::TRIGGER_SCHEDULE, ?MailFolderRole $only = null, ?MailServer $server = null): MailSyncRun
    {
        $run = $mailbox->syncRuns()->create(['trigger' => $trigger, 'status' => 'running', 'started_at' => now()]);
        $mailbox->forceFill(['last_sync_attempt_at' => now()])->save();

        $ownConnection = $server === null;
        $server ??= $this->servers->for($mailbox);
        $saved = 0;

        try {
            if ($ownConnection) {
                $server->connect();
            }

            $this->discovery->discover($mailbox, $server);

            // MAIL-02: read/unread, stars and moves made in the Email Centre go to the server first.
            $this->changes->push($mailbox, $server);

            foreach (FolderDiscovery::syncedFolders($mailbox, $only) as $folder) {
                $saved += $this->syncFolder($mailbox, $folder, $server);
            }

            $mailbox->forceFill(['last_synced_at' => now(), 'sync_failures' => 0, 'next_sync_at' => null, 'last_sync_error' => null])->save();
            $run->forceFill(['status' => 'ok', 'new_messages' => $saved, 'finished_at' => now()])->save();
        } catch (Throwable $exception) {
            $failures = $mailbox->sync_failures + 1;
            $reason = mb_substr(trim($exception->getMessage()) ?: class_basename($exception), 0, 500);

            $mailbox->forceFill([
                'sync_failures' => $failures,
                'next_sync_at' => now()->addMinutes(min(2 ** $failures, (int) config('mail_centre.max_backoff_minutes', 60))),
                'last_sync_error' => $reason,
            ])->save();
            $run->forceFill(['status' => 'failed', 'new_messages' => $saved, 'error' => $reason, 'finished_at' => now()])->save();

            Log::warning('Email Centre sync failed', ['mailbox_id' => $mailbox->id, 'trigger' => $trigger, 'failures' => $failures, 'reason' => $reason]);
        } finally {
            if ($ownConnection) {
                $server->disconnect();
            }
        }

        if ($saved > 0) {
            NewMailSaved::dispatch($mailbox->id, $saved);
        }

        return $run;
    }

    /** How many runs ask again for a listed message the server did not hand over, before moving past it. */
    public const MISSING_MESSAGE_TRIES = 3;

    private function mayStillArrive(MailFolder $folder, int $uid): bool
    {
        $key = $this->missingKey($folder, $uid);
        Cache::add($key, 0, now()->addDay());

        if (Cache::increment($key) < self::MISSING_MESSAGE_TRIES) {
            return true;
        }

        // Moved past for now, but kept on record: later runs ask for it again and staff can see it is waiting.
        Cache::forget($key);
        $this->hold($folder, $uid, MailHeldMessage::NOT_HANDED_OVER, null);
        Log::warning('Email Centre passed over an email the server listed but would not hand over', [
            'mailbox_id' => $folder->mailbox_id,
            'folder_id' => $folder->id,
            'uid_validity' => $folder->uid_validity,
            'uid' => $uid,
            'tries' => self::MISSING_MESSAGE_TRIES,
        ]);

        return false;
    }

    /** How many later runs ask again for an email that was moved past, and how many of them one run asks for. */
    public const HELD_MESSAGE_TRIES = 40;

    private const HELD_PER_RUN = 5;

    private function hold(MailFolder $folder, int $uid, string $reason, ?int $bytes): void
    {
        MailHeldMessage::query()->updateOrCreate(
            ['mailbox_id' => $folder->mailbox_id, 'mail_folder_id' => $folder->id, 'uid_validity' => (int) $folder->uid_validity, 'uid' => $uid],
            ['reason' => $reason, 'size_bytes' => $bytes, 'resolved_at' => null],
        );
    }

    /**
     * Asks again for emails this folder moved past earlier. One that now arrives is saved like any other email.
     * One the server has renumbered away, or that never arrives, stays on record for staff to look up.
     */
    /**
     * The emails moved past earlier that this run may ask for again. Read before any new mail is, so an email this
     * very run moves past is not asked for twice in one run.
     *
     * @return Collection<int, MailHeldMessage>
     */
    private function heldToRetry(MailFolder $folder): Collection
    {
        return MailHeldMessage::query()->waiting()
            ->where('mail_folder_id', $folder->id)->where('uid_validity', (int) $folder->uid_validity)
            ->where('reason', MailHeldMessage::NOT_HANDED_OVER)->where('attempts', '<', self::HELD_MESSAGE_TRIES)
            ->orderBy('last_tried_at')->limit(self::HELD_PER_RUN)->get();
    }

    /**
     * @param  Collection<int, MailHeldMessage>  $held
     */
    private function retryHeld(Mailbox $mailbox, MailFolder $folder, MailServer $server, float $stopAt, float $lockUntil, Lock $lock, Collection $held): int
    {
        $saved = 0;
        $asked = 0;

        foreach ($held as $entry) {
            // R4-04: none is asked for once its share of the folder's time is used up, the first included.
            if ($this->clock() >= $stopAt) {
                break;
            }

            $asked++;
            $remote = $server->fetch($folder->path, $entry->uid);

            // The answer took so long that the folder's lock may have run out, or another run has it: nothing more is written.
            $this->stillHoldingOrStop($lock, $lockUntil);

            $entry->forceFill(['attempts' => $entry->attempts + 1, 'last_tried_at' => now()]);

            if ($remote !== null) {
                if ($this->store->save($mailbox, $folder, $folder->role, $entry->uid, $remote->raw, $remote->flags) !== null) {
                    $saved++;
                }

                $remote->tooLarge
                    ? $entry->forceFill(['reason' => MailHeldMessage::TOO_LARGE, 'size_bytes' => $remote->bytes])
                    : $entry->forceFill(['resolved_at' => now()]);
            }

            $this->whileStillHolding($folder, $lock, $lockUntil, function () use ($entry): void {
                $entry->save();
            });
        }

        return $saved;
    }

    /**
     * The count belongs to one numbering of the folder: when the server renumbers it, an old count is not inherited.
     */
    private function missingKey(MailFolder $folder, int $uid): string
    {
        return "mail-centre:missing:{$folder->id}:{$folder->uid_validity}:{$uid}";
    }

    /**
     * Longest one question to the mail server may take before its connection gives up, and how many of them the
     * slowest step (listing the folder, or asking for one email) is made of.
     */
    public const SERVER_ANSWER_SECONDS = 30;

    private const ANSWERS_PER_STEP = 3;

    /** How long before its lock runs out a folder stops writing. */
    private const LOCK_MARGIN_SECONDS = 5;

    /**
     * R4-04: seconds on a clock that only ever counts forward, so a correction of the server's date and time can
     * neither stretch nor cut short a folder's time. Where a test has taken hold of the application's clock, that
     * clock is used, so a slow mail server can be acted out.
     */
    private function clock(): float
    {
        return Carbon::hasTestNow()
            ? (float) Carbon::now()->getPreciseTimestamp(6) / 1_000_000
            : hrtime(true) / 1_000_000_000;
    }

    /**
     * R4-04: everything a run writes about a folder goes through here. The folder's row is locked in the database
     * for the moment of writing, and inside that the run checks that the folder is still its own to read: its time
     * has not run out and nobody else has taken the lock since. Two runs can therefore never write about one
     * folder at the same moment, and a run that lost its turn while it was busy writes nothing more.
     *
     * @param  Closure(MailFolder): void  $write  given the folder as the database holds it right now
     */
    private function whileStillHolding(MailFolder $folder, Lock $lock, float $lockUntil, Closure $write): void
    {
        DB::transaction(function () use ($folder, $lock, $lockUntil, $write): void {
            $current = MailFolder::query()->lockForUpdate()->find($folder->id);

            if ($current === null || $this->clock() >= $lockUntil || ! $this->holds($lock)) {
                throw new FolderLockLapsed;
            }

            $write($current);
        });
    }

    /**
     * Whether the folder's lock is still this run's own. A kind of lock that cannot say who holds it counts as
     * not held, so nothing is written on a guess.
     */
    private function holds(Lock $lock): bool
    {
        return $lock instanceof OwnedLock && $lock->isOwnedByCurrentProcess();
    }

    private function stillHoldingOrStop(Lock $lock, float $lockUntil): void
    {
        if ($this->clock() >= $lockUntil || ! $this->holds($lock)) {
            throw new FolderLockLapsed;
        }
    }

    /** Whose turn it is to go first in this folder: emails moved past earlier, or new mail. It swaps every run. */
    private function heldGoFirst(MailFolder $folder): bool
    {
        $key = 'mail-centre:held-first:'.$folder->id;
        $heldFirst = (bool) Cache::get($key, true);
        Cache::put($key, ! $heldFirst, now()->addDay());

        return $heldFirst;
    }

    /**
     * How long a folder's lock lasts: its reading time, plus the slowest step that may already have begun when
     * that time ran out, plus the margin.
     */
    public static function lockSeconds(int $folderSeconds): int
    {
        return $folderSeconds + self::SERVER_ANSWER_SECONDS * self::ANSWERS_PER_STEP + self::LOCK_MARGIN_SECONDS + 15;
    }

    private function syncFolder(Mailbox $mailbox, MailFolder $folder, MailServer $server): int
    {
        $seconds = max(0, (int) config('mail_centre.folder_seconds', 40));
        $lockSeconds = self::lockSeconds($seconds);
        $lock = Cache::lock('mail-centre:sync-folder:'.$folder->id, $lockSeconds);

        if (! $lock->get()) {
            // Another run is reading this folder right now.
            return 0;
        }

        // One time limit for everything done under the lock: listing the folder, asking again for held emails
        // and reading new ones. And one moment after which nothing is written, because the lock may be gone.
        $started = $this->clock();
        $stopAt = $started + $seconds;
        $lockUntil = $started + $lockSeconds - self::LOCK_MARGIN_SECONDS;
        $saved = 0;

        try {
            $folder->refresh();
            $validity = $server->uidValidity($folder->path);

            if ($folder->uid_validity !== null && $folder->uid_validity !== $validity) {
                $folder->last_uid = 0;
            }

            $folder->uid_validity = $validity;

            $uids = $folder->last_uid === 0
                ? $server->uidsSince($folder->path, CarbonImmutable::now('Africa/Johannesburg')->subDays(max(1, $mailbox->import_days)))
                : $server->uidsAfter($folder->path, $folder->last_uid);

            sort($uids);

            $this->stillHoldingOrStop($lock, $lockUntil);

            // R4-04: the folder's time is checked before every question to the server, the first ones included.
            // Whichever of the two goes first gets at most half of the time, and they swap every run, so a slow
            // server cannot starve either the emails moved past earlier or the new mail.
            $half = $started + $seconds / 2;
            $heldFirst = $this->heldGoFirst($folder);
            $held = $this->heldToRetry($folder);

            if ($this->clock() >= $stopAt) {
                Log::warning('Email Centre had no time left for a folder after listing it', [
                    'mailbox_id' => $folder->mailbox_id,
                    'folder_id' => $folder->id,
                    'seconds' => round($this->clock() - $started, 1),
                ]);
            }

            if ($heldFirst) {
                $saved = $this->retryHeld($mailbox, $folder, $server, $half, $lockUntil, $lock, $held);
            }

            $newUntil = $heldFirst ? $stopAt : $half;

            foreach (array_slice($uids, 0, max(1, (int) config('mail_centre.batch_size', 200))) as $uid) {
                if ($this->clock() >= $newUntil) {
                    break;
                }

                $remote = $server->fetch($folder->path, $uid);

                // The answer took so long that the lock may have run out and another run may have started on
                // this folder: nothing more is written here. The email is read again on the next run.
                $this->stillHoldingOrStop($lock, $lockUntil);

                // The server listed this message a moment ago but did not hand it over. It may have been deleted,
                // or the server may just not be ready: the next runs ask again before it is passed over for good.
                if ($remote === null && $this->mayStillArrive($folder, $uid)) {
                    break;
                }

                if ($remote !== null) {
                    Cache::forget($this->missingKey($folder, $uid));
                }

                // Its notice is shown to staff; where it really sits and how large it is stays on record.
                if ($remote?->tooLarge) {
                    $this->hold($folder, $uid, MailHeldMessage::TOO_LARGE, $remote->bytes);
                }

                if ($remote !== null && $this->store->save($mailbox, $folder, $folder->role, $uid, $remote->raw, $remote->flags) !== null) {
                    $saved++;
                }

                // The place reached is written against what the database holds now, never an older copy, so it
                // can only move forward.
                $this->whileStillHolding($folder, $lock, $lockUntil, function (MailFolder $current) use ($folder, $validity, $uid): void {
                    $reached = $current->uid_validity === $validity ? (int) $current->last_uid : 0;
                    $current->forceFill(['uid_validity' => $validity, 'last_uid' => max($reached, $uid)])->save();
                    $folder->last_uid = $current->last_uid;
                });
            }

            if (! $heldFirst) {
                $saved += $this->retryHeld($mailbox, $folder, $server, $stopAt, $lockUntil, $lock, $held);
            }

            $this->whileStillHolding($folder, $lock, $lockUntil, function (MailFolder $current) use ($folder, $validity): void {
                // A folder the server renumbered is recorded as such even when nothing in it was read this time.
                $current->forceFill(['last_synced_at' => now()] + ($current->uid_validity === $validity ? [] : ['uid_validity' => $validity, 'last_uid' => $folder->last_uid]))->save();
            });

            return $saved;
        } catch (FolderLockLapsed) {
            Log::warning('Email Centre stopped reading a folder because the mail server answered too slowly', [
                'mailbox_id' => $folder->mailbox_id,
                'folder_id' => $folder->id,
                'seconds' => round($this->clock() - $started, 1),
            ]);

            return $saved;
        } finally {
            // Released only if it is still this run's lock; one that ran out and was taken by another run is left alone.
            $lock->release();
        }
    }
}
