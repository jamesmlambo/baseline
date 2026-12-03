<?php

declare(strict_types=1);

namespace App\Events\MailCentre;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * MAIL-05: tells open Email Centre pages (through Reverb) that a mailbox has new mail, so they refresh at once.
 * Carries the mailbox ID and a count only, never subjects, addresses or bodies.
 */
final class MailboxUpdated implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly int $mailboxId, public readonly int $newMessages) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('mail-centre.mailbox.'.$this->mailboxId);
    }

    public function broadcastAs(): string
    {
        return 'mail.new';
    }

    /**
     * @return array{mailbox: int, new: int}
     */
    public function broadcastWith(): array
    {
        return ['mailbox' => $this->mailboxId, 'new' => $this->newMessages];
    }
}
