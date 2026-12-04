<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

/**
 * MP-05: the stored answer to an API request sent with an Idempotency-Key. Pruned after 48 hours.
 *
 * @property int $id
 * @property int $user_id
 * @property string $key
 * @property string $method
 * @property string $path
 * @property string $request_hash
 * @property ?int $status_code
 * @property ?string $response_body
 */
class ApiIdempotencyKey extends Model
{
    use Prunable;

    public const KEEP_HOURS = 48;

    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status_code' => 'integer'];
    }

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return static::query()->where('created_at', '<', now()->subHours(self::KEEP_HOURS));
    }
}
