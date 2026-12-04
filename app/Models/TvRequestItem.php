<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\GuestRequestType;
use App\Enums\TaskType;
use Database\Factories\TvRequestItemFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * TV-10: one line of the request menu on the room TVs (e.g. "Towels", up to 4). Each becomes a GuestRequest of
 * the mapped type, and a Task too when a task type is set (room cleaning, maintenance). The starting items are
 * DEMO, set by the owner's decision of 3 Dec 2026; an admin edits or switches them off.
 */
#[Fillable(['category', 'name', 'request_type', 'task_type', 'max_quantity', 'is_enabled', 'is_demo', 'sort_order'])]
class TvRequestItem extends Model
{
    /** @use HasFactory<TvRequestItemFactory> */
    use HasFactory;

    public const MAX_QUANTITY = 10;

    protected function casts(): array
    {
        return [
            'request_type' => GuestRequestType::class,
            'task_type' => TaskType::class,
            'max_quantity' => 'integer',
            'is_enabled' => 'boolean',
            'is_demo' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @param  Builder<TvRequestItem>  $query
     */
    public function scopeOnMenu(Builder $query): void
    {
        $query->where('is_enabled', true)->orderBy('sort_order')->orderBy('id');
    }
}
