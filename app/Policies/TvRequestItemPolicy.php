<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\TvRequestItem;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * TV-10: the Administrator, Owner and Manager set the TV request menu. Items are switched off, not deleted, so
 * past requests still read correctly.
 */
class TvRequestItemPolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->managesMenu($user);
    }

    public function view(User $user, TvRequestItem $item): bool
    {
        return $this->managesMenu($user);
    }

    public function create(User $user): bool
    {
        return $this->managesMenu($user);
    }

    public function update(User $user, TvRequestItem $item): bool
    {
        return $this->managesMenu($user);
    }

    public function delete(User $user, TvRequestItem $item): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function managesMenu(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Administrator, StaffRole::Owner, StaffRole::Manager);
    }
}
