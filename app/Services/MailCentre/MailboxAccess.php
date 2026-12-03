<?php

declare(strict_types=1);

namespace App\Services\MailCentre;

use App\Enums\StaffRole;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * MAIL-01 permissions. Owner and Manager open every mailbox; a Receptionist (or an Administrator) opens only
 * the mailboxes they have been given; housekeeping, maintenance, inspectors, kitchen staff and content editors
 * never do, even if given one. Mailbox settings are for the Administrator only.
 */
final class MailboxAccess
{
    /** Roles that may be given a mailbox. */
    private const GIVEN_ROLES = [StaffRole::Receptionist, StaffRole::Administrator];

    /** Roles that see every mailbox. */
    private const ALL_ROLES = [StaffRole::Owner, StaffRole::Manager];

    public static function seesAll(User $user): bool
    {
        return $user->is_active && $user->hasAnyRole(self::values(self::ALL_ROLES));
    }

    public static function mayBeGiven(User $user): bool
    {
        return $user->is_active && $user->hasAnyRole(self::values([...self::ALL_ROLES, ...self::GIVEN_ROLES]));
    }

    public static function canOpen(User $user, Mailbox $mailbox): bool
    {
        if (self::seesAll($user)) {
            return true;
        }

        return self::mayBeGiven($user) && $mailbox->users()->whereKey($user->id)->exists();
    }

    /**
     * @return Builder<Mailbox>
     */
    public static function mailboxesFor(User $user): Builder
    {
        $query = Mailbox::query()->orderBy('name');

        if (self::seesAll($user)) {
            return $query;
        }

        if (! self::mayBeGiven($user)) {
            return $query->whereRaw('false');
        }

        return $query->whereHas('users', fn (Builder $users) => $users->whereKey($user->id));
    }

    public static function usesEmailCentre(User $user): bool
    {
        return self::mailboxesFor($user)->exists();
    }

    public static function managesSettings(User $user): bool
    {
        return $user->is_active && $user->hasRole(StaffRole::Administrator->value);
    }

    /**
     * @param  list<StaffRole>  $roles
     * @return list<string>
     */
    private static function values(array $roles): array
    {
        return array_map(fn (StaffRole $role): string => $role->value, $roles);
    }
}
