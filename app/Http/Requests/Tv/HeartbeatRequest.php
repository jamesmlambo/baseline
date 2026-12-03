<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-06, TV-07: the TV reports its version and what it can do. Technical facts only, nothing about guests.
 */
class HeartbeatRequest extends FormRequest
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
            'make' => ['nullable', 'string', 'max:80'],
            'model' => ['nullable', 'string', 'max:80'],
            'android_version' => ['nullable', 'string', 'max:32'],
            'api_level' => ['nullable', 'integer', 'min:1', 'max:100'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'firmware' => ['nullable', 'string', 'max:120'],
            'capabilities' => ['nullable', 'array'],
            'capabilities.can_be_home' => ['nullable', 'boolean'],
            'capabilities.is_home' => ['nullable', 'boolean'],
            'capabilities.device_owner' => ['nullable', 'boolean'],
            'capabilities.lock_task' => ['nullable', 'boolean'],
            'capabilities.overlay_permission' => ['nullable', 'boolean'],
            'capabilities.play_services' => ['nullable', 'boolean'],
            'capabilities.installed_packages' => ['nullable', 'array', 'max:30'],
            'capabilities.installed_packages.*' => ['string', 'max:120'],
        ];
    }
}
