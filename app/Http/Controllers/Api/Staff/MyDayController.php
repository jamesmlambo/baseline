<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateStaffDevice;
use App\Services\Notifications\DeviceAlerts;
use App\Services\Staff\MyDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * MP-02: the staff home card (DASH-01) and the alert check (NOTIF-01) for the apps.
 */
class MyDayController extends Controller
{
    public function show(Request $request, MyDay $day): JsonResponse
    {
        return new JsonResponse(['my_day' => $day->summary($request->user())]);
    }

    /**
     * New alerts since this device last asked; the first call only remembers what is waiting.
     */
    public function alerts(Request $request, DeviceAlerts $alerts): JsonResponse
    {
        return new JsonResponse($alerts->check(AuthenticateStaffDevice::device($request)));
    }
}
