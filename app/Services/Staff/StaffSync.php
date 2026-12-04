<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Exceptions\StaffSyncRefused;
use App\Models\StaffMessage;
use App\Models\StaffSyncRemoval;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * MP-05: delta sync for the staff apps. An app keeps a copy of its lists and asks only for what changed since its
 * last sync (`?since=`, the `next_since` it was given). Changed records are matched with `>=` so nothing that shares
 * the exact time is missed; apps merge by id, so a repeat is harmless. Records that left the person's list come back
 * as removals (tombstones). A `since` older than the tombstones are kept means the app must reload in full.
 */
final class StaffSync
{
    public const PAGE = 500;

    /**
     * Note a task leaving its previous person's list, and clear an old removal for the person it now belongs to.
     */
    public function taskSaved(Task $task): void
    {
        if ($task->wasChanged('assigned_to') && $task->getOriginal('assigned_to') !== null) {
            $this->remove((int) $task->getOriginal('assigned_to'), 'task', $task->id);
        }

        if ($task->assigned_to !== null && ($task->wasRecentlyCreated || $task->wasChanged('assigned_to'))) {
            StaffSyncRemoval::query()->where(['user_id' => $task->assigned_to, 'kind' => 'task', 'record_id' => $task->id])->delete();
        }
    }

    public function taskDeleted(Task $task): void
    {
        if ($task->assigned_to !== null) {
            $this->remove((int) $task->assigned_to, 'task', $task->id);
        }
    }

    /**
     * The person's tasks changed since the given time, and the ids of tasks that left their list.
     *
     * @return array{tasks: Collection<int, Task>, removed: list<int>, next_since: string, more: bool}
     */
    public function tasksSince(User $user, CarbonImmutable $since): array
    {
        $since = $this->ensureRecent($since);
        $serverTime = CarbonImmutable::now();

        $tasks = Task::query()->where('assigned_to', $user->id)->where('updated_at', '>=', $since)
            ->with(['room', 'asset'])->orderBy('updated_at')->orderBy('id')->limit(self::PAGE + 1)->get();

        $more = $tasks->count() > self::PAGE;
        $tasks = $more ? $tasks->take(self::PAGE)->values() : $tasks;

        $removed = StaffSyncRemoval::query()->where(['user_id' => $user->id, 'kind' => 'task'])->where('removed_at', '>=', $since)
            ->orderBy('removed_at')->pluck('record_id')->map(fn ($id): int => (int) $id)->unique()->values()->all();

        return [
            'tasks' => $tasks,
            'removed' => $removed,
            'next_since' => self::stamp($more ? CarbonImmutable::parse($tasks->last()->updated_at) : $serverTime),
            'more' => $more,
        ];
    }

    /**
     * Messages in a conversation that are new or changed (for example read) since the given time.
     *
     * @return array{messages: Collection<int, StaffMessage>, next_since: string, more: bool}
     */
    public function messagesSince(User $user, User $other, CarbonImmutable $since): array
    {
        $since = $this->ensureRecent($since);
        $serverTime = CarbonImmutable::now();

        $messages = StaffMessage::query()->between($user->id, $other->id)->where('updated_at', '>=', $since)
            ->with('media')->orderBy('updated_at')->orderBy('id')->limit(self::PAGE + 1)->get();

        $more = $messages->count() > self::PAGE;
        $messages = $more ? $messages->take(self::PAGE)->values() : $messages;

        return [
            'messages' => $messages,
            'next_since' => self::stamp($more ? CarbonImmutable::parse($messages->last()->updated_at) : $serverTime),
            'more' => $more,
        ];
    }

    /**
     * A record's version for conflict checks (If-Match): its last change time to the microsecond.
     */
    public static function version(Model $record): string
    {
        $updatedAt = $record->getAttribute('updated_at');

        return $updatedAt === null ? '0' : CarbonImmutable::parse($updatedAt)->format('Uu');
    }

    /**
     * A sync time with microseconds, in UTC with a Z so it can go in a URL as it is.
     */
    public static function stamp(CarbonImmutable $time): string
    {
        return $time->utc()->format('Y-m-d\TH:i:s.u\Z');
    }

    /**
     * The database compares times without a zone, in the app's zone, so a UTC `since` is moved into it first.
     */
    private function ensureRecent(CarbonImmutable $since): CarbonImmutable
    {
        if ($since->lt(CarbonImmutable::now()->subDays(StaffSyncRemoval::KEEP_DAYS))) {
            throw StaffSyncRefused::fullSyncNeeded();
        }

        return $since->setTimezone((string) config('app.timezone'));
    }

    private function remove(int $userId, string $kind, int $recordId): void
    {
        StaffSyncRemoval::query()->create(['user_id' => $userId, 'kind' => $kind, 'record_id' => $recordId, 'removed_at' => now()]);
    }
}
