<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * TV-01: how the guest screen reaches the TV: an app on a smart TV itself, a box on HDMI or a stick on HDMI.
 */
enum TvInstallType: string
{
    case BuiltIn = 'built_in';
    case Box = 'box';
    case Stick = 'stick';

    public function label(): string
    {
        return match ($this) {
            self::BuiltIn => 'Built into the TV (Google TV / Android TV)',
            self::Box => 'Box on HDMI',
            self::Stick => 'Stick on HDMI',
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
