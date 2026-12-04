<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * TV-04: the tiles on the TV home screen. Which ones show, and their order, are set in admin.
 */
enum TvTile: string
{
    case Entertainment = 'entertainment';
    case Requests = 'requests';
    case Food = 'food';
    case Messages = 'messages';
    case MyStay = 'my_stay';
    case CheckOut = 'check_out';
    case LodgeInfo = 'lodge_info';
    case WiFi = 'wifi';
    case News = 'news';

    public function label(): string
    {
        return match ($this) {
            self::Entertainment => 'Entertainment',
            self::Requests => 'Reception & Requests',
            self::Food => 'Order Food',
            self::Messages => 'Messages',
            self::MyStay => 'My Stay',
            self::CheckOut => 'Check Out',
            self::LodgeInfo => 'Lodge Info',
            self::WiFi => 'Wi-Fi',
            self::News => 'News & Events',
        };
    }

    /** Tiles that only make sense while a guest is checked in to the room. */
    public function needsStay(): bool
    {
        return in_array($this, [self::Requests, self::Food, self::Messages, self::MyStay, self::CheckOut], true);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
