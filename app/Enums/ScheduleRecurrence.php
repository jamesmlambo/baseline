<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonImmutable;

/**
 * How long a published work schedule repeats (WFM-04). One choice only, so durations cannot contradict
 * each other. Custom choices use the schedule's recurrence count; "until a date" uses its end date.
 */
enum ScheduleRecurrence: string
{
    case OneWeek = 'one_week';
    case OneMonth = 'one_month';
    case TwoMonths = 'two_months';
    case ThreeMonths = 'three_months';
    case SixMonths = 'six_months';
    case TwelveMonths = 'twelve_months';
    case CustomWeeks = 'custom_weeks';
    case CustomMonths = 'custom_months';
    case UntilDate = 'until_date';
    case Indefinite = 'indefinite';

    public function label(): string
    {
        return match ($this) {
            self::OneWeek => 'One week only',
            self::OneMonth => 'Repeat for one month',
            self::TwoMonths => 'Repeat for two months',
            self::ThreeMonths => 'Repeat for three months',
            self::SixMonths => 'Repeat for six months',
            self::TwelveMonths => 'Repeat for twelve months',
            self::CustomWeeks => 'Repeat for a number of weeks',
            self::CustomMonths => 'Repeat for a number of months',
            self::UntilDate => 'Repeat until a date',
            self::Indefinite => 'Repeat until changed',
        };
    }

    public function needsCount(): bool
    {
        return $this === self::CustomWeeks || $this === self::CustomMonths;
    }

    /**
     * The last day the schedule applies, or null for "until changed".
     */
    public function lastDay(CarbonImmutable $from, ?int $count = null, ?CarbonImmutable $until = null): ?CarbonImmutable
    {
        return match ($this) {
            self::OneWeek => $from->addWeek()->subDay(),
            self::OneMonth => $from->addMonthNoOverflow()->subDay(),
            self::TwoMonths => $from->addMonthsNoOverflow(2)->subDay(),
            self::ThreeMonths => $from->addMonthsNoOverflow(3)->subDay(),
            self::SixMonths => $from->addMonthsNoOverflow(6)->subDay(),
            self::TwelveMonths => $from->addMonthsNoOverflow(12)->subDay(),
            self::CustomWeeks => $from->addWeeks(max(1, (int) $count))->subDay(),
            self::CustomMonths => $from->addMonthsNoOverflow(max(1, (int) $count))->subDay(),
            self::UntilDate => $until,
            self::Indefinite => null,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
