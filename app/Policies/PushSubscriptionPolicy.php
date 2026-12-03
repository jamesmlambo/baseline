<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\PushSubscription;
use App\Models\User;

/**
 * NOTIF-02: a device's alert switch belongs to its owner only. There is no admin screen for devices.
 */
class PushSubscriptionPolicy
{
    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user, PushSubscription $subscription): bool
    {
        return $subscription->user_id === $user->id;
    }

    public function delete(User $user, PushSubscription $subscription): bool
    {
        return $subscription->user_id === $user->id;
    }
}
