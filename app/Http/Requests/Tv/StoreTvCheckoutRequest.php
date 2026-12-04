<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use App\Services\SmartTv\TvCheckout;
use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-14, TV-15: the guest confirms checkout on the TV, with optional stars and a comment.
 */
class StoreTvCheckoutRequest extends FormRequest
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
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:'.TvCheckout::MAX_COMMENT_LENGTH],
            'idempotency_key' => ['required', 'uuid'],
            'stay_key' => ['required', 'string', 'size:64'],
        ];
    }
}
