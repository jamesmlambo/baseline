<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Tv;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AuthenticateTvDevice;
use App\Http\Requests\Tv\StoreTvMessageRequest;
use App\Http\Requests\Tv\StoreTvRequestRequest;
use App\Models\Booking;
use App\Models\TvDevice;
use App\Models\TvRequestItem;
use App\Services\SmartTv\TvGuestServices;
use App\Services\SmartTv\TvHome;
use App\Services\SmartTv\TvSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

/**
 * TV-10, TV-11: the request menu, requests and messages for the stay in this TV's room. Nothing works without a
 * checked-in stay, and an action meant for a stay that has ended (its stay key no longer matches) is refused.
 */
class GuestServicesController extends Controller
{
    public function __construct(
        private readonly TvHome $home,
        private readonly TvGuestServices $services,
        private readonly TvSettings $settings,
    ) {}

    public function requests(Request $request): JsonResponse
    {
        $stay = $this->home->stayFor(AuthenticateTvDevice::device($request));

        if ($stay === null) {
            return $this->noStay();
        }

        return new JsonResponse([
            'menu' => TvRequestItem::query()->onMenu()->get()
                ->map(fn (TvRequestItem $item): array => ['id' => $item->id, 'category' => $item->category, 'name' => $item->name, 'max_quantity' => $item->max_quantity])
                ->values()->all(),
            'notes' => $this->settings->requestNotes(),
            'requests' => $this->services->requests($stay),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function storeRequest(StoreTvRequestRequest $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $stay = $this->currentStay($device, (string) $request->validated('stay_key'));

        if ($stay === null) {
            return $this->noStay();
        }

        $item = TvRequestItem::query()->whereKey((int) $request->validated('item_id'))->where('is_enabled', true)->first();

        if ($item === null) {
            return new JsonResponse(['error' => 'not_on_menu', 'message' => 'That is no longer on the menu.'], 422);
        }

        try {
            $placed = $this->services->placeRequest($device, $stay, $item, (int) $request->validated('quantity'), $request->validated('note'), (string) $request->validated('idempotency_key'));
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => 'refused', 'message' => $exception->getMessage()], 422);
        }

        return new JsonResponse(['request' => $this->services->requestData($placed['request'])], $placed['created'] ? 201 : 200);
    }

    public function messages(Request $request): JsonResponse
    {
        $stay = $this->home->stayFor(AuthenticateTvDevice::device($request));

        if ($stay === null) {
            return $this->noStay();
        }

        return new JsonResponse([
            'presets' => $this->settings->messagePresets(),
            'messages' => $this->services->conversation($stay),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    public function storeMessage(StoreTvMessageRequest $request): JsonResponse
    {
        $device = AuthenticateTvDevice::device($request);
        $stay = $this->currentStay($device, (string) $request->validated('stay_key'));

        if ($stay === null) {
            return $this->noStay();
        }

        try {
            $sent = $this->services->sendMessage($device, $stay, (string) $request->validated('body'), (string) $request->validated('idempotency_key'));
        } catch (InvalidArgumentException $exception) {
            return new JsonResponse(['error' => 'refused', 'message' => $exception->getMessage()], 422);
        }

        return new JsonResponse(['message' => $this->services->messageData($sent['message'])], $sent['created'] ? 201 : 200);
    }

    /**
     * The checked-in stay in the TV's room, if the action was meant for it.
     */
    private function currentStay(TvDevice $device, string $stayKey): ?Booking
    {
        $stay = $this->home->stayFor($device);

        return $stay !== null && hash_equals($this->home->stayKey($device, $stay), $stayKey) ? $stay : null;
    }

    private function noStay(): JsonResponse
    {
        return new JsonResponse(['error' => 'no_stay', 'message' => 'This is only available while a guest is staying in the room.'], 409);
    }
}
