<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\GuestRequestType;
use App\Models\TvRequestItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TvRequestItem>
 */
class TvRequestItemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'category' => 'Housekeeping',
            'name' => 'Towels',
            'request_type' => GuestRequestType::Towels,
            'task_type' => null,
            'max_quantity' => 4,
            'is_enabled' => true,
            'is_demo' => false,
            'sort_order' => 10,
        ];
    }
}
