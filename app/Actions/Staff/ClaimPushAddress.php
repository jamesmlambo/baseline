<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\StaffDevice;
use Illuminate\Support\Facades\DB;

/**
 * One phone, one account: a push address belongs to whoever signed in on that phone last. Without this, a person
 * who signed out while offline would keep having their alerts shown on a shared phone.
 *
 * Used wherever an address can arrive (sign-in and later updates). Two phones registering at the same moment
 * take turns, so they can never clear each other's address or both keep the same one.
 */
final class ClaimPushAddress
{
    public function handle(StaffDevice $owner): void
    {
        $address = $owner->push_token;

        if (blank($address)) {
            return;
        }

        DB::transaction(function () use ($owner, $address): void {
            DB::select('select pg_advisory_xact_lock(?)', [crc32('staff-push-address')]);

            // The address is stored encrypted, so it is compared after reading (a lodge has a handful of phones).
            StaffDevice::query()->whereKeyNot($owner->id)->whereNotNull('push_token')->lazyById()
                ->filter(fn (StaffDevice $other): bool => $other->push_token === $address)
                ->each(fn (StaffDevice $other) => $other->forceFill(['push_token' => null])->save());

            // If another phone claimed it while this one waited its turn, this one must still be the holder.
            $owner->forceFill(['push_token' => $address])->save();
        });
    }
}
