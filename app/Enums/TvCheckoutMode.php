<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * TV-14: how a guest checks out from the room TV. Reception-approved (default): the TV asks reception, which checks
 * the guest out as usual. Automatic: the TV checks the guest out itself when nothing is owed and no order is open.
 */
enum TvCheckoutMode: string
{
    case Reception = 'reception';
    case Automatic = 'automatic';

    public function label(): string
    {
        return match ($this) {
            self::Reception => 'Reception approves (the TV asks reception)',
            self::Automatic => 'Automatic when nothing is owed and no order is open',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
