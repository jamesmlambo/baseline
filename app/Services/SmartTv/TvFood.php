<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\GuestRequestStatus;
use App\Enums\GuestRequestType;
use App\Enums\KitchenTicketStatus;
use App\Models\Booking;
use App\Models\GuestRequest;
use App\Models\KitchenTicket;
use App\Models\MenuCategoryRule;
use App\Models\MenuItem;
use App\Models\TvDevice;
use App\Services\Portal\GuestRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * TV-12: ordering food from the room TV. The menu, prices, availability and ordering hours are the guest portal's;
 * an order goes through the portal's own `orderMeal`, so it reaches the same kitchen screen and, when charged to
 * the room, is billed once when delivered (never on the TV). Each order carries an idempotency key, so a retry
 * after a dropped connection never makes a second order.
 */
final class TvFood
{
    public const MAX_NOTE_LENGTH = 200;

    public function __construct(private readonly GuestRequests $requests) {}

    /**
     * @return array{menu: list<array<string, mixed>>, orders: list<array<string, mixed>>, max_items: int}
     */
    public function payload(Booking $stay): array
    {
        $items = MenuItem::query()->available()->get();
        $closed = MenuCategoryRule::closedAmong($items->pluck('category')->unique()->values()->all(), CarbonImmutable::now());

        return [
            'menu' => $items->map(function (MenuItem $item) use ($closed): array {
                $rule = $closed[$item->category] ?? null;

                return [
                    'id' => $item->id,
                    'category' => $item->category,
                    'name' => $item->name,
                    'description' => $item->description,
                    'allergens' => $item->allergens,
                    'price' => $item->price_cents->format(),
                    'price_cents' => $item->price_cents->cents,
                    'orderable' => $rule === null,
                    'closed_note' => $rule !== null ? "{$item->category} orders are taken between {$rule->windowLabel()}." : null,
                ];
            })->values()->all(),
            'orders' => $this->orders($stay),
            'max_items' => GuestRequests::MAX_ITEMS_PER_ORDER,
        ];
    }

    /**
     * @param  array<int, int>  $quantities  menu item id => quantity
     * @return array{request: GuestRequest, created: bool}
     */
    public function order(TvDevice $device, Booking $stay, array $quantities, ?string $note, bool $chargeToRoom, string $key): array
    {
        $idempotencyKey = 'tv-'.$device->id.'-'.$key;
        $existing = GuestRequest::query()->where('idempotency_key', $idempotencyKey)->first();

        if ($existing !== null) {
            return ['request' => $this->sameStay($existing, $stay), 'created' => false];
        }

        $note = $note !== null && trim($note) !== '' ? mb_substr(trim($note), 0, self::MAX_NOTE_LENGTH) : null;

        try {
            $request = DB::transaction(fn (): GuestRequest => $this->requests->orderMeal($stay, $quantities, $note, $chargeToRoom, [
                'room_id' => $device->room_id,
                'source' => GuestRequest::SOURCE_TV,
                'tv_device_id' => $device->id,
                'idempotency_key' => $idempotencyKey,
            ]));
        } catch (QueryException $exception) {
            // Two copies of the same order arrived together: the first one won.
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            return ['request' => $this->sameStay(GuestRequest::query()->where('idempotency_key', $idempotencyKey)->firstOrFail(), $stay), 'created' => false];
        }

        return ['request' => $request, 'created' => true];
    }

    /**
     * The stay's food orders, newest first, with where the kitchen is with each.
     *
     * @return list<array<string, mixed>>
     */
    public function orders(Booking $stay): array
    {
        $orders = GuestRequest::query()->where('booking_id', $stay->id)->where('type', GuestRequestType::Meal)->latest('id')->limit(10)->get();
        $tickets = KitchenTicket::query()->whereIn('guest_request_id', $orders->pluck('id'))->get()->keyBy('guest_request_id');

        return $orders->map(fn (GuestRequest $order): array => $this->orderData($order, $tickets[$order->id] ?? null))->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    public function orderData(GuestRequest $order, ?KitchenTicket $ticket = null): array
    {
        $ticket ??= KitchenTicket::query()->where('guest_request_id', $order->id)->first();

        return [
            'id' => $order->id,
            'items' => collect((array) $order->items)->map(fn (array $item): string => $item['quantity'].' × '.$item['name'])->values()->all(),
            'total' => $order->total_cents?->format(),
            'charge_to_room' => (bool) $order->charge_to_room,
            'status' => $this->statusFor($order, $ticket),
            'open' => $order->status->isOpen() && ($ticket === null || $ticket->status->isOpen()),
            'at' => $order->created_at->setTimezone(TvHome::TIMEZONE)->format('H:i'),
        ];
    }

    /**
     * What the guest sees: Sent to the kitchen, Being prepared, On its way, Delivered or Cancelled.
     */
    public function statusFor(GuestRequest $order, ?KitchenTicket $ticket): string
    {
        if ($order->status === GuestRequestStatus::Cancelled || $ticket?->status === KitchenTicketStatus::Cancelled) {
            return 'Cancelled';
        }

        if ($order->status === GuestRequestStatus::Done) {
            return 'Delivered';
        }

        return match ($ticket?->status) {
            KitchenTicketStatus::Preparing => 'Being prepared',
            KitchenTicketStatus::Ready => 'On its way',
            KitchenTicketStatus::Delivered => 'Delivered',
            default => 'Sent to the kitchen',
        };
    }

    private function sameStay(GuestRequest $request, Booking $stay): GuestRequest
    {
        if ($request->booking_id !== $stay->id) {
            throw new InvalidArgumentException('That order belongs to another stay.');
        }

        return $request;
    }
}
