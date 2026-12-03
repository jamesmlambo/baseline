<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\StaffRole;
use App\Models\AiCall;
use App\Models\User;

/**
 * MAIL-06: the record of AI calls (tokens and cost, no email text) is for the Administrator and Owner. Calls
 * are recorded by the app only, never created, changed or deleted by hand.
 */
class AiCallPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active && $user->hasAnyRole([StaffRole::Administrator->value, StaffRole::Owner->value]);
    }

    public function view(User $user, AiCall $call): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AiCall $call): bool
    {
        return false;
    }

    public function delete(User $user, AiCall $call): bool
    {
        return false;
    }
}
