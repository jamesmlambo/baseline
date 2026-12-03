<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\ConversationStatus;
use App\Models\MailConversation;
use App\Models\MailNote;
use App\Models\Task;
use App\Models\User;
use App\Services\Housekeeping\TaskManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

/**
 * MAIL-04: sharing the inbox. Who handles a conversation, its status, internal notes, tasks made from an email,
 * a warning when someone else is writing a reply, and the conversation's history (activity log).
 */
final class Teamwork
{
    /** How long "is writing a reply" lasts without a sign of life from the write window. */
    public const REPLYING_SECONDS = 90;

    public function __construct(private readonly TaskManager $tasks) {}

    public function assign(MailConversation $conversation, ?User $assignee, User $by): void
    {
        if ($assignee !== null && ! MailboxAccess::canOpen($assignee, $conversation->mailbox)) {
            throw new InvalidArgumentException($assignee->name.' may not open this mailbox.');
        }

        $conversation->forceFill(['assigned_to' => $assignee?->id])->save();

        activity('email_centre')->performedOn($conversation)->causedBy($by)
            ->withProperties(['assigned_to' => $assignee?->id])
            ->event('conversation_assigned')
            ->log($assignee !== null ? 'Given to '.$assignee->name : 'No longer given to anyone');
    }

    public function setStatus(MailConversation $conversation, ?ConversationStatus $status, User $by): void
    {
        if ($conversation->status === $status) {
            return;
        }

        $conversation->forceFill(['status' => $status, 'status_changed_at' => now()])->save();

        activity('email_centre')->performedOn($conversation)->causedBy($by)
            ->withProperties(['status' => $status?->value])
            ->event('conversation_status')
            ->log('Marked '.($status?->label() ?? 'Open'));
    }

    public function addNote(MailConversation $conversation, string $body, User $by): MailNote
    {
        $body = trim($body);

        if ($body === '') {
            throw new InvalidArgumentException('Write a note first.');
        }

        $note = $conversation->notes()->create(['user_id' => $by->id, 'body' => mb_substr($body, 0, 5000)]);

        activity('email_centre')->performedOn($conversation)->causedBy($by)->event('note_added')->log('Note added');

        return $note;
    }

    /**
     * A task (e.g. "Prepare a birthday cake") made from the email, with a link back to the conversation.
     *
     * @param  array<string, mixed>  $data  task fields as in TaskManager::create
     */
    public function createTask(MailConversation $conversation, array $data, User $by): Task
    {
        $task = $this->tasks->create($data, $by, Task::SOURCE_EMAIL, $conversation->id);

        activity('email_centre')->performedOn($conversation)->causedBy($by)
            ->withProperties(['task_id' => $task->id])->event('task_created')->log('Task created: '.$task->title);

        return $task;
    }

    /**
     * Marks the user as writing a reply (kept alive while the write window is open).
     */
    public function startReplying(MailConversation $conversation, User $user): void
    {
        $writers = $this->writers($conversation);
        $writers[$user->id] = ['name' => $user->name, 'until' => now()->addSeconds(self::REPLYING_SECONDS)->getTimestamp()];
        Cache::put($this->key($conversation), $writers, self::REPLYING_SECONDS * 2);
    }

    public function stopReplying(MailConversation $conversation, User $user): void
    {
        $writers = $this->writers($conversation);
        unset($writers[$user->id]);
        Cache::put($this->key($conversation), $writers, self::REPLYING_SECONDS * 2);
    }

    /**
     * Names of other people writing a reply right now.
     *
     * @return list<string>
     */
    public function othersReplying(MailConversation $conversation, User $user): array
    {
        return collect($this->writers($conversation))
            ->reject(fn (array $writer, int $id): bool => $id === $user->id)
            ->pluck('name')->values()->all();
    }

    /**
     * Notes and history, newest last.
     *
     * @return Collection<int, array{at: CarbonImmutable, by: ?string, text: string, note: bool}>
     */
    public function timeline(MailConversation $conversation): Collection
    {
        $notes = $conversation->notes()->with('user:id,name')->get()->map(fn (MailNote $note): array => [
            'at' => CarbonImmutable::parse($note->created_at), 'by' => $note->user?->name, 'text' => (string) $note->body, 'note' => true,
        ]);

        $history = Activity::query()->where('subject_type', $conversation->getMorphClass())->where('subject_id', $conversation->id)
            ->where('event', '!=', 'note_added')->with('causer')->latest('id')->limit(50)->get()
            ->map(fn (Activity $activity): array => [
                'at' => CarbonImmutable::parse($activity->created_at), 'by' => $activity->causer?->name, 'text' => (string) $activity->description, 'note' => false,
            ]);

        return $notes->concat($history)->sortBy('at')->values();
    }

    /**
     * @return array<int, array{name: string, until: int}>
     */
    private function writers(MailConversation $conversation): array
    {
        $now = now()->getTimestamp();

        return array_filter((array) Cache::get($this->key($conversation), []), fn (array $writer): bool => $writer['until'] > $now);
    }

    private function key(MailConversation $conversation): string
    {
        return 'mail-centre:replying:'.$conversation->id;
    }
}
