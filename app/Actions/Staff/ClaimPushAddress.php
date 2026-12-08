<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\StaffDevice;
use Illuminate\Support\Facades\DB;
use SensitiveParameter;

/**
 * One phone, one account: a push address belongs to one installation of the app, so it belongs to whoever
 * signed in on that phone last. Any earlier sign-in still holding the same address is the same phone, signed
 * out without the server hearing of it (no signal at the time), so it is signed out here for good: its token
 * stops working and it gets no more alerts.
 *
 * This is the only place a push address is written. Everything that changes who holds an address (sign-in,
 * a later update, signing out) takes the same turn-taking lock, and the device is read again inside it, so a
 * device signed out a moment earlier can never be given an address back.
 */
final class ClaimPushAddress
{
    /**
     * @return bool false when the device was signed out in the meantime, and nothing was written
     */
    public function handle(StaffDevice $owner, #[SensitiveParameter] string $address): bool
    {
        if (blank($address)) {
            return false;
        }

        return DB::transaction(function () use ($owner, $address): bool {
            self::takeTurn();

            $current = StaffDevice::query()->whereKey($owner->getKey())->lockForUpdate()->first();

            if ($current === null || ! $current->isActive()) {
                return false;
            }

            // The address is stored encrypted, so it is compared after reading (a lodge has a handful of phones).
            StaffDevice::query()->whereKeyNot($current->getKey())->whereNotNull('push_token')->lazyById()
                ->filter(fn (StaffDevice $other): bool => $other->push_token === $address)
                ->each(function (StaffDevice $other): void {
                    $wasActive = $other->isActive();
                    $other->token()->delete();
                    $other->forceFill(['push_token' => null, 'personal_access_token_id' => null, 'revoked_at' => $other->revoked_at ?? now()])->save();

                    if ($wasActive) {
                        activity('staff_devices')->performedOn($other)->log('Signed out: someone else signed in on the same phone');
                    }
                });

            $current->forceFill(['push_token' => $address])->save();
            $owner->setRawAttributes($current->getAttributes(), true);

            return true;
        });
    }

    /** Waits for any other change of push address to finish. Released when the surrounding transaction ends. */
    public static function takeTurn(): void
    {
        DB::select('select pg_advisory_xact_lock(?)', [crc32('staff-push-address')]);
    }
}
