<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Events\Staff\StaffUpdated;
use App\Models\StaffMessage;
use App\Models\Task;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * MP-03: "something of yours changed, fetch it again" signals for the staff apps. Hooked to task saves and new
 * staff messages, so every way of changing them (web, API, scheduled jobs) is covered. Only runs when Reverb is
 * the broadcaster; a Reverb problem is logged and never stops the change itself. Each signal goes out once per
 * request.
 */
final class StaffRealtime
{
    /** @var array<string, true> */
    private array $sent = [];

    public function taskSaved(Task $task): void
    {
        $people = array_filter([$task->assigned_to, $task->wasChanged('assigned_to') ? $task->getOriginal('assigned_to') : null]);

        foreach (array_unique($people) as $userId) {
            $this->tell((int) $userId, 'task', $task->id);
        }
    }

    public function messageCreated(StaffMessage $message): void
    {
        $this->tell($message->recipient_id, 'message', $message->id);
        // The sender's other devices show the sent message too.
        $this->tell($message->sender_id, 'message', $message->id);
    }

    public function tell(int $userId, string $kind, int $id): void
    {
        if (config('broadcasting.default') !== 'reverb' || isset($this->sent["{$userId}:{$kind}:{$id}"])) {
            return;
        }

        $this->sent["{$userId}:{$kind}:{$id}"] = true;

        try {
            broadcast(new StaffUpdated($userId, $kind, $id));
        } catch (Throwable $exception) {
            Log::warning('Staff apps: a live update could not be sent', ['user_id' => $userId, 'kind' => $kind, 'reason' => $exception->getMessage()]);
        }
    }
}
