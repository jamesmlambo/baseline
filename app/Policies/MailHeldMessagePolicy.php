<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MailHeldMessage;
use App\Models\User;
use App\Services\MailCentre\MailboxAccess;

/**
 * MAIL-01: emails held back are part of the mailbox settings: the Administrator sees them; the sync keeps them up to date.
 */
class MailHeldMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function view(User $user, MailHeldMessage $record): bool
    {
        return MailboxAccess::managesSettings($user);
    }

    public function update(User $user, MailHeldMessage $record): bool
    {
        return MailboxAccess::managesSettings($user);
    }
}
