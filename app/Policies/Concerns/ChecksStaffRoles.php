<?php

declare(strict_types=1);

namespace App\Policies\Concerns;

use App\Enums\StaffRole;
use App\Models\User;

trait ChecksStaffRoles
{
    protected function hasRole(User $user, StaffRole ...$roles): bool
    {
        return $user->is_active && $user->hasAnyRole(array_map(
            fn (StaffRole $role): string => $role->value,
            $roles,
        ));
    }

    /**
     * Owner, Administrator and Manager manage rooms, rates and blocks.
     */
    protected function managesInventory(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Administrator, StaffRole::Owner, StaffRole::Manager);
    }

    /**
     * EMP-03: the owner and managers see and manage everyone's HR records. Client decision (WFM, 2 Dec 2026):
     * administrators also control employee accounts, schedules, task allocation and attendance.
     */
    protected function managesPeople(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Owner, StaffRole::Manager, StaffRole::Administrator);
    }

    /**
     * Owner, Manager and Administrator: may delete the records that are safe to delete (tick-box delete).
     */
    protected function isManagement(User $user): bool
    {
        return $this->hasRole($user, StaffRole::Owner, StaffRole::Manager, StaffRole::Administrator);
    }

    /**
     * Administrator, Owner, Manager and Receptionist.
     */
    protected function isFrontDesk(User $user): bool
    {
        return $this->managesInventory($user) || $this->hasRole($user, StaffRole::Receptionist);
    }

    /**
     * Anyone who does or organises operational work (not content editors).
     */
    protected function isOperationsStaff(User $user): bool
    {
        return $this->isFrontDesk($user)
            || $this->hasRole($user, StaffRole::HousekeepingWorker, StaffRole::MaintenanceWorker, StaffRole::Inspector);
    }

    /**
     * Reception can see inventory but not change it.
     */
    protected function viewsInventory(User $user): bool
    {
        return $this->managesInventory($user) || $this->hasRole($user, StaffRole::Receptionist);
    }
}
