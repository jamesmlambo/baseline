<?php

declare(strict_types=1);

return [
    /*
    | Online payment gateway (PAY-05). Only the "fake" driver exists until the client chooses
    | a provider (PEND-07). The fake driver refuses to run in production.
    */
    'gateway' => env('PAYMENT_GATEWAY', 'fake'),

    /*
    | Verify-5 N5-06: the fake gateway runs only where this is switched on by name, and never in production.
    | Left off, the website offers bank transfer only. Never set it on the live site.
    */
    'fake_allowed' => (bool) env('PAYMENT_FAKE_ALLOWED', false),

    'gateways' => [
        'fake' => [
            'secret' => env('FAKE_GATEWAY_SECRET'),
        ],
    ],
];
