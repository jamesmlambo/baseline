<?php

declare(strict_types=1);

namespace App\Services\Staff\Screens;

/**
 * MP-08: the staff panel screens the apps can draw themselves. Adding a screen here is all it takes for every app to
 * show it natively; any feature without one still opens on the staff website.
 */
final class StaffAppScreens
{
    /** @var list<class-string<StaffAppScreen>> */
    private const SCREENS = [
        MyShiftsScreen::class,
        MyAttendanceScreen::class,
        MyLeaveScreen::class,
        MyDetailsScreen::class,
        StockScreen::class,
        InspectionsScreen::class,
        KitchenScreen::class,
        WhatIAmDoingScreen::class,
    ];

    public function find(string $key): ?StaffAppScreen
    {
        foreach (self::SCREENS as $class) {
            $screen = app($class);

            if ($screen->key() === $key) {
                return $screen;
            }
        }

        return null;
    }

    public function has(string $key): bool
    {
        return $this->find($key) !== null;
    }
}
