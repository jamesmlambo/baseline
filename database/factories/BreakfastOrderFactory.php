<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Booking;
use App\Models\BreakfastOrder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BreakfastOrder>
 */
class BreakfastOrderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'served_on' => now('Africa/Johannesburg')->addDay()->toDateString(),
            'plates' => [['starter' => 'Oats', 'bread' => 'Brown toast', 'eggs' => 'Omelette', 'fruit' => 'Apple', 'meats' => ['Bacon strip', 'Pork vienna']]],
            'notes' => null,
            'source' => BreakfastOrder::SOURCE_LINK,
            'submitted_at' => now(),
        ];
    }
}
