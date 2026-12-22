<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\RoomProblem;
use App\Models\User;
use App\Policies\Concerns\ChecksStaffRoles;

/**
 * Rooms needing attention (client, 22 Dec 2026): everyone who does or organises the work sees what is wrong and marks
 * it fixed, under their own name. Problems only come from inspections and are never deleted.
 */
class RoomProblemPolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->isOperationsStaff($user);
    }

    public function view(User $user, RoomProblem $problem): bool
    {
        return $this->viewAny($user);
    }

    public function fix(User $user, RoomProblem $problem): bool
    {
        return $problem->fixed_at === null && $this->isOperationsStaff($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, RoomProblem $problem): bool
    {
        return false;
    }

    public function delete(User $user, RoomProblem $problem): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
