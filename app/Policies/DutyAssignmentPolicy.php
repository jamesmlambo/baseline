<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * WFM-11: duties follow the people-record rules, and management (owner, manager, administrator) may also
 * delete them, one at a time or several ticked together. Tasks a duty already made are kept (they lose
 * the link to the duty), and the duty's hand-overs go with it. The deletion is in the audit log.
 */
class DutyAssignmentPolicy extends PeopleRecordPolicy
{
    public function delete(User $user, Model $record): bool
    {
        return $this->managesPeople($user);
    }

    public function deleteAny(User $user): bool
    {
        return $this->managesPeople($user);
    }
}
