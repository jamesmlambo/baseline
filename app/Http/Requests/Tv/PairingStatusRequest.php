<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-02: the TV asks whether staff have paired it yet, proving it is the same TV with the secret it was given.
 */
class PairingStatusRequest extends FormRequest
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
            'pairing_id' => ['required', 'uuid'],
            'secret' => ['required', 'string', 'size:64'],
        ];
    }
}
