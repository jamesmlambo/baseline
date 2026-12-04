<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Requests\Tv\MaintenancePinRequest;
use App\Services\SmartTv\TvSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\RateLimiter;

/**
 * TV-07: checks the maintenance PIN typed on a TV. Five wrong PINs lock that TV's maintenance mode for 15 minutes;
 * every opening and every wrong PIN is in the activity log. The PIN itself is never sent back or logged.
 */
class MaintenanceController extends Controller
{
    public const MAX_WRONG = 5;

    public const LOCK_SECONDS = 900;

    public function __construct(private readonly TvSettings $settings) {}

    public function unlock(MaintenancePinRequest $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $key = 'tv-maintenance:'.$device->id;

        if (! $this->settings->hasMaintenancePin()) {
            return new JsonResponse(['error' => 'no_pin'], 423);
        }

        if (RateLimiter::tooManyAttempts($key, self::MAX_WRONG)) {
            return new JsonResponse(['error' => 'locked', 'retry_after' => RateLimiter::availableIn($key)], 429);
        }

        if (! $this->settings->maintenancePinMatches((string) $request->validated('pin'))) {
            RateLimiter::hit($key, self::LOCK_SECONDS);
            activity('smart_tv')->performedOn($device)->log('Wrong TV maintenance PIN');

            return new JsonResponse(['error' => 'wrong_pin', 'attempts_left' => max(0, self::MAX_WRONG - RateLimiter::attempts($key))], 422);
        }

        RateLimiter::clear($key);
        activity('smart_tv')->performedOn($device)->log('TV maintenance mode opened');

        return new JsonResponse(['ok' => true]);
    }
}
