<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Enums\StaffDevicePlatform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * MP-01: a staff app signing in. The device fields name the phone or computer in the person's device list.
 */
class StaffSignInRequest extends FormRequest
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
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'regex:/^\d{6}$/'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
            'device' => ['required', 'array'],
            'device.platform' => ['required', Rule::enum(StaffDevicePlatform::class)],
            'device.name' => ['required', 'string', 'max:80'],
            'device.app_version' => ['nullable', 'string', 'max:32'],
            'device.os_version' => ['nullable', 'string', 'max:32'],
            'device.push_token' => ['nullable', 'string', 'max:4096'],
        ];
    }
}
