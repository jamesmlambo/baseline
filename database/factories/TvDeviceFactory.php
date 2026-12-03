<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\TvInstallType;
use App\Enums\TvOperatingMode;
use App\Models\Room;
use App\Models\TvDevice;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A paired test TV. `withToken()` returns the plain token for API calls in tests.
 *
 * @extends Factory<TvDevice>
 */
class TvDeviceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'name' => 'Test TV '.fake()->unique()->numberBetween(1, 99999),
            'make' => 'MECOOL',
            'model' => 'KM7 Plus',
            'android_version' => '11',
            'api_level' => 30,
            'app_version' => '0.1.0',
            'install_type' => TvInstallType::Box,
            'operating_mode' => TvOperatingMode::Compatibility,
        ];
    }

    /**
     * Gives the device a token; the plain token is passed to $receive.
     *
     * @param  callable(string): void  $receive
     */
    public function withToken(callable $receive): static
    {
        return $this->afterCreating(function (TvDevice $device) use ($receive): void {
            $token = Str::random(64);
            $device->forceFill(['token_hash' => TvDevice::hashToken($token), 'token_issued_at' => now()])->save();
            $receive($token);
        });
    }
}
