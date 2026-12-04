<?php

declare(strict_types=1);

namespace App\Http\Resources\Staff\V1;

use App\Models\User;
use App\Services\Messaging\StaffMessages;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * MP-02: someone a staff member can message: name and job title (or roles). No contact details.
 *
 * @mixin User
 */
class StaffPersonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => StaffMessages::roleLabel($this->resource),
        ];
    }
}
