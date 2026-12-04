<?php

declare(strict_types=1);

namespace App\Http\Resources\Staff\V1;

use App\Enums\StaffRole;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * MP-01: who is signed in, with their roles, so an app can show or hide whole sections. The server still checks
 * every action against the policies.
 *
 * @mixin User
 */
class StaffUserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'roles' => $this->roles->pluck('name')
                ->map(fn (string $name): array => ['key' => $name, 'label' => StaffRole::tryFrom($name)?->label() ?? $name])
                ->values()
                ->all(),
            'two_factor' => filled($this->app_authentication_secret),
            'timezone' => 'Africa/Johannesburg',
        ];
    }
}
