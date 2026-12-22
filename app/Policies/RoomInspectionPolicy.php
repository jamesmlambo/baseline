<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\RoomInspection;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * Room Inspection Checklist (client, 22 Dec 2026): inspectors and management inspect; reception may read. An
 * inspection is a record, so nobody changes or deletes one.
 */
class RoomInspectionPolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->isFrontDesk($user) || $this->hasRole($user, StaffRole::Inspector);
    }

    public function view(User $user, RoomInspection $inspection): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->isManagement($user) || $this->hasRole($user, StaffRole::Inspector);
    }

    public function update(User $user, RoomInspection $inspection): bool
    {
        return false;
    }

    public function delete(User $user, RoomInspection $inspection): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
