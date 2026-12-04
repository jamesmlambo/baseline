<?php

declare(strict_types=1);

namespace App\Http\Resources\Staff\V1;

use App\Models\Task;
use App\Services\Staff\StaffSync;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * MP-02: a task as the staff apps see it, with what the person may do with it now.
 *
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $user = $request->user();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'type' => ['key' => $this->type->value, 'label' => $this->type->label()],
            'status' => ['key' => $this->status->value, 'label' => $this->status->label()],
            'priority' => ['key' => $this->priority->value, 'label' => $this->priority->label()],
            'location' => $this->locationLabel(),
            'room' => $this->room?->name,
            'due_at' => $this->due_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'notes' => $this->notes,
            'completion_notes' => $this->completion_notes,
            'checklist' => array_values(array_map(fn (array $item): string => $item['label'], $this->checklistItems())),
            'needs_inspection' => $this->type->needsInspection(),
            'housekeeping' => $this->type->isHousekeeping(),
            'can_work' => $user !== null && $user->can('work', $this->resource),
            'updated_at' => $this->updated_at?->toIso8601String(),
            // MP-05: send back as If-Match when changing the task; a newer server copy gives 409 conflict.
            'version' => StaffSync::version($this->resource),
        ];
    }
}
