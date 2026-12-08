<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Models\StaffDevice;
use App\Services\Notifications\PushAlerts;
use SensitiveParameter;

/**
 * MP-01, MP-04: the app reports its name, version or push token. Switching push on starts from what is already
 * waiting, so the phone only gets alerts that come after.
 */
final class UpdateStaffDevice
{
    public function __construct(private readonly PushAlerts $alerts) {}

    /**
     * @param  array{name?: string, app_version?: ?string, os_version?: ?string, push_token?: ?string}  $data
     */
    public function handle(StaffDevice $device, #[SensitiveParameter] array $data): StaffDevice
    {
        $device->fill($data)->save();

        if (filled($data['push_token'] ?? null)) {
            // One phone, one account: the push address belongs to whoever signed in on that phone last. Without
            // this, a person who signed out while offline would keep having their alerts shown on a shared phone.
            // The address is stored encrypted, so it is compared after reading (a lodge has a handful of phones).
            StaffDevice::query()->whereKeyNot($device->id)->whereNotNull('push_token')->lazyById()
                ->filter(fn (StaffDevice $other): bool => $other->push_token === $data['push_token'])
                ->each(fn (StaffDevice $other) => $other->forceFill(['push_token' => null])->save());

            $this->alerts->remember($device->user);
        }

        return $device;
    }
}
