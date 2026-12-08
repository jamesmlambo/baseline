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
        $device->fill($data)->save();

        if (filled($data['push_token'] ?? null)) {
            $this->claim->handle($device);
            $this->alerts->remember($device->user);
        }

        return $device;
    }
}
