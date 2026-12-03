<?php

declare(strict_types=1);

/*
 * MAIL-06: the Email Centre's AI assistant. It is switched on, and its API key entered, by the Administrator
 * on Settings → AI assistant; nothing here makes paid calls by itself.
 */
return [

    /* anthropic (real calls once switched on and a key is entered) or fake (tests: canned replies, no calls). */
    'driver' => env('AI_DRIVER', 'anthropic'),

    'endpoint' => 'https://api.anthropic.com/v1/messages',

    'api_version' => '2026-10-21',

    'timeout_seconds' => 60,

    /*
     * Models staff can choose, with the provider's list prices in US dollars per million tokens
     * (checked 2026-12-03). Thinking tokens are billed as output.
     */
    'models' => [
        'claude-haiku-5-5' => ['label' => 'Claude Haiku 5.5 (fastest, cheapest)', 'input' => 0.10, 'output' => 0.50],
        'claude-sonnet-5-5' => ['label' => 'Claude Sonnet 5.5 (better writing)', 'input' => 2.00, 'output' => 10.00],
        'claude-opus-5-5' => ['label' => 'Claude Opus 5.5 (most capable, dearest)', 'input' => 4.00, 'output' => 20.00],
    ],

    'default_quick_model' => 'claude-haiku-5-5',

    'default_writing_model' => 'claude-sonnet-5-5',

    /* Owner gets an email when this share of the monthly cap is used. */
    'cap_alert_percent' => 80,

    /* At most this many new conversations are sorted after one mailbox check (only if "sort new emails" is on). */
    'sort_per_check' => 10,

];
