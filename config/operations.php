<?php

declare(strict_types=1);

/*
 * OPS-MEM: memory monitoring. The server is small, so anything heavy is written to the log with its name.
 */
return [

    'memory' => [
        // A page or API call that used this much is logged (0 switches it off).
        'web_warn_mb' => (int) env('MEMORY_WEB_WARN_MB', 64),

        // A scheduled task that pushed the scheduler to this much is logged (0 switches it off). The scheduler
        // itself starts at about 65 MB.
        'console_warn_mb' => (int) env('MEMORY_CONSOLE_WARN_MB', 96),

        // Work this long is logged too: a scheduled task over a minute overlaps the next scheduler run.
        'slow_seconds' => (int) env('MEMORY_SLOW_SECONDS', 45),

        // A never-ending process (mail:listen) stops itself at this size so it is started fresh (0 = never).
        'recycle_mb' => (int) env('MEMORY_RECYCLE_MB', 160),

        // How often a never-ending process writes its size to the log.
        'report_minutes' => (int) env('MEMORY_REPORT_MINUTES', 60),
    ],

    'images' => [
        // OPS-MEM: the largest picture (width x height) opened in full. Opening costs about 5 bytes a pixel, so
        // 12 million pixels is about 60 MB. A bigger one is shrunk without opening it in full, or refused; it is never kept uncleaned.
        'max_pixels' => (int) env('IMAGE_MAX_PIXELS', 12_000_000),

        // A picture over this is refused outright, with a plain message, whatever software is installed.
        'refuse_pixels' => (int) env('IMAGE_REFUSE_PIXELS', 80_000_000),
    ],

    // The test copy of the site only: all three are set in the staging environment's hosting settings, nowhere else.
    /*
     | MP-01: a staff phone that has not used the app for this many days is signed out and must sign in again.
     | This also ends sign-ins a phone could never report (signed out with no signal, then wiped). 0 switches it off.
     */
    'staff_devices' => [
        'idle_days' => (int) env('STAFF_DEVICE_IDLE_DAYS', 60),
    ],

    'staging' => [
        'enabled' => (bool) env('STAGING_SITE', false),
        // Asked for by the browser before any page is shown (user name: staging).
        'access_password' => env('STAGING_ACCESS_PASSWORD'),
        // Shared by the made-up staff accounts the staging seeder creates.
        'account_password' => env('STAGING_ACCOUNT_PASSWORD'),
        // Optional. The authenticator-app secret (base32) for the made-up staging administrator, so the admin panel's
        // two-step sign-in can be tested with real codes. Never set on the live site, where each person enrols themself.
        'admin_authenticator_secret' => env('STAGING_ADMIN_AUTHENTICATOR_SECRET'),
        // R4-07: the name of the staging site's own database. The staging seeder runs only when the database it is
        // really connected to has exactly this name, so a wrong switch or a wrong connection cannot seed another one.
        'database' => env('STAGING_DATABASE'),
    ],

];
