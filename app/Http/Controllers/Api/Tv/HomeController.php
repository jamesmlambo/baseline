<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Requests\Tv\HeartbeatRequest;
use App\Services\SmartTv\TvHome;
use App\Services\SmartTv\TvSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * TV-04, TV-05, TV-06: the home screen for this device's room, and the device's heartbeat.
 */
class HomeController extends Controller
{
    public function __construct(private readonly TvHome $home, private readonly TvSettings $settings) {}

    public function show(Request $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request)->loadMissing('room');

        return new JsonResponse($this->home->payload($device), 200, ['Cache-Control' => 'no-store']);
    }

    public function heartbeat(HeartbeatRequest $request): JsonResponse
    {
        $device = $this->home->heartbeat(AuthenticateTvDevice::device($request), $request->validated());

        return new JsonResponse([
            'ok' => true,
            'operating_mode' => $device->operating_mode->value,
            'poll_seconds' => $this->settings->pollSeconds(),
        ]);
    }
}
