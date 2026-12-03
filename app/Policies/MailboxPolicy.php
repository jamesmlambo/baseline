<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Mailbox;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;

/**
 * MAIL-01: mailbox settings are for the Administrator; reading and sending is for those who may open it.
 * Mailboxes are switched off, never deleted, so their mail stays (PEND-11).
 */
class MailboxPolicy
{
    public function viewAny(User $user): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function view(User $user, Mailbox $mailbox): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function create(User $user): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function update(User $user, Mailbox $mailbox): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function delete(User $user, Mailbox $mailbox): bool
    {
        return false;
    }

    public function open(User $user, Mailbox $mailbox): bool
    {
        return MailboxAccess::canOpen($user, $mailbox);
    }
}
