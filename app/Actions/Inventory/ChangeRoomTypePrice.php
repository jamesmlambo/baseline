<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Models\AccommodationType;
use App\Models\SeasonalRate;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * INV-09: change a room type's nightly price, either for a period (first night to last night) or from today
 * until changed again (the standard price). A price for a period wins over any other price on those nights:
 * other periods are shortened, split or removed around it. Bookings already made keep the price they were
 * booked at; only new quotes and bookings use the change.
 */
class ChangeRoomTypePrice
{
    public function handle(AccommodationType $type, Money $price, CarbonImmutable $firstNight, ?CarbonImmutable $lastNight, User $by, ?CarbonImmutable $today = null): ?SeasonalRate
    {
        if (! $by->can('create', SeasonalRate::class)) {
            throw new AuthorizationException('Only management can change prices.');
        }

        $today ??= CarbonImmutable::today('Africa/Johannesburg');
        $firstNight = CarbonImmutable::parse($firstNight->toDateString(), 'Africa/Johannesburg');

        if ($price->cents <= 0) {
            throw new InvalidArgumentException('Enter a price above zero.');
        }

        if ($firstNight->lessThan($today)) {
            throw new InvalidArgumentException('A price change cannot start in the past.');
        }

        if ($lastNight === null) {
            if (! $firstNight->equalTo($today)) {
                throw new InvalidArgumentException('A change "until changed" starts today. For a later start, choose the last night too.');
            }

            $old = $type->base_nightly_rate_cents;
            $type->forceFill(['base_nightly_rate_cents' => $price])->save();

            activity('inventory')->performedOn($type)->causedBy($by)->event('price_changed')
                ->withProperties(['from' => $old?->cents, 'to' => $price->cents])
                ->log("Standard price of {$type->name} changed to {$price->format()} a night");

            return null;
        }

        $lastNight = CarbonImmutable::parse($lastNight->toDateString(), 'Africa/Johannesburg');

        if ($lastNight->lessThan($firstNight)) {
            throw new InvalidArgumentException('The last night must be on or after the first night.');
        }

        return DB::transaction(function () use ($type, $price, $firstNight, $lastNight, $by): SeasonalRate {
            $overlapping = SeasonalRate::query()
                ->where('accommodation_type_id', $type->id)
                ->whereDate('starts_on', '<=', $lastNight->toDateString())
                ->whereDate('ends_on', '>=', $firstNight->toDateString())
                ->lockForUpdate()
                ->get();

            foreach ($overlapping as $other) {
                $before = $other->starts_on->lessThan($firstNight);
                $after = $other->ends_on->greaterThan($lastNight);

                if ($before && $after) {
                    $originalEnd = $other->ends_on;
                    $other->update(['ends_on' => $firstNight->subDay()->toDateString()]);
                    SeasonalRate::query()->create([
                        'accommodation_type_id' => $type->id,
                        'name' => $other->name,
                        'starts_on' => $lastNight->addDay()->toDateString(),
                        'ends_on' => $originalEnd->toDateString(),
                        'nightly_rate_cents' => $other->nightly_rate_cents,
                        'min_nights' => $other->min_nights,
                    ]);
                } elseif ($before) {
                    $other->update(['ends_on' => $firstNight->subDay()->toDateString()]);
                } elseif ($after) {
                    $other->update(['starts_on' => $lastNight->addDay()->toDateString()]);
                } else {
                    $other->delete();
                }
            }

            $rate = SeasonalRate::query()->create([
                'accommodation_type_id' => $type->id,
                'name' => 'Price change',
                'starts_on' => $firstNight->toDateString(),
                'ends_on' => $lastNight->toDateString(),
                'nightly_rate_cents' => $price,
            ]);

            activity('inventory')->performedOn($type)->causedBy($by)->event('price_changed')
                ->withProperties(['to' => $price->cents, 'first_night' => $firstNight->toDateString(), 'last_night' => $lastNight->toDateString()])
                ->log("{$type->name}: {$price->format()} a night from {$firstNight->format('j M Y')} to {$lastNight->format('j M Y')}");

            return $rate;
        });
    }

    /**
     * Stop a price for a period: removed if it has not started, otherwise it ends last night.
     */
    public function end(SeasonalRate $rate, User $by, ?CarbonImmutable $today = null): void
    {
        if (! $by->can('delete', $rate)) {
            throw new AuthorizationException('Only management can change prices.');
        }

        $today ??= CarbonImmutable::today('Africa/Johannesburg');

        if ($rate->ends_on->lessThan($today)) {
            throw new InvalidArgumentException('This price has already ended.');
        }

        if ($rate->starts_on->greaterThanOrEqualTo($today)) {
            $rate->delete();
        } else {
            $rate->update(['ends_on' => $today->subDay()->toDateString()]);
        }

        activity('inventory')->performedOn($rate->accommodationType)->causedBy($by)->event('price_change_ended')
            ->log("{$rate->accommodationType->name}: price {$rate->nightly_rate_cents->format()} ended");
    }
}
