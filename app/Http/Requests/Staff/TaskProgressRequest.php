<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Enums\TaskStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * MP-02, WFM-10: carry on, pause, blocked or waiting for materials. TaskManager decides when a note is needed.
 */
class TaskProgressRequest extends FormRequest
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
            'status' => ['required', Rule::in([TaskStatus::InProgress->value, TaskStatus::Paused->value, TaskStatus::Blocked->value, TaskStatus::AwaitingMaterials->value])],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
