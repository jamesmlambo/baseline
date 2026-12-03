<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A group of task definitions in the catalogue, e.g. Housekeeping, Laundry, Maintenance (WFM-08).
 * Management can add their own.
 */
#[Fillable(['name', 'sort_order'])]
class TaskCategory extends Model
{
    /**
     * @return HasMany<TaskDefinition, $this>
     */
    public function definitions(): HasMany
    {
        return $this->hasMany(TaskDefinition::class);
    }
}
