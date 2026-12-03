<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Features a room type can have (WFM-14), ticked per room type in the admin. Maintenance checks that need
 * a feature (e.g. kitchenette water) only apply to rooms whose type has it. A room type with no features
 * ticked yet gets every check, so nothing is skipped until management has configured it.
 */
enum RoomFeature: string
{
    case AirConditioner = 'air_conditioner';
    case EntranceSlidingDoor = 'entrance_sliding_door';
    case GlassSlidingDoor = 'glass_sliding_door';
    case Shower = 'shower';
    case ShowerDoor = 'shower_door';
    case FreestandingShower = 'freestanding_shower';
    case Bath = 'bath';
    case Kitchenette = 'kitchenette';
    case TowelRail = 'towel_rail';

    public function label(): string
    {
        return match ($this) {
            self::AirConditioner => 'Air conditioner',
            self::EntranceSlidingDoor => 'Entrance sliding door',
            self::GlassSlidingDoor => 'Glass sliding door with rubber seals (e.g. Family Luxury Room, Vista)',
            self::Shower => 'Shower',
            self::ShowerDoor => 'Shower door',
            self::FreestandingShower => 'Freestanding shower',
            self::Bath => 'Bath',
            self::Kitchenette => 'Kitchenette',
            self::TowelRail => 'Towel rail',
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
