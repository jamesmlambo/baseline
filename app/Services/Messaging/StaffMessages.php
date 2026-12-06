<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Models\StaffMessage;
use App\Models\User;
use App\Notifications\StaffAlert;
use App\Policies\StaffMessagePolicy;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * MSG-07: private one-to-one messages between staff logins. Sending tells the recipient by email that they
 * have a message (never what it says), only when it is the first unread one from that person. Up to five
 * PDF or image attachments (10 MB each) can go with a message; any other kind of file is refused.
 */
class StaffMessages
{
    public const MAX_LENGTH = 2000;

    /**
     * @param  list<UploadedFile>  $attachments
     */
    /**
     * How a person is shown in the message list: their job title, or else their roles.
     */
    public static function roleLabel(User $user): string
    {
        $title = $user->employee?->job_title;

        return filled($title) ? (string) $title : $user->roles->map(fn ($role): string => str_replace('_', ' ', ucfirst((string) $role->name)))->implode(', ');
    }

    public function send(User $from, User $to, string $body, array $attachments = []): StaffMessage
    {
        if (! StaffMessagePolicy::canMessage($from)) {
            throw new AuthorizationException('Your login cannot send messages.');
        }

        if (! StaffMessagePolicy::canMessage($to)) {
            throw new InvalidArgumentException('That person cannot receive messages.');
        }

        if ($from->is($to)) {
            throw new InvalidArgumentException('Choose someone else to message.');
        }

        $body = trim($body);

        if ($body === '' && $attachments === []) {
            throw new InvalidArgumentException('Write a message or attach a file first.');
        }

        $this->checkAttachments($attachments);

        if (mb_strlen($body) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Keep the message under '.self::MAX_LENGTH.' characters.');
        }

        $alreadyWaiting = StaffMessage::query()->where('sender_id', $from->id)->where('recipient_id', $to->id)->whereNull('read_at')->exists();

        $message = DB::transaction(function () use ($from, $to, $body, $attachments): StaffMessage {
            $message = StaffMessage::query()->create(['sender_id' => $from->id, 'recipient_id' => $to->id, 'body' => $body]);

            foreach ($attachments as $file) {
                $message->addMedia($file)
                    ->usingName(Str::limit(pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME), 100, ''))
                    ->usingFileName(Str::random(32).'.'.strtolower($file->guessExtension() ?? 'bin'))
                    ->toMediaCollection('attachments');
            }

            return $message;
        });

        activity('messaging')->causedBy($from)->performedOn($message)->event('staff_message_sent')
            ->withProperties(['recipient_id' => $to->id, 'attachments' => count($attachments)])
            ->log("Message sent to {$to->name}");

        if (! $alreadyWaiting) {
            $to->notify(new StaffAlert('New message from '.$from->name, 'You have a new private message. Open Messages to read it.', url('/staff/messages')));
        }

        return $message;
    }

    /**
     * MSG-07: the sender deletes their message for both people. The text is emptied and the files are removed, so
     * nothing of it can be read any more; the chat shows "Message deleted" in its place. The activity log keeps only
     * that a message was deleted, never what it said.
     */
    public function delete(User $by, StaffMessage $message): StaffMessage
    {
        if (! $by->can('delete', $message)) {
            throw new AuthorizationException($message->isRemoved() ? 'That message is already deleted.' : 'You can only delete messages you sent.');
        }

        DB::transaction(function () use ($message): void {
            $message->clearMediaCollection('attachments');
            $message->forceFill(['body' => '', 'removed_at' => now()])->save();
        });

        activity('messaging')->causedBy($by)->performedOn($message)->event('staff_message_deleted')
            ->withProperties(['recipient_id' => $message->recipient_id])
            ->log('Message deleted');

        return $message;
    }

    /**
     * PDF and pictures only, checked from the file's content (not its name), at most five of 10 MB each.
     *
     * @param  list<UploadedFile>  $attachments
     */
    private function checkAttachments(array $attachments): void
    {
        if (count($attachments) > StaffMessage::MAX_ATTACHMENTS) {
            throw new InvalidArgumentException('Attach at most '.StaffMessage::MAX_ATTACHMENTS.' files to one message.');
        }

        foreach ($attachments as $file) {
            if (! in_array($file->getMimeType(), StaffMessage::ATTACHMENT_TYPES, true)) {
                throw new InvalidArgumentException("\"{$file->getClientOriginalName()}\" cannot be sent: only PDF files and pictures (JPG, PNG, WebP, GIF) can be attached.");
            }

            if ($file->getSize() > StaffMessage::MAX_ATTACHMENT_KB * 1024) {
                throw new InvalidArgumentException("\"{$file->getClientOriginalName()}\" is too big: attachments can be up to 10 MB.");
            }
        }
    }

    /**
     * The people this person has messages with, newest conversation first.
     *
     * @return Collection<int, array{person: User, last: StaffMessage, unread: int}>
     */
    public function conversationsFor(User $user): Collection
    {
        $messages = StaffMessage::query()->involving($user->id)->latest('id')->with(['sender.roles', 'sender.employee', 'recipient.roles', 'recipient.employee', 'media'])->get();

        return $messages
            ->groupBy(fn (StaffMessage $message): int => $message->sender_id === $user->id ? $message->recipient_id : $message->sender_id)
            ->map(fn (Collection $thread): array => [
                'person' => $thread->first()->sender_id === $user->id ? $thread->first()->recipient : $thread->first()->sender,
                'last' => $thread->first(),
                'unread' => $thread->where('recipient_id', $user->id)->whereNull('read_at')->whereNull('removed_at')->count(),
            ])
            ->values();
    }

    /**
     * The messages between two people, oldest first (the latest $limit).
     *
     * @return Collection<int, StaffMessage>
     */
    public function thread(User $user, User $other, int $limit = 200): Collection
    {
        return StaffMessage::query()->between($user->id, $other->id)->with('media')->latest('id')->limit($limit)->get()->reverse()->values();
    }

    /**
     * Mark what the other person sent as read, when this person opens the conversation.
     */
    public function markRead(User $reader, User $other): int
    {
        return StaffMessage::query()->where('sender_id', $other->id)->where('recipient_id', $reader->id)->whereNull('read_at')
            ->update(['read_at' => now()]);
    }

    public function unreadCount(User $user): int
    {
        return StaffMessage::query()->where('recipient_id', $user->id)->whereNull('read_at')->whereNull('removed_at')->count();
    }

    /**
     * Everyone this person can message, by name.
     *
     * @return Collection<int, User>
     */
    public function people(User $user): Collection
    {
        return User::query()
            ->where('is_active', true)
            ->whereKeyNot($user->id)
            ->whereHas('roles')
            ->with(['roles', 'employee'])
            ->orderBy('name')
            ->get();
    }
}
