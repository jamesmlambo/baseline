<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use Illuminate\Foundation\Http\FormRequest;

/**
 * MP-02, HK-02: finishing a task from an app. The shape is checked here; TaskManager checks the evidence
 * (every checklist item, a note when needed, a photo when the task asks for one).
 */
class CompleteTaskRequest extends FormRequest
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
            'ticked' => ['sometimes', 'array', 'max:100'],
            'ticked.*' => ['string', 'max:255'],
            'problems' => ['sometimes', 'array', 'max:100'],
            'problems.*' => ['string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'photos' => ['sometimes', 'array', 'max:3'],
            'photos.*' => ['image', 'max:6144'],
            'cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'supplier' => ['nullable', 'string', 'max:255'],
        ];
    }
}
