<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\MailFolderRole;
use App\Models\Mailbox;
use App\Models\MailConversation;
use App\Models\MailFolder;
use App\Models\MailMessage;
use App\Models\User;
use App\Services\MailCentre\Server\MailServer;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * MAIL-02: read/unread, star, delete (to Trash), archive (out of the Inbox), not spam and restore. The change
 * shows in the Email Centre at once and reaches the mail server on the next check (every 2 minutes or Check
 * now), so a slow or unreachable server never holds staff up and nothing is lost. Nothing is deleted for good.
 */
final class MailboxChanges
{
    public function markRead(MailConversation $conversation, bool $read): int
    {
        $changed = 0;

        foreach ($conversation->messages()->where('is_read', ! $read)->get() as $message) {
            $message->forceFill(['is_read' => $read, 'pending_flags' => [...($message->pending_flags ?? []), 'seen' => $read]])->save();
            $changed++;
        }

        return $changed;
    }

    public function star(MailMessage $message, bool $starred): void
    {
        $message->forceFill(['is_starred' => $starred, 'pending_flags' => [...($message->pending_flags ?? []), 'flagged' => $starred]])->save();
    }

    /**
     * Moves a conversation: to Trash (everything not in Trash), to Archive (what is in the Inbox), or back to the
     * Inbox (what is in Trash, Spam or Archive and was received).
     */
    public function move(MailConversation $conversation, MailFolderRole $to, User $by): int
    {
        $from = match ($to) {
            MailFolderRole::Trash => [MailFolderRole::Inbox, MailFolderRole::Sent, MailFolderRole::Drafts, MailFolderRole::Spam, MailFolderRole::Archive],
            MailFolderRole::Archive => [MailFolderRole::Inbox],
            MailFolderRole::Inbox => [MailFolderRole::Trash, MailFolderRole::Spam, MailFolderRole::Archive],
            default => [],
        };

        $messages = $conversation->messages()->whereIn('location', $from)
            ->when($to === MailFolderRole::Inbox, fn ($query) => $query->where('is_outgoing', false))
            ->get();

        foreach ($messages as $message) {
            $message->forceFill(['location' => $to, 'pending_move' => $to])->save();
        }

        if ($messages->isNotEmpty()) {
            activity('email_centre')->performedOn($conversation)->causedBy($by)
                ->withProperties(['to' => $to->value, 'messages' => $messages->count()])
                ->event('conversation_moved')->log('Conversation moved to '.$to->label());
        }

        return $messages->count();
    }

    /**
     * Sends waiting changes to the server. A change that fails stays waiting for the next check.
     */
    public function push(Mailbox $mailbox, MailServer $server): int
    {
        $folders = $mailbox->folders()->get()->keyBy('id');
        $pushed = 0;

        $waiting = MailMessage::query()->where('mailbox_id', $mailbox->id)
            ->where(fn ($query) => $query->whereNotNull('pending_flags')->orWhereNotNull('pending_move'))
            ->orderBy('id')->limit(500)->get();

        foreach ($waiting as $message) {
            /** @var MailFolder|null $folder */
            $folder = $folders->get($message->mail_folder_id);

            if ($folder === null || $message->uid === null) {
                // Not on the server yet (e.g. just sent): try again once the next check has found it.
                continue;
            }

            try {
                $this->pushFlags($message, $folder, $server);
                $this->pushMove($message, $folder, $folders->firstWhere('role', $message->pending_move), $server);
                $pushed++;
            } catch (Throwable $exception) {
                Log::warning('Email Centre: a change could not reach the mail server yet', ['message_id' => $message->id, 'reason' => $exception->getMessage()]);
            }
        }

        return $pushed;
    }

    private function pushFlags(MailMessage $message, MailFolder $folder, MailServer $server): void
    {
        $flags = $message->pending_flags ?? [];

        if ($flags === []) {
            return;
        }

        $add = [];
        $remove = [];

        foreach (['seen' => '\\Seen', 'flagged' => '\\Flagged'] as $key => $flag) {
            if (array_key_exists($key, $flags)) {
                $flags[$key] ? $add[] = $flag : $remove[] = $flag;
            }
        }

        $server->setFlags($folder->path, (int) $message->uid, $add, $remove);
        $message->forceFill(['pending_flags' => null])->save();
    }

    private function pushMove(MailMessage $message, MailFolder $folder, ?MailFolder $target, MailServer $server): void
    {
        if ($message->pending_move === null) {
            return;
        }

        if ($target === null || $target->id === $folder->id) {
            $message->forceFill(['pending_move' => null])->save();

            return;
        }

        $newUid = $server->move($folder->path, (int) $message->uid, $target->path);
        $message->forceFill(['mail_folder_id' => $target->id, 'uid' => $newUid, 'pending_move' => null])->save();
    }
}
