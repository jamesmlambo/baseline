<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\LeaveStatus;
use App\Models\ActivityType;
use App\Models\Department;
use App\Models\DutyAssignment;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PublicHoliday;
use App\Models\RosterChange;
use App\Models\RosterPattern;
use App\Models\Shift;
use App\Models\TaskCategory;
use App\Models\TaskDefinition;
use App\Models\User;
use App\Models\WorkActivity;
use App\Models\WorkSchedule;
use App\Policies\Concerns\ChecksStaffRoles;
use Illuminate\Database\Eloquent\Model;

/**
 * EMP-03: HR records (employees, departments, shifts, rosters, leave, attendance) are for the
 * owner and managers. Staff reach their own records only through the /staff screens, which are
 * scoped to them. Deleting is for management and only for records nothing depends on: roster changes,
 * holiday dates, draft timetables, leave that was not approved, and departments, shifts, task types and
 * activity types that are not in use. Employees, attendance, patterns and work records are never deleted.
 */
class PeopleRecordPolicy
{
    use ChecksStaffRoles;

    public function viewAny(User $user): bool
    {
        return $this->managesPeople($user);
    }

    public function view(User $user, Model $record): bool
    {
        return $this->managesPeople($user);
    }

    public function create(User $user): bool
    {
        return $this->managesPeople($user);
    }

    public function update(User $user, Model $record): bool
    {
        return $this->managesPeople($user);
    }

    public function delete(User $user, Model $record): bool
    {
        if (! $this->managesPeople($user)) {
            return false;
        }

        return match (true) {
            $record instanceof RosterChange, $record instanceof PublicHoliday => true,
            $record instanceof WorkSchedule => ! $record->isPublished(),
            $record instanceof LeaveRequest => $record->status !== LeaveStatus::Approved,
            $record instanceof Department => ! Employee::query()->where('department_id', $record->id)->exists(),
            $record instanceof Shift => ! RosterPattern::query()->where('shift_id', $record->id)->exists() && ! RosterChange::query()->where('shift_id', $record->id)->exists(),
            $record instanceof TaskCategory => ! TaskDefinition::query()->where('task_category_id', $record->id)->exists(),
            $record instanceof TaskDefinition => ! DutyAssignment::query()->where('task_definition_id', $record->id)->exists(),
            $record instanceof ActivityType => ! WorkActivity::query()->where('activity_type_id', $record->id)->exists(),
            default => false,
        };
    }

    public function deleteAny(User $user): bool
    {
        return $this->managesPeople($user);
    }
}
