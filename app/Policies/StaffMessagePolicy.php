<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\StaffMessage;
use App\Models\User;

/**
 * MSG-07: anyone with an active staff login can message anyone else with one. A message is read only by its
 * sender and its recipient — no role, management included, can read other people's messages. Messages are
 * never edited or deleted from the app.
 */
class StaffMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return self::canMessage($user);
    }

    public function view(User $user, StaffMessage $message): bool
    {
        return in_array($user->id, [$message->sender_id, $message->recipient_id], true);
    }

    public function create(User $user): bool
    {
        return self::canMessage($user);
    }

    public function update(User $user, StaffMessage $message): bool
    {
        return false;
    }

    /**
     * MSG-07: only the sender deletes a message, for both people, at any time (owner decision 6 Dec 2026).
     */
    public function delete(User $user, StaffMessage $message): bool
    {
        return $message->sender_id === $user->id && ! $message->isRemoved() && self::canMessage($user);
    }

    public static function canMessage(User $user): bool
    {
        return $user->is_active && $user->roles()->exists();
    }
}
