<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use App\Services\Portal\GuestRequests;
use App\Services\SmartTv\TvFood;
use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-12: a food order from the TV: menu items and quantities, an optional note, and how to pay.
 */
class StoreTvOrderRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1', 'max:'.GuestRequests::MAX_ITEMS_PER_ORDER],
            'items.*.id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.GuestRequests::MAX_ITEMS_PER_ORDER],
            'note' => ['nullable', 'string', 'max:'.TvFood::MAX_NOTE_LENGTH],
            'charge_to_room' => ['required', 'boolean'],
            'served_on' => ['nullable', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'uuid'],
            'stay_key' => ['required', 'string', 'size:64'],
        ];
    }
}
