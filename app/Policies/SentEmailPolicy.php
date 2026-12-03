<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\SentEmail;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * The Emails section is read-only, for the owner, managers and administrators: emails hold guest
 * details and daily reports hold the business's figures. Nothing is ever changed or deleted.
 */
class SentEmailPolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Administrator, StaffRole::Owner, StaffRole::Manager);
    }

    public function view(User $user, SentEmail $sentEmail): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, SentEmail $sentEmail): bool
    {
        return false;
    }

    public function delete(User $user, SentEmail $sentEmail): bool
    {
        return $this->isManagement($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->isManagement($user);
    }
}
