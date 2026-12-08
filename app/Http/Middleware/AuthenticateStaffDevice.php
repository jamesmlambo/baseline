<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Actions\Staff\RevokeStaffDevice;
use App\Actions\Staff\SignInStaffDevice;
use App\Models\StaffDevice;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * MP-01: runs after `auth:sanctum` on every staff API call. The token must belong to a device that is still signed
 * in, and the login must still be active with a staff role, so deactivating someone locks out all their devices at
 * once. The device is put on the request.
 */
final class AuthenticateStaffDevice
{
    public const ATTRIBUTE = 'staff_device';

    /** "Last seen" is written at most this often. */
    private const SEEN_EVERY_SECONDS = 300;

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() && ! $request->secure()) {
            return new JsonResponse(['error' => 'https_required', 'message' => 'The staff API only works over HTTPS.'], 403);
        }

        $user = $request->user();
        $token = $user instanceof User ? $user->currentAccessToken() : null;
        $device = $token instanceof PersonalAccessToken
            ? StaffDevice::query()->where('personal_access_token_id', $token->getKey())->whereNull('revoked_at')->first()
            : null;

        // A phone whose owner is no longer staff, or that has not been used for a long time, is signed out for good
        // here: its token is removed and it stops getting alerts, instead of only being turned away each time.
        if ($device !== null && (! $user->canAccessPanel(Filament::getPanel('staff')) || self::leftUnused($device))) {
            app(RevokeStaffDevice::class)->handle($device, $user);
            $device = null;
        }

        if ($device === null || ! $token->can(SignInStaffDevice::ABILITY)) {
            return new JsonResponse(['error' => 'signed_out', 'message' => 'This device is signed out. Please sign in again.'], 401);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subSeconds(self::SEEN_EVERY_SECONDS))) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        $request->attributes->set(self::ATTRIBUTE, $device);

        return $next($request);
    }

    /** MP-01: a sign-in nobody has used for this long is treated as abandoned (a phone lost, sold or handed on). */
    private static function leftUnused(StaffDevice $device): bool
    {
        $days = (int) config('operations.staff_devices.idle_days');
        $lastUsed = $device->last_seen_at ?? $device->created_at;

        return $days > 0 && $lastUsed !== null && $lastUsed->lt(now()->subDays($days));
    }

    public static function device(Request $request): StaffDevice
    {
        $device = $request->attributes->get(self::ATTRIBUTE);

        abort_unless($device instanceof StaffDevice, 401);

        return $device;
    }
}
