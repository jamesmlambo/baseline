<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\RoomInspection;
use App\Models\RoomProblem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomProblem>
 */
class RoomProblemFactory extends Factory
{
    public function definition(): array
    {
        return [
            'found_in_id' => RoomInspection::factory(),
            'last_seen_in_id' => fn (array $attributes): int => $attributes['found_in_id'],
            'room_id' => fn (array $attributes): int => RoomInspection::query()->findOrFail($attributes['found_in_id'])->room_id,
            'item_key' => 'kettle',
            'section' => 'Tea and coffee station',
            'label' => 'Kettle is clean, inside and out',
            'note' => null,
            'is_urgent' => false,
            'found_at' => now(),
        ];
    }
}
