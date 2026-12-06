<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

use App\Enums\StockMovementReason;
use App\Models\StockItem;
use App\Models\User;
use App\Services\Housekeeping\StockLedger;
use Illuminate\Validation\Rule;

/**
 * MP-08 / HK-09: stock on hand, and recording stock received, used or damaged, as on the staff website's Stock, with
 * the same StockLedger rules. Corrections stay with managers in /admin.
 */
final class StockScreen extends StaffAppScreen
{
    /** @var array<string, string> what a worker may record, with the web's button names */
    private const REASONS = [
        'used' => 'Used',
        'received' => 'Received',
        'damaged' => 'Damaged / lost',
    ];

    public function __construct(private readonly StockLedger $ledger) {}

    public function key(): string
    {
        return 'stock';
    }

    public function build(User $user): StaffScreen
    {
        $items = StockItem::query()->where('is_active', true)->withSum('movements', 'quantity')->orderBy('name')->get();
        $low = $items->filter(fn (StockItem $item): bool => $item->isLow())->count();

        return (new StaffScreen('Stock'))
            ->stats([
                ['label' => 'Items', 'value' => (string) $items->count()],
                ['label' => 'Running low', 'value' => (string) $low, 'tone' => $low > 0 ? 'urgent' : null],
            ])
            ->list($items->map(fn (StockItem $item): array => [
                'id' => (string) $item->getKey(),
                'title' => $item->name,
                'subtitle' => $item->category,
                'meta' => $item->onHand().' '.$item->unit,
                'badge' => $item->isLow() ? ['label' => 'Low', 'tone' => 'urgent'] : null,
                'icon' => 'archive-box',
                'actions' => $user->can('recordMovement', $item) ? [StaffScreen::button('record', 'Record stock', [
                    StaffScreen::field('reason', 'What happened', 'select', required: true, options: self::REASONS, value: 'used'),
                    StaffScreen::field('quantity', 'Quantity', 'number', required: true, help: 'On hand: '.$item->onHand().' '.$item->unit),
                    StaffScreen::field('note', 'Note', 'text'),
                ])] : [],
            ])->all(), empty: 'No stock items yet.');
    }

    public function handle(User $user, string $action, ?string $item, array $values): string
    {
        if ($action !== 'record') {
            $this->refuse();
        }

        $stock = StockItem::query()->where('is_active', true)->find($item) ?? $this->refuse('That stock item was not found.');
        $data = $this->validate($values, [
            'reason' => ['required', Rule::in(array_keys(self::REASONS))],
            'quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        return $this->attempt(
            fn () => $this->ledger->record($stock, StockMovementReason::from($data['reason']), (int) $data['quantity'], $user, filled($data['note'] ?? null) ? $data['note'] : null),
            'Stock updated',
        );
    }
}
