<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Exceptions\OutstandingBalanceException;
use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Requests\Tv\StoreTvCheckoutRequest;
use App\Services\SmartTv\TvCheckout;
use App\Services\SmartTv\TvHome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * TV-14, TV-15: whether this stay can check out from the TV, and the guest's checkout press. The TV shows
 * "checked out" only when this answers `checked_out: true`.
 */
class CheckoutController extends Controller
{
    public function __construct(
        private readonly TvHome $home,
        private readonly TvCheckout $checkout,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $stay = $this->home->stayFor(AuthenticateTvDevice::device($request));

        if ($stay === null) {
            return $this->noStay();
        }

        return new JsonResponse($this->checkout->payload($stay), 200, ['Cache-Control' => 'no-store']);
    }

    public function store(StoreTvCheckoutRequest $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $key = (string) $request->validated('idempotency_key');

        // A second copy of the same press gets the first answer, even though the stay has now ended.
        if (($answer = $this->checkout->replay($device, $key)) !== null) {
            return new JsonResponse($answer);
        }

        $stay = $this->home->stayFor($device);

        if ($stay === null || ! hash_equals($this->home->stayKey($device, $stay), (string) $request->validated('stay_key'))) {
            return $this->noStay();
        }

        try {
            $answer = $this->checkout->checkOut($device, $stay, $key, $request->validated('rating') !== null ? (int) $request->validated('rating') : null, $request->validated('comment'));
        } catch (OutstandingBalanceException|InvalidArgumentException $exception) {
            return new JsonResponse(['error' => 'refused', 'message' => $exception->getMessage()], 422);
        }

        return new JsonResponse($answer, $answer['checked_out'] ? 200 : 202);
    }

    private function noStay(): JsonResponse
    {
        return new JsonResponse(['error' => 'no_stay', 'message' => 'This is only available while a guest is staying in the room.'], 409);
    }
}
