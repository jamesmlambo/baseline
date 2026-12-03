<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A button on the "What I Am Doing" screen (WFM-15), e.g. Cleaning, Laundry, Lunch break. Management can
 * add, rename, reorder or switch them off.
 *
 * kind: "work" or "break" (a break is recorded as a break, not productive work).
 * needs: what the person picks before starting — "room", "location", "description", "task" (a maintenance
 *        task and a room) or "none".
 * task_types: assigned tasks of these types are matched and linked when the person starts the activity.
 */
#[Fillable(['name', 'kind', 'needs', 'task_definition_id', 'task_types', 'icon', 'sort_order', 'is_active'])]
class ActivityType extends Model
{
    public const NEEDS = [
        'none' => 'Nothing',
        'room' => 'A room',
        'location' => 'A place',
        'description' => 'A short description',
        'task' => 'A maintenance task and a room or place',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['kind' => 'work', 'needs' => 'none', 'is_active' => true];

    protected function casts(): array
    {
        return [
            'task_types' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function isBreak(): bool
    {
        return $this->kind === 'break';
    }

    /**
     * @param  Builder<ActivityType>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true)->orderBy('sort_order')->orderBy('name');
    }

    /**
     * @return BelongsTo<TaskDefinition, $this>
     */
    public function definition(): BelongsTo
    {
        return $this->belongsTo(TaskDefinition::class, 'task_definition_id');
    }
}
