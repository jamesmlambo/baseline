<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

/**
 * MP-08: a button pressed on an app-drawn staff screen. Each screen checks its own values through its Action, as the
 * web does; this only bounds the shape.
 */
class RunFeatureActionRequest extends FormRequest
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
            'item' => ['nullable', 'string', 'max:100'],
            'values' => ['nullable', 'array', 'max:50'],
            'values.*' => ['nullable'],
        ];
    }
}
