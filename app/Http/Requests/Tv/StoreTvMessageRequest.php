<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use App\Services\SmartTv\TvGuestServices;
use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-11: a guest sends a ready-made or short typed message to reception from the TV.
 */
class StoreTvMessageRequest extends FormRequest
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
            'body' => ['required', 'string', 'max:'.TvGuestServices::MAX_MESSAGE_LENGTH],
            'idempotency_key' => ['required', 'uuid'],
            'stay_key' => ['required', 'string', 'size:64'],
        ];
    }
}
