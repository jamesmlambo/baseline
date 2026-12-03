<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RoomFeature;
use App\Enums\TaskPriority;
use App\Enums\TaskType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * A reusable task in the catalogue (WFM-08), e.g. "Inspect shower drains" or "Room cleaning". It belongs to
 * nobody: duties and tasks made from it are given to whoever management chooses. The task type keeps the
 * existing behaviour (e.g. room cleaning updates the room's cleaning status).
 *
 * applies_to: "room" (pick a room), "location" (a place such as the pool deck) or "none".
 * room_feature: only for rooms whose type has this feature (WFM-14).
 */
#[Fillable([
    'task_category_id', 'name', 'description', 'instructions', 'department_id', 'task_type', 'applies_to', 'room_feature',
    'default_priority', 'estimated_minutes', 'checklist', 'requires_photo', 'requires_verification', 'is_active',
])]
class TaskDefinition extends Model
{
    use LogsActivity;

    public const APPLIES_TO_ROOM = 'room';

    public const APPLIES_TO_LOCATION = 'location';

    public const APPLIES_TO_NONE = 'none';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = ['applies_to' => self::APPLIES_TO_NONE, 'default_priority' => 'normal', 'is_active' => true, 'requires_photo' => false, 'requires_verification' => false];

    protected function casts(): array
    {
        return [
            'task_type' => TaskType::class,
            'room_feature' => RoomFeature::class,
            'default_priority' => TaskPriority::class,
            'estimated_minutes' => 'integer',
            'checklist' => 'array',
            'requires_photo' => 'boolean',
            'requires_verification' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('operations')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    /**
     * @param  Builder<TaskDefinition>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /**
     * Whether this task applies to a room (WFM-14): rooms whose type has no features ticked yet get every task.
     */
    public function appliesToRoom(Room $room): bool
    {
        if ($this->room_feature === null) {
            return true;
        }

        $features = $room->accommodationType?->features ?? [];

        return $features === [] || in_array($this->room_feature->value, $features, true);
    }

    /**
     * Checklist labels. Items may be plain text or {label, feature}; with a room, items needing a feature the
     * room's type does not have are left out (WFM-14: no kitchenette checks in a room without one).
     *
     * @return list<string>
     */
    public function checklistItems(?Room $room = null): array
    {
        $features = $room?->accommodationType?->features ?? [];
        $items = [];

        foreach ($this->checklist ?? [] as $item) {
            $label = trim((string) (is_array($item) ? ($item['label'] ?? '') : $item));
            $feature = is_array($item) ? ($item['feature'] ?? null) : null;

            if ($label === '' || ($room !== null && $feature !== null && $features !== [] && ! in_array($feature, $features, true))) {
                continue;
            }

            $items[] = $label;
        }

        return $items;
    }

    /**
     * @return BelongsTo<TaskCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(TaskCategory::class, 'task_category_id');
    }

    /**
     * @return BelongsTo<Department, $this>
     */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /**
     * @return HasMany<DutyAssignment, $this>
     */
    public function duties(): HasMany
    {
        return $this->hasMany(DutyAssignment::class);
    }
}
