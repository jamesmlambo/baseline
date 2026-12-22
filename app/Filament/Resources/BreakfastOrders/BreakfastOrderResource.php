<?php

declare(strict_types=1);

namespace App\Filament\Resources\BreakfastOrders;

use App\Enums\BookingSource;
use App\Filament\Resources\Bookings\BookingResource;
use App\Filament\Resources\BreakfastOrders\Pages\ListBreakfastOrders;
use App\Models\BreakfastOrder;
use App\Support\BillTo;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\HtmlString;
use UnitEnum;

/**
 * Reception's list of custom breakfasts (client, 22 Dec 2026), one row per room per morning, tomorrow first.
 * Anyone staying may order; reception checks the order against what the booking paid for.
 */
class BreakfastOrderResource extends Resource
{
    protected static ?string $model = BreakfastOrder::class;

    protected static string|BackedEnum|null $navigationIcon = 'phosphor-coffee-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'Front desk';

    protected static ?string $navigationLabel = 'Breakfast orders';

    protected static ?int $navigationSort = 5;

    public static function getNavigationBadge(): ?string
    {
        $tomorrow = BreakfastOrder::query()->whereDate('served_on', CarbonImmutable::now('Africa/Johannesburg')->addDay()->toDateString())->count();

        return $tomorrow > 0 ? (string) $tomorrow : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Breakfast orders for tomorrow';
    }

    public static function table(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['booking.activeBookingRooms.room', 'booking.extras', 'booking.guest']))
            ->defaultSort('served_on')
            ->columns([
                TextColumn::make('served_on')->label('Morning')->date('D j M')->sortable(),
                TextColumn::make('room')->label('Room')->weight('bold')
                    ->state(fn (BreakfastOrder $record): string => $record->booking->activeBookingRooms->map(fn ($room): ?string => $room->room?->name)->filter()->implode(', ') ?: '—'),
                TextColumn::make('booking.lead_guest_name')->label('Guest')
                    ->url(fn (BreakfastOrder $record): string => BookingResource::getUrl('view', ['record' => $record->booking]))
                    ->description(fn (BreakfastOrder $record): ?string => self::companyOrAgency($record)),
                TextColumn::make('plates')->label('Breakfasts')->wrap()
                    ->state(fn (BreakfastOrder $record): HtmlString => new HtmlString(collect($record->plateSummaries())
                        ->map(fn (string $plate, int $index): string => '<strong>'.($index + 1).'.</strong> '.e($plate))
                        ->implode('<br>'))),
                TextColumn::make('notes')->label('Exclusions / requests')->wrap()->placeholder('—'),
                TextColumn::make('paid')->label('Guests paid for')->wrap()
                    ->state(fn (BreakfastOrder $record): string => self::paidFor($record)),
                TextColumn::make('submitted_at')->label('Sent')->since()
                    ->description(fn (BreakfastOrder $record): string => match ($record->source) {
                        BreakfastOrder::SOURCE_TV => 'from the TV',
                        BreakfastOrder::SOURCE_PORTAL => 'from the guest portal',
                        default => 'from the breakfast link',
                    }),
            ])
            ->filters([
                Filter::make('morning')
                    ->schema([DatePicker::make('served_on')->label('Morning')->default(fn (): string => CarbonImmutable::now('Africa/Johannesburg')->addDay()->toDateString())])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['served_on'] ?? null) ? $query->whereDate('served_on', $data['served_on']) : $query)
                    ->indicateUsing(fn (array $data): ?string => filled($data['served_on'] ?? null) ? 'Morning: '.CarbonImmutable::parse($data['served_on'])->format('D j M') : null),
            ]);
    }

    /**
     * Breakfast lines on the booking, e.g. "Breakfast × 4", or a note that none was paid for.
     */
    public static function paidFor(BreakfastOrder $record): string
    {
        $lines = $record->booking->extras->filter(fn ($extra): bool => str_contains(mb_strtolower((string) $extra->description), 'breakfast'));
        $guests = $record->booking->activeBookingRooms->sum(fn ($room): int => (int) $room->adults + (int) $room->children);

        return ($lines->isEmpty() ? 'No breakfast on the booking' : $lines->map(fn ($extra): string => "{$extra->description} × {$extra->quantity}")->implode(', '))
            ." · {$guests} staying";
    }

    private static function companyOrAgency(BreakfastOrder $record): ?string
    {
        $company = BillTo::fromGuest($record->booking->guest)?->companyName;
        $agency = in_array($record->booking->source, [BookingSource::BookingCom, BookingSource::LekkeSlaap], true) ? $record->booking->source->label() : null;

        return collect([$company, $agency])->filter()->implode(' · ') ?: null;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBreakfastOrders::route('/'),
        ];
    }
}
