<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MailSyncRun;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;

/**
 * MAIL-01: folders and sync runs are mailbox settings: the Administrator sees them; the sync keeps them up to date.
 */
class MailSyncRunPolicy
{
    public function viewAny(User $user): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function view(User $user, MailSyncRun $record): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function update(User $user, MailSyncRun $record): bool
    {
        return MailboxAccess::managesSettings($user);
    }
}
