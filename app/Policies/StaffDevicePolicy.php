<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\StaffDevice;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * MP-01: everyone sees and signs out their own devices; the Administrator and Owner see and sign out anyone's.
 * Devices are revoked, never deleted, so the history stays.
 */
class StaffDevicePolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->managesDevices($user);
    }

    public function view(User $user, StaffDevice $device): bool
    {
        return $device->user_id === $user->id || $this->managesDevices($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, StaffDevice $device): bool
    {
        return false;
    }

    public function revoke(User $user, StaffDevice $device): bool
    {
        return $device->isActive() && ($device->user_id === $user->id || $this->managesDevices($user));
    }

    public function delete(User $user, StaffDevice $device): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    private function managesDevices(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Administrator, StaffRole::Owner);
    }
}
