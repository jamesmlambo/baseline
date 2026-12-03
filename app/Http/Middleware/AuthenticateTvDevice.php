<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\TvDevice;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * TV-03, TV-21: every device API call carries the device's own token (Bearer). Revoked, unpaired and disabled
 * devices are refused. The device is put on the request; everything after this works only from its room.
 */
final class AuthenticateTvDevice
{
    public const ATTRIBUTE = 'tv_device';

    /** "Last seen" is written at most this often, not on every poll. */
    private const SEEN_EVERY_SECONDS = 30;

    public function handle(Request $request, Closure $next): Response
    {
        if (app()->isProduction() && ! $request->secure()) {
            return new JsonResponse(['error' => 'https_required'], 403);
        }

        $token = (string) $request->bearerToken();
        $device = $token !== '' ? TvDevice::findByToken($token) : null;

        if ($device === null || $device->token_hash === null || $device->revoked_at !== null) {
            return new JsonResponse(['error' => 'unpaired'], 401);
        }

        if ($device->disabled_at !== null) {
            return new JsonResponse(['error' => 'disabled'], 403);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(now()->subSeconds(self::SEEN_EVERY_SECONDS))) {
            $device->forceFill(['last_seen_at' => now()])->saveQuietly();
        }

        $request->attributes->set(self::ATTRIBUTE, $device);

        return $next($request);
    }

    public static function device(Request $request): TvDevice
    {
        $device = $request->attributes->get(self::ATTRIBUTE);

        abort_unless($device instanceof TvDevice, 401);

        return $device;
    }
}
