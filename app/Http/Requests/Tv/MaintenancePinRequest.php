<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-07: someone at the TV types the maintenance PIN to get to the normal Android settings.
 */
class MaintenancePinRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pin' => ['required', 'string', 'regex:/^[0-9]{4,8}$/'],
        ];
    }
}
