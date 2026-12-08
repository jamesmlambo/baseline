<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\StaffDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * MP-01: signs a device out for good: its token stops working at once and the device row stays as history.
 * Used for "sign out" in the app and for an Administrator or Owner revoking a lost phone.
 */
final class RevokeStaffDevice
{
    public function handle(StaffDevice $device, User $by): void
    {
        if (! $device->isActive()) {
            return;
        }

        DB::transaction(function () use ($device, $by): void {
            // In turn with any push address being claimed, so a late update cannot give this device one back.
            ClaimPushAddress::takeTurn();
            $device->token()->delete();
            $device->forceFill(['revoked_at' => now(), 'personal_access_token_id' => null, 'push_token' => null])->save();

            activity('staff_devices')->performedOn($device)->causedBy($by)
                ->log($by->id === $device->user_id ? 'Signed out of a staff device' : 'Staff device revoked');
        });
    }
}
