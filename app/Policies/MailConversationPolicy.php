<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MailConversation;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;

/**
 * MAIL-01: only someone who may open the mailbox may read or change its mail. Nothing is deleted for good.
 */
class MailConversationPolicy
{
    public function view(User $user, MailConversation $record): bool
    {
        return MailboxAccess::canOpen($user, $record->mailbox);
    }

    public function update(User $user, MailConversation $record): bool
    {
        return MailboxAccess::canOpen($user, $record->mailbox);
    }

    public function delete(User $user, MailConversation $record): bool
    {
        return false;
    }
}
