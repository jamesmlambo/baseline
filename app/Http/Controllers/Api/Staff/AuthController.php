<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Staff;

use App\Actions\Staff\RevokeStaffDevice;
use App\Actions\Staff\SignInStaffDevice;
use App\Enums\StaffDevicePlatform;
use App\Exceptions\StaffSignInRefused;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateStaffDevice;
use App\Http\Requests\Staff\StaffSignInRequest;
use App\Http\Resources\Staff\V1\StaffDeviceResource;
use App\Http\Resources\Staff\V1\StaffUserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * MP-01: staff API v1 sign-in, "who am I" and sign-out. The rules are in SignInStaffDevice and RevokeStaffDevice.
 */
class AuthController extends Controller
{
    public function signIn(StaffSignInRequest $request, SignInStaffDevice $signIn): JsonResponse
    {
        try {
            $result = $signIn->handle(
                $request->string('email')->toString(),
                $request->string('password')->toString(),
                $request->input('code'),
                $request->input('recovery_code'),
                [
                    'platform' => StaffDevicePlatform::from($request->input('device.platform')),
                    'name' => $request->input('device.name'),
                    'app_version' => $request->input('device.app_version'),
                    'os_version' => $request->input('device.os_version'),
                    'push_token' => $request->input('device.push_token'),
                ],
            );
        } catch (StaffSignInRefused $refused) {
            return new JsonResponse(['error' => $refused->error, 'message' => $refused->getMessage()], $refused->status);
        }

        $request->attributes->set(AuthenticateStaffDevice::ATTRIBUTE, $result['device']);

        return new JsonResponse([
            'token' => $result['token'],
            'user' => StaffUserResource::make($result['device']->user->load('roles'))->resolve($request),
            'device' => StaffDeviceResource::make($result['device'])->resolve($request),
        ], 201);
    }

    public function me(Request $request): JsonResponse
    {
        return new JsonResponse([
            'user' => StaffUserResource::make($request->user()->load('roles'))->resolve($request),
            'device' => StaffDeviceResource::make(AuthenticateStaffDevice::device($request))->resolve($request),
        ]);
    }

    /**
     * EMP-01: this person's own approved photo, for the app's avatar (the web uses the staff.photo route).
     */
    public function photo(Request $request): StreamedResponse
    {
        $photo = $request->user()->employee?->getFirstMedia('photo');

        abort_if($photo === null, 404);

        return Storage::disk($photo->disk)->response($photo->getPathRelativeToRoot(), null, [
            'Content-Type' => $photo->mime_type,
            'Cache-Control' => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function signOut(Request $request, RevokeStaffDevice $revoke): Response
    {
        $revoke->handle(AuthenticateStaffDevice::device($request), $request->user());

        return response()->noContent();
    }
}
