<?php

declare(strict_types=1);

return [
    /*
    | Online payment gateway (PAY-05): "payfast", or "fake" for development. The fake driver refuses to run in
    | production. PayFast is used only once its merchant ID, key and passphrase are all set.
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

        /*
        | PayFast. The sandbox (sandbox.payfast.co.za, no real money) is the default and is refused on the live site;
        | set PAYFAST_SANDBOX=false only with the lodge's own live merchant details. check_source_ip rejects
        | notifications from outside PayFast's published addresses; it may be turned off only away from production
        | (a laptop test replays notifications by hand).
        */
        'payfast' => [
            'merchant_id' => env('PAYFAST_MERCHANT_ID'),
            'merchant_key' => env('PAYFAST_MERCHANT_KEY'),
            'passphrase' => env('PAYFAST_PASSPHRASE'),
            'sandbox' => (bool) env('PAYFAST_SANDBOX', true),
            'check_source_ip' => (bool) env('PAYFAST_CHECK_SOURCE_IP', true) || env('APP_ENV') === 'production',

            /*
            | Test mode: while PayFast is not switched on for guests (PAYMENT_GATEWAY is not "payfast"), bookings made
            | with exactly this e-mail address may pay through PayFast, and are charged only R5 (PayFast's
            | minimum, PayfastGateway::TEST_AMOUNT_CENTS). Everyone else still sees bank transfer only. Remove it once the test has passed.
            */
            'test_email' => env('PAYFAST_TEST_EMAIL'),
        ],
    ],
];
