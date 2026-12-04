<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Actions\Staff\RevokeStaffDevice;
use App\Actions\Staff\UpdateStaffDevice;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateStaffDevice;
use App\Http\Requests\Staff\UpdateStaffDeviceRequest;
use App\Http\Resources\Staff\V1\StaffDeviceResource;
use App\Models\StaffDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * MP-01: a person's own signed-in devices: list them, update this one (version, push token), sign one out.
 */
class DeviceController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $devices = StaffDevice::query()
            ->where('user_id', $request->user()->id)
            ->whereNull('revoked_at')
            ->latest('last_seen_at')
            ->get();

        return new JsonResponse(['devices' => StaffDeviceResource::collection($devices)->resolve($request)]);
    }

    public function updateCurrent(UpdateStaffDeviceRequest $request, UpdateStaffDevice $update): JsonResponse
    {
        $device = $update->handle(AuthenticateStaffDevice::device($request), $request->validated());

        return new JsonResponse(['device' => StaffDeviceResource::make($device)->resolve($request)]);
    }

    public function destroy(Request $request, StaffDevice $device, RevokeStaffDevice $revoke): Response
    {
        // Someone else's device answers 404 here, so ids cannot be probed; admins revoke in the web admin.
        abort_unless($device->user_id === $request->user()->id, 404);
        Gate::authorize('revoke', $device);

        $revoke->handle($device, $request->user());

        return response()->noContent();
    }
}
