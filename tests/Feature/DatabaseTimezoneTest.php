<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;

/**
 * Opens a fresh connection as if the database server ran on UTC (as Laravel Cloud's does).
 *
 * @param  array<string, mixed>  $overrides
 */
function connectionOnUtcServer(array $overrides = []): string
{
    putenv('PGTZ=UTC');
    config(['database.connections.utc_server' => array_merge(config('database.connections.pgsql'), $overrides)]);
    DB::purge('utc_server');

    return (string) DB::connection('utc_server')->selectOne("select current_setting('TimeZone') as zone")->zone;
}

afterEach(function (): void {
    DB::purge('utc_server');
    putenv('PGTZ');
});

it('reads saved times as South African time even when the database server runs on UTC', function (): void {
    expect(connectionOnUtcServer(['timezone' => null]))->toBe('UTC')
        ->and(connectionOnUtcServer())->toBe('Africa/Johannesburg')
        ->and(config('database.connections.pgsql.timezone'))->toBe(config('app.timezone'));

    $saved = DB::connection('utc_server')->selectOne("select ('2026-12-06 16:52:00'::timestamptz at time zone 'UTC')::text as utc")->utc;
    expect($saved)->toBe('2026-12-06 14:52:00');
});
