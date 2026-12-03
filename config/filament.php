<?php

declare(strict_types=1);

/*
 * Filament settings the app changes. Everything else keeps Filament's defaults
 * (vendor/filament/support/config/filament.php).
 */
return [

    /*
     * MAIL-05: the admin and staff panels connect to Reverb (Filament's own Echo client) only when Reverb is the
     * broadcaster, so open Email Centre pages refresh the moment new mail is saved.
     */
    'broadcasting' => env('BROADCAST_CONNECTION') === 'reverb' ? [
        'echo' => [
            'broadcaster' => 'reverb',
            'key' => env('REVERB_APP_KEY'),
            'wsHost' => env('REVERB_HOST'),
            'wsPort' => (int) env('REVERB_PORT', 80),
            'wssPort' => (int) env('REVERB_PORT', 443),
            'forceTLS' => env('REVERB_SCHEME', 'https') === 'https',
            'enabledTransports' => ['ws', 'wss'],
            'authEndpoint' => '/broadcasting/auth',
            'disableStats' => true,
        ],
    ] : [],

    'default_filesystem_disk' => env('FILESYSTEM_DISK', 'local'),

];
