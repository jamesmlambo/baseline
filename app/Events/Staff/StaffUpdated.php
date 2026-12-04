<?php

declare(strict_types=1);

namespace App\Events\Staff;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * MP-03: tells one person's open apps (through Reverb, on their own private channel) that something of theirs
 * changed, so they fetch it again from the staff API. It carries only what changed and its id, never titles,
 * message text or guest details.
 */
final class StaffUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    /**
     * @param  'task'|'message'  $kind
     */
    public function __construct(public readonly int $userId, public readonly string $kind, public readonly int $id) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->userId);
    }

    public function broadcastAs(): string
    {
        return 'staff.updated';
    }

    /**
     * @return array{kind: string, id: int}
     */
    public function broadcastWith(): array
    {
        return ['kind' => $this->kind, 'id' => $this->id];
    }
}
