<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Room;
use App\Models\RoomInspection;
use App\Models\User;
use App\Support\RoomInspectionChecklist;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RoomInspection>
 */
class RoomInspectionFactory extends Factory
{
    public function definition(): array
    {
        $results = [];

        foreach (RoomInspectionChecklist::items() as $key => $item) {
            $results[] = ['key' => $key, ...$item, 'result' => RoomInspectionChecklist::OK, 'note' => null, 'urgent' => false];
        }

        return [
            'room_id' => Room::factory(),
            'inspector_id' => User::factory(),
            'inspected_at' => now(),
            'results' => $results,
            'attention_count' => 0,
            'notes' => null,
        ];
    }
}
