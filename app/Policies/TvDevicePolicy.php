<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\TvDevice;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * TV-01, TV-02: front desk staff see the TVs; the Administrator, Owner and Manager pair, move, disable and revoke
 * them. Devices are revoked or unpaired, never deleted, so their history stays.
 */
class TvDevicePolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->isFrontDesk($user) || $this->managesTvs($user);
    }

    public function view(User $user, TvDevice $device): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->managesTvs($user);
    }

    public function update(User $user, TvDevice $device): bool
    {
        return $this->managesTvs($user);
    }

    public function delete(User $user, TvDevice $device): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function managesTvs(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Administrator, StaffRole::Owner, StaffRole::Manager);
    }
}
