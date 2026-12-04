<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use App\Services\SmartTv\TvStay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * TV-13: a My Stay action from the TV: email the statement, or ask reception for more nights or a late checkout.
 */
class StoreTvStayActionRequest extends FormRequest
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
            'action' => ['required', Rule::in(['email_statement', 'extend', 'late_checkout'])],
            'nights' => ['nullable', 'integer', 'min:1', 'max:'.TvStay::MAX_EXTRA_NIGHTS],
            'idempotency_key' => ['required', 'uuid'],
            'stay_key' => ['required', 'string', 'size:64'],
        ];
    }
}
