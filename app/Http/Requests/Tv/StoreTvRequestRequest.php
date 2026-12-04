<?php

declare(strict_types=1);

namespace App\Http\Requests\Tv;

use App\Models\TvRequestItem;
use App\Services\SmartTv\TvGuestServices;
use Illuminate\Foundation\Http\FormRequest;

/**
 * TV-10: a guest asks for something from the TV's request menu.
 */
class StoreTvRequestRequest extends FormRequest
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
            'item_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:'.TvRequestItem::MAX_QUANTITY],
            'note' => ['nullable', 'string', 'max:'.TvGuestServices::MAX_NOTE_LENGTH],
            'idempotency_key' => ['required', 'uuid'],
            'stay_key' => ['required', 'string', 'size:64'],
        ];
    }
}
