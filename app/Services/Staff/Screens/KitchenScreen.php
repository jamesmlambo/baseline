<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Enums\KitchenTicketStatus;
use App\Models\KitchenTicket;
use App\Models\User;
use App\Services\Leisure\KitchenTickets;

/**
 * MP-08 / LSR-04: the kitchen queue, as on the staff website's Kitchen: open tickets oldest first, allergens in red,
 * and Start, Ready and Served through the same KitchenTickets rules. Reloads every 15 seconds like the web table.
 */
final class KitchenScreen extends StaffAppScreen
{
    private const OPEN = [KitchenTicketStatus::New, KitchenTicketStatus::Preparing, KitchenTicketStatus::Ready];

    public function __construct(private readonly KitchenTickets $tickets) {}

    public function key(): string
    {
        return 'kitchen';
    }

    public function build(User $user): StaffScreen
    {
        $open = KitchenTicket::query()->with('guestRequest')->whereIn('status', self::OPEN)->orderBy('created_at')->get();
        $count = fn (KitchenTicketStatus $status): int => $open->where('status', $status)->count();

        return (new StaffScreen('Kitchen'))
            ->refreshEvery(15)
            ->stats([
                ['label' => 'New', 'value' => (string) $count(KitchenTicketStatus::New), 'tone' => $count(KitchenTicketStatus::New) > 0 ? 'urgent' : null],
                ['label' => 'Preparing', 'value' => (string) $count(KitchenTicketStatus::Preparing)],
                ['label' => 'Ready', 'value' => (string) $count(KitchenTicketStatus::Ready), 'tone' => $count(KitchenTicketStatus::Ready) > 0 ? 'good' : null],
            ])
            ->list($open->map(fn (KitchenTicket $ticket): array => [
                'id' => (string) $ticket->getKey(),
                'title' => (string) $ticket->for_label,
                'subtitle' => collect([
                    implode(', ', array_map(fn (array $item): string => "{$item['quantity']} × {$item['name']}", $ticket->items ?? [])),
                    $ticket->notes,
                ])->filter()->implode(' · '),
                'warning' => filled($ticket->allergens) ? 'Allergens: '.$ticket->allergens : null,
                'meta' => $this->when($ticket),
                'badge' => ['label' => $ticket->status->label(), 'tone' => self::tone($ticket->status->color())],
                'icon' => 'fire',
                'highlight' => $ticket->status === KitchenTicketStatus::New,
                'actions' => $user->can('update', $ticket) ? $this->buttons($ticket) : [],
            ])->all(), empty: 'No open orders.');
    }

    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        $to = match ($action) {
            'preparing' => KitchenTicketStatus::Preparing,
            'ready' => KitchenTicketStatus::Ready,
            'delivered' => KitchenTicketStatus::Delivered,
            default => $this->refuse(),
        };
        $ticket = KitchenTicket::query()->whereIn('status', self::OPEN)->find($item) ?? $this->refuse('This order is no longer open.');

        // As on the web: an order from a guest request is served through that request, not from here.
        if ($to === KitchenTicketStatus::Delivered && $ticket->guest_request_id !== null) {
            $this->refuse('This order is served from its guest request.');
        }

        return $this->attempt(fn () => $this->tickets->advance($ticket, $to, $user), $to->label());
    }

    /**
     * The web's buttons for this ticket's status.
     *
     * @return list<array<string, mixed>>
     */
    private function buttons(KitchenTicket $ticket): array
    {
        return array_values(array_filter([
            $ticket->status === KitchenTicketStatus::New ? StaffScreen::button('preparing', 'Start', style: 'secondary') : null,
            in_array($ticket->status, [KitchenTicketStatus::New, KitchenTicketStatus::Preparing], true) ? StaffScreen::button('ready', 'Ready') : null,
            $ticket->status === KitchenTicketStatus::Ready && $ticket->guest_request_id === null ? StaffScreen::button('delivered', 'Served', style: 'secondary') : null,
        ]));
    }

    private function when(KitchenTicket $ticket): string
    {
        $ordered = $ticket->created_at->setTimezone('Africa/Johannesburg')->format('H:i');
        $wanted = $ticket->wanted_at ? 'for '.$ticket->wanted_at->setTimezone('Africa/Johannesburg')->format('D H:i') : $ticket->guestRequest?->servedOnLabel();

        return $wanted ? "{$ordered} · {$wanted}" : $ordered;
    }
}
