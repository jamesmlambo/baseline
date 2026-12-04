<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Requests\Tv\StoreTvOrderRequest;
use App\Services\SmartTv\TvFood;
use App\Services\SmartTv\TvHome;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * TV-12: the room-service menu and food orders for the checked-in stay in this TV's room.
 */
class FoodController extends Controller
{
    public function __construct(
        private readonly TvHome $home,
        private readonly TvFood $food,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $stay = $this->home->stayFor(AuthenticateTvDevice::device($request));

        if ($stay === null) {
            return $this->noStay();
        }

        return new JsonResponse($this->food->payload($stay), 200, ['Cache-Control' => 'no-store']);
    }

    public function store(StoreTvOrderRequest $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $stay = $this->home->stayFor($device);

        if ($stay === null || ! hash_equals($this->home->stayKey($device, $stay), (string) $request->validated('stay_key'))) {
            return $this->noStay();
        }

        $quantities = [];
        foreach ((array) $request->validated('items') as $line) {
            $quantities[(int) $line['id']] = ($quantities[(int) $line['id']] ?? 0) + (int) $line['quantity'];
        }

        try {
            $placed = $this->food->order($device, $stay, $quantities, $request->validated('note'), (bool) $request->validated('charge_to_room'), (string) $request->validated('idempotency_key'), $request->validated('served_on'));
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => 'refused', 'message' => $exception->getMessage()], 422);
        }

        return new JsonResponse([
            'message' => 'Your order is with the kitchen.',
            'order' => $this->food->orderData($placed['request']),
        ], $placed['created'] ? 201 : 200);
    }

    private function noStay(): JsonResponse
    {
        return new JsonResponse(['error' => 'no_stay', 'message' => 'This is only available while a guest is staying in the room.'], 409);
    }
}
