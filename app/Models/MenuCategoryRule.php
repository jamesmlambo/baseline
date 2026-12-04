<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * When guests may order from a menu category (LSR-04). Either a daily window (e.g. 18:00–10:00; one that closes
 * before it opens runs overnight), or "order ahead": the guest chooses a day of their stay and orders for that day
 * close at [order_ahead_until] on that day (owner rule 5 Dec 2026: breakfast by 06:00 on the morning it is served).
 * Categories without a rule are always open.
 */
#[Fillable(['category', 'orders_open_at', 'orders_close_at', 'order_ahead_until', 'note'])]
class MenuCategoryRule extends Model
{
    use LogsActivity;

    public const TIMEZONE = 'Africa/Johannesburg';

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('menu')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }

    public function isOrderAhead(): bool
    {
        return $this->order_ahead_until !== null && $this->order_ahead_until !== '';
    }

    /**
     * Whether the daily window is open. A category ordered ahead is always open: what it allows is decided per day
     * by [serveDays].
     */
    public function isOpenAt(CarbonImmutable $at): bool
    {
        if ($this->isOrderAhead() || $this->orders_open_at === null || $this->orders_close_at === null) {
            return true;
        }

        $time = $at->setTimezone(self::TIMEZONE)->format('H:i');
        $open = substr((string) $this->orders_open_at, 0, 5);
        $close = substr((string) $this->orders_close_at, 0, 5);

        return $open <= $close
            ? $time >= $open && $time < $close
            : $time >= $open || $time < $close;
    }

    public function cutoffLabel(): string
    {
        return substr((string) $this->order_ahead_until, 0, 5);
    }

    public function windowLabel(): string
    {
        if ($this->isOrderAhead()) {
            return 'until '.$this->cutoffLabel().' on the day';
        }

        if ($this->orders_open_at === null || $this->orders_close_at === null) {
            return 'at any time';
        }

        return substr((string) $this->orders_open_at, 0, 5).'–'.substr((string) $this->orders_close_at, 0, 5);
    }

    /**
     * What guests are told about ordering from this category.
     */
    public function guestRule(): string
    {
        return $this->isOrderAhead()
            ? "Order {$this->category} ahead for any morning of your stay, by {$this->cutoffLabel()} on the day."
            : "{$this->category} orders are taken between {$this->windowLabel()}.";
    }

    /**
     * The days of [booking]'s stay that can still be ordered for, earliest first: the mornings after each night
     * (the day after arrival up to the departure day) whose cut-off has not passed at [now].
     *
     * @return list<CarbonImmutable>
     */
    public function serveDays(Booking $booking, CarbonImmutable $now): array
    {
        if (! $this->isOrderAhead()) {
            return [];
        }

        $now = $now->setTimezone(self::TIMEZONE);
        $cutoff = $this->cutoffLabel();
        $day = CarbonImmutable::parse($booking->arrival_date->toDateString(), self::TIMEZONE)->addDay();
        $last = CarbonImmutable::parse($booking->departure_date->toDateString(), self::TIMEZONE);
        $days = [];

        for (; $day->lte($last); $day = $day->addDay()) {
            if ($now->lt(CarbonImmutable::parse($day->toDateString().' '.$cutoff, self::TIMEZONE))) {
                $days[] = $day;
            }
        }

        return $days;
    }

    /**
     * Categories (from the given list) that cannot be ordered right now.
     *
     * @param  list<string>  $categories
     * @return array<string, MenuCategoryRule>
     */
    public static function closedAmong(array $categories, CarbonImmutable $at): array
    {
        return static::query()->whereIn('category', $categories)->get()
            ->reject(fn (MenuCategoryRule $rule): bool => $rule->isOpenAt($at))
            ->keyBy('category')
            ->all();
    }

    public static function dayLabel(CarbonImmutable $day): string
    {
        return $day->format('D j M');
    }
}
