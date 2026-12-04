<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * MP-05: a tombstone — a record that left a person's list in the staff apps (a task reassigned to someone else or
 * deleted). Apps syncing with ?since= remove it. Pruned after 30 days; older syncs must reload the full list.
 *
 * @property int $id
 * @property int $user_id
 * @property string $kind
 * @property int $record_id
 * @property CarbonImmutable $removed_at
 */
class StaffSyncRemoval extends Model
{
    use Prunable;

    public const KEEP_DAYS = 30;

    public $timestamps = false;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['removed_at' => 'immutable_datetime', 'record_id' => 'integer'];
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('removed_at', '<', now()->subDays(self::KEEP_DAYS));
    }
}
