<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-02: a new TV asks for a pairing code and says what it is (technical facts only).
 */
class StartPairingRequest extends FormRequest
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
        ];
    }
}
