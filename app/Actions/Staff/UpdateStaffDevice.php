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
    public function __construct(private readonly PushAlerts $alerts, private readonly ClaimPushAddress $claim) {}

    /**
     * @param  array{name?: string, app_version?: ?string, os_version?: ?string, push_token?: ?string}  $data
     */
    public function handle(StaffDevice $device, #[SensitiveParameter] array $data): StaffDevice
    {
        $address = $data['push_token'] ?? null;
        unset($data['push_token']);

        $device->fill($data)->save();

        // The address is only ever written by the claim, in its turn; never here, ahead of it.
        if (filled($address) && $this->claim->handle($device, (string) $address)) {
            $this->alerts->remember($device->user);
        }

        return $device;
    }
}
