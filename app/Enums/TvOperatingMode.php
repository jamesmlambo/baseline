<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * TV-07: how firmly the guest screen holds the TV. Chosen per device from what the device can do, not its brand.
 */
enum TvOperatingMode: string
{
    /** A normal app: it comes back to our screen as far as the device allows. */
    case Compatibility = 'compatibility';

    /** Our app is the default Home app. */
    case Launcher = 'launcher';

    /** Device Owner with lock task, provisioned by ADB on a reset box without accounts. */
    case Managed = 'managed';

    public function label(): string
    {
        return match ($this) {
            self::Compatibility => 'Compatibility (normal app)',
            self::Launcher => 'Launcher (default Home app)',
            self::Managed => 'Managed (Device Owner, lock task)',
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
