<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MP-01: what a signed-in staff device is. Guest room TVs are not staff devices (they are `TvDevice`).
 */
enum StaffDevicePlatform: string
{
    case Android = 'android';
    case Ios = 'ios';
    case Windows = 'windows';
    case Web = 'web';

    public function label(): string
    {
        return match ($this) {
            self::Android => 'Android',
            self::Ios => 'iPhone / iPad',
            self::Windows => 'Windows',
            self::Web => 'Web',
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
