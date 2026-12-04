<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StaffDevicePlatform;
use App\Models\StaffDevice;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A staff phone without a token; sign in through the API (or `SignInStaffDevice`) to get one.
 *
 * @extends Factory<StaffDevice>
 */
class StaffDeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'platform' => StaffDevicePlatform::Android,
            'name' => 'Test phone '.fake()->unique()->numberBetween(1, 99999),
            'app_version' => '0.1.0',
        ];
    }
}
