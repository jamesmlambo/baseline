<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\StaffRole;
use App\Models\Employee;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * WFM-02: secure account activation for employees. Management gives an email address and a role; the
 * system creates the login with a long random password that nobody ever sees, links it to the employee
 * and emails a "choose your password" link. No shared, default or predictable passwords.
 * Employees without an email address simply stay without a login until one is known.
 */
class StaffAccounts
{
    /**
     * Roles management may give through an invitation (owner and administrator are set by hand).
     *
     * @return array<string, string>
     */
    public static function roleOptions(): array
    {
        $roles = [StaffRole::HousekeepingWorker, StaffRole::MaintenanceWorker, StaffRole::Inspector, StaffRole::Receptionist, StaffRole::KitchenStaff, StaffRole::Manager];

        return collect($roles)->mapWithKeys(fn (StaffRole $role): array => [$role->value => $role->label()])->all();
    }

    public function invite(Employee $employee, string $email, StaffRole $role, User $by): User
    {
        if (! $by->is_active || ! $by->hasAnyRole([StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Administrator->value])) {
            throw new AuthorizationException('Only the owner, a manager or an administrator can invite staff.');
        }

        if (! array_key_exists($role->value, self::roleOptions())) {
            throw new InvalidArgumentException('That role cannot be given by invitation.');
        }

        if ($employee->user_id !== null) {
            throw new InvalidArgumentException("{$employee->displayName()} already has a login.");
        }

        $email = Str::lower(trim($email));

        if (User::query()->where('email', $email)->exists()) {
            throw new InvalidArgumentException('That email address already belongs to another login.');
        }

        $user = DB::transaction(function () use ($employee, $email, $role): User {
            $user = User::query()->create([
                'name' => $employee->displayName(),
                'email' => $email,
                'password' => Hash::make(Str::random(64)),
                'is_active' => true,
            ]);
            $user->assignRole($role->value);
            $employee->forceFill(['user_id' => $user->id])->save();

            return $user;
        });

        $this->sendSetPasswordLink($user);

        activity('people')->performedOn($employee)->causedBy($by)->event('account_invited')
            ->withProperties(['role' => $role->value])->log("Sign-in invitation sent to {$employee->full_name}");

        return $user;
    }

    /**
     * The "choose your password" email, on the staff sign-in pages.
     */
    public function sendSetPasswordLink(User $user): void
    {
        $token = Password::broker()->createToken($user);
        $notification = new ResetPassword($token);
        $notification->url = Filament::getPanel('staff')->getResetPasswordUrl($token, $user);
        $user->notify($notification);
    }
}
