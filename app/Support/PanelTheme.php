<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Lodge@Nyala colours for the admin and staff panels (WEB-01), matching the public website.
 * Filament's automatic palette makes the forest green too bright, so the shades are set by hand.
 */
final class PanelTheme
{
    /**
     * Forest green from the logo; 600 is the website's lodge-700 and 700 its lodge-800.
     *
     * @return array<int, string>
     */
    public static function primary(): array
    {
        return [
            50 => '#f2f6f2',
            100 => '#e1eae2',
            200 => '#c4d5c6',
            300 => '#9db8a2',
            400 => '#729479',
            500 => '#52755b',
            600 => '#3f5c43',
            700 => '#31473a',
            800 => '#26352b',
            900 => '#1e2a22',
            950 => '#121a15',
        ];
    }
}
