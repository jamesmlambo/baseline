<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

/**
 * MP-01: the app reports its new version or push token. Empty push token turns push off for this device.
 */
class UpdateStaffDeviceRequest extends FormRequest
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
            'name' => ['sometimes', 'string', 'max:80'],
            'app_version' => ['sometimes', 'nullable', 'string', 'max:32'],
            'os_version' => ['sometimes', 'nullable', 'string', 'max:32'],
            'push_token' => ['sometimes', 'nullable', 'string', 'max:4096'],
        ];
    }
}
