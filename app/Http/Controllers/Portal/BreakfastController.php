<?php

declare(strict_types=1);

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\BreakfastOrder;
use App\Services\Portal\BreakfastOrders;
use App\Support\BreakfastMenu;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * The custom breakfast form (client, 22 Dec 2026), opened from a signed link: sent by WhatsApp, from the guest portal
 * or from the room TV's QR code. The signed link is the guest's key; no sign-in is needed.
 */
class BreakfastController extends Controller
{
    public function __construct(private readonly BreakfastOrders $orders) {}

    public function show(Request $request, int $booking): View
    {
        $stay = $this->stay($booking);
        $mornings = $this->orders->openMornings($stay);
        $existing = BreakfastOrder::query()->where('booking_id', $stay->id)->orderBy('served_on')->get()->keyBy(fn (BreakfastOrder $order): string => $order->served_on->toDateString());
        $morning = collect($mornings)->first(fn (CarbonImmutable $day): bool => $day->toDateString() === $request->query('morning')) ?? ($mornings[0] ?? null);
        $via = $this->via($request);

        return view('portal.breakfast', [
            'booking' => $stay,
            'room' => $stay->activeBookingRooms->first()?->room?->name,
            'sections' => BreakfastMenu::SECTIONS,
            'instruction' => BreakfastMenu::INSTRUCTION,
            'mornings' => $mornings,
            'morning' => $morning,
            'morningLinks' => collect($mornings)->mapWithKeys(fn (CarbonImmutable $day): array => [$day->toDateString() => $this->orders->linkFor($stay, $day->toDateString(), $via)]),
            'order' => $morning !== null ? $existing->get($morning->toDateString()) : null,
            'orders' => $existing,
            'guests' => $this->orders->guestsStaying($stay),
            'cutoff' => $morning !== null ? $this->orders->cutoffFor($morning) : null,
            'cutoffTime' => $this->orders->cutoffTime(),
            'formAction' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, int $booking): RedirectResponse
    {
        $stay = $this->stay($booking);
        $validated = $request->validate([
            'served_on' => ['required', 'date_format:Y-m-d'],
            'plates' => ['required', 'array', 'min:1', 'max:'.BreakfastOrders::MAX_PLATES],
            'plates.*' => ['array'],
            'notes' => ['nullable', 'string', 'max:'.BreakfastOrders::MAX_NOTE_LENGTH],
        ]);

        // Guest 1 always has breakfast; the others only when "Having breakfast" is ticked.
        $plates = collect($validated['plates'])->filter(fn (array $plate, int|string $index): bool => (int) $index === 0 || ($plate['include'] ?? null) === '1')
            ->map(fn (array $plate): array => array_diff_key($plate, ['include' => true]))
            ->values()->all();

        try {
            $order = $this->orders->submit($stay, $validated['served_on'], $plates, $validated['notes'] ?? null, $this->via($request));
        } catch (InvalidArgumentException $exception) {
            return back()->withInput()->withErrors(['plates' => $exception->getMessage()]);
        }

        return redirect()->to($this->orders->linkFor($stay, $order->served_on->toDateString(), $this->via($request)))
            ->with('status', 'Thank you! Your breakfast for '.$order->served_on->format('l j F').' has been sent to reception. You can change it until '.$this->orders->cutoffTime().' the evening before.');
    }

    /**
     * The guest portal's own way in: straight to the form for the signed-in stay.
     */
    public function fromPortal(Request $request): RedirectResponse
    {
        /** @var Booking $stay */
        $stay = $request->attributes->get('portal_booking');

        return redirect()->to($this->orders->linkFor($stay, via: BreakfastOrder::SOURCE_PORTAL));
    }

    private function stay(int $booking): Booking
    {
        return Booking::query()->with('activeBookingRooms.room')->findOrFail($booking);
    }

    private function via(Request $request): string
    {
        $via = (string) $request->query('via', BreakfastOrder::SOURCE_LINK);

        return in_array($via, BreakfastOrder::SOURCES, true) ? $via : BreakfastOrder::SOURCE_LINK;
    }
}
