<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\EmployeeStatus;
use App\Enums\StaffRole;
use App\Models\Employee;
use App\Models\User;
use App\Notifications\StaffAlert;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/**
 * EMP-01: staff complete their own profile (contact details, emergency contact, photo); the
 * owner or a manager approves before it takes effect.
 */
class EmployeeProfiles
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function submit(Employee $employee, array $changes, ?string $photoPath, User $by): Employee
    {
        if ($employee->user_id === null || $employee->user_id !== $by->id) {
            throw new AuthorizationException('You can only change your own profile.');
        }

        $changes = array_map(
            fn (mixed $value): ?string => filled($value) ? trim((string) $value) : null,
            array_intersect_key($changes, array_flip(Employee::SELF_SERVICE_FIELDS)),
        );
        $changes = array_filter($changes, fn (?string $value, string $field): bool => $value !== $employee->{$field}, ARRAY_FILTER_USE_BOTH);

        if (filled($changes['email'] ?? null) && filter_var($changes['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }

        if ($changes === [] && $photoPath === null) {
            throw new InvalidArgumentException('Nothing has changed.');
        }

        if ($photoPath !== null) {
            // The site's main storage, not the server's own disk: on Laravel Cloud that disk is wiped on every deploy.
            // The collection holds one photo: the one already waiting is only replaced once the new one has been
            // cleaned and stored. A refused photo throws here and leaves the waiting one as it was.
            $employee->addMedia($photoPath)->toMediaCollection('pending_photo', config('filesystems.default'));
            $changes['photo'] = 'new';
        }

        $employee->forceFill([
            'pending_changes' => array_merge($employee->pending_changes ?? [], $changes),
            'changes_submitted_at' => now(),
        ])->save();

        Notification::send(
            User::query()->role([StaffRole::Owner->value, StaffRole::Manager->value])->where('is_active', true)->get(),
            new StaffAlert("Profile update to approve: {$employee->displayName()}", 'A staff member updated their details.', url('/admin/employees')),
        );

        return $employee;
    }

    /**
     * EMP-01: what the employee asked to change, next to what is on file now, so whoever approves sees every change
     * (and the new photo) before saying yes. The photo row carries both photos' private addresses.
     *
     * @return list<array{field: string, label: string, current: ?string, new: ?string}>
     */
    public function pendingComparison(Employee $employee): array
    {
        $labels = Employee::PROFILE_REQUIRED + ['middle_names' => 'Middle names', 'preferred_name' => 'Name they go by'];
        $shown = fn (mixed $value): ?string => match (true) {
            $value instanceof \DateTimeInterface => $value->format('j F Y'),
            blank($value) => null,
            default => (string) $value,
        };

        return collect($employee->pending_changes ?? [])
            ->map(fn (mixed $value, string $field): array => $field === 'photo'
                ? ['field' => 'photo', 'label' => 'Profile photo', 'current' => $employee->photoUrl(), 'new' => $employee->photoUrl(waiting: true)]
                : [
                    'field' => $field,
                    'label' => $labels[$field] ?? str_replace('_', ' ', ucfirst($field)),
                    'current' => $shown($employee->{$field}),
                    'new' => $field === 'date_of_birth' && filled($value) ? $shown(CarbonImmutable::parse((string) $value)) : $shown($value),
                ])
            ->values()
            ->all();
    }

    /**
     * Approve a new employee and/or their pending changes.
     */
    public function approve(Employee $employee, User $by): Employee
    {
        $this->authorize($by, $employee);

        $changes = $employee->pending_changes ?? [];
        $fields = array_intersect_key($changes, array_flip(Employee::SELF_SERVICE_FIELDS));

        if (array_key_exists('photo', $changes)) {
            $employee->getFirstMedia('pending_photo')?->move($employee, 'photo', config('filesystems.default'));
        }

        $employee->forceFill($fields + [
            'pending_changes' => null,
            'changes_submitted_at' => null,
            'status' => $employee->status === EmployeeStatus::Pending ? EmployeeStatus::Active : $employee->status,
            'approved_by' => $by->id,
            'approved_at' => now(),
        ])->save();

        activity('people')->performedOn($employee)->causedBy($by)->event('profile_approved')
            ->withProperties(['fields' => array_keys($changes)])->log("Profile approved for {$employee->full_name}");

        return $employee;
    }

    public function reject(Employee $employee, string $reason, User $by): Employee
    {
        $this->authorize($by, $employee);

        if (trim($reason) === '') {
            throw new InvalidArgumentException('Say why the changes are not accepted.');
        }

        $employee->clearMediaCollection('pending_photo');
        $employee->forceFill(['pending_changes' => null, 'changes_submitted_at' => null])->save();

        $employee->user?->notify(new StaffAlert('Profile changes not accepted', trim($reason), url('/staff/my-profile')));

        return $employee;
    }

    private function authorize(User $by, Employee $employee): void
    {
        if (! $by->is_active || ! $by->hasAnyRole([StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Administrator->value])) {
            throw new AuthorizationException('Only the owner, a manager or an administrator can approve profiles.');
        }

        if ($employee->user_id === $by->id && ! $by->hasRole(StaffRole::Owner->value)) {
            throw new AuthorizationException('You cannot approve your own profile.');
        }
    }
}
