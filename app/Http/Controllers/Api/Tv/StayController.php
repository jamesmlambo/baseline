<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Requests\Tv\StoreTvStayActionRequest;
use App\Services\SmartTv\TvGuestServices;
use App\Services\SmartTv\TvHome;
use App\Services\SmartTv\TvStay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * TV-13: My Stay for the checked-in stay in this TV's room: dates, the bill, the pay-on-your-phone code, and the
 * actions that email the statement or ask reception for more nights or a late checkout.
 */
class StayController extends Controller
{
    public function __construct(
        private readonly TvHome $home,
        private readonly TvStay $stays,
        private readonly TvGuestServices $services,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $stay = $this->home->stayFor($device);

        if ($stay === null) {
            return $this->noStay();
        }

        return new JsonResponse($this->stays->payload($device, $stay), 200, ['Cache-Control' => 'no-store']);
    }

    public function act(StoreTvStayActionRequest $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $stay = $this->home->stayFor($device);

        if ($stay === null || ! hash_equals($this->home->stayKey($device, $stay), (string) $request->validated('stay_key'))) {
            return $this->noStay();
        }

        $action = (string) $request->validated('action');
        $key = (string) $request->validated('idempotency_key');

        try {
            if ($action === 'email_statement') {
                $this->stays->emailStatement($device, $stay, $key);

                return new JsonResponse(['message' => 'Your statement is on its way to the email address on your booking.']);
            }

            $asked = $this->stays->askReception($device, $stay, $action, $request->validated('nights') !== null ? (int) $request->validated('nights') : null, $key);
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => 'refused', 'message' => $exception->getMessage()], 422);
        }

        return new JsonResponse([
            'message' => 'Reception has your request and will confirm with you.',
            'request' => $this->services->requestData($asked['request']),
        ], $asked['created'] ? 201 : 200);
    }

    private function noStay(): JsonResponse
    {
        return new JsonResponse(['error' => 'no_stay', 'message' => 'This is only available while a guest is staying in the room.'], 409);
    }
}
