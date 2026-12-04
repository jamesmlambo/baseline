<?php

declare(strict_types=1);

namespace App\Http\Resources\Staff\V1;

use App\Http\Middleware\AuthenticateStaffDevice;
use App\Models\StaffDevice;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * MP-01: a signed-in device as the staff apps see it. The push token is never sent back.
 *
 * @mixin StaffDevice
 */
class StaffDeviceResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $current = $request->attributes->get(AuthenticateStaffDevice::ATTRIBUTE);

        return [
            'id' => $this->id,
            'platform' => $this->platform->value,
            'name' => $this->name,
            'app_version' => $this->app_version,
            'os_version' => $this->os_version,
            'push' => filled($this->push_token),
            'last_seen_at' => $this->last_seen_at?->toIso8601String(),
            'signed_in_at' => $this->created_at?->toIso8601String(),
            'this_device' => $current instanceof StaffDevice && $current->is($this->resource),
        ];
    }
}
