<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

it('QA-01 allows only a local PostgreSQL database whose name ends in _testing', function (array $connection, bool $allowed): void {
    $check = fn () => TestCase::refuseUnsafeDatabase($connection);

    $allowed ? expect($check)->not->toThrow(RuntimeException::class) : expect($check)->toThrow(RuntimeException::class, 'Tests refuse to run against database');
})->with([
    'the laptop test database' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing'], true],
    'the GitHub runner database' => [['driver' => 'pgsql', 'host' => 'postgres', 'database' => 'baselineCL_testing', 'url' => ''], true],
    'the working database' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL'], false],
    'a hosted database with a test-like name' => [['driver' => 'pgsql', 'host' => 'db.example.cloud', 'database' => 'app_testing'], false],
    'a connection address, which hides the real host' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing', 'url' => 'postgres://user@db.example.cloud/live'], false],
    'a list of hosts with one outside' => [['driver' => 'pgsql', 'host' => ['127.0.0.1', 'db.example.cloud'], 'database' => 'baselineCL_testing'], false],
    'no host at all' => [['driver' => 'pgsql', 'database' => 'baselineCL_testing'], false],
    'another kind of database' => [['driver' => 'mysql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing'], false],
    'VERIFY-4 R4-08 a separate read server outside this machine' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing', 'read' => ['host' => 'db.example.cloud']], false],
    'VERIFY-4 R4-08 a separate write server naming the working database' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing', 'write' => ['database' => 'baselineCL']], false],
    'VERIFY-4 R4-08 a list of read servers with one outside' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing', 'read' => [['host' => '127.0.0.1'], ['host' => 'db.example.cloud']]], false],
    'VERIFY-4 R4-08 a write server given as a connection address' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing', 'write' => ['url' => 'postgres://user@db.example.cloud/live']], false],
    'VERIFY-4 R4-08 read and write servers that are both the local test database' => [['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'baselineCL_testing', 'read' => ['host' => 'localhost'], 'write' => ['host' => '127.0.0.1']], true],
]);

it('QA-01 refuses a second connection, or a changed one, at the moment it is opened', function (): void {
    config(['database.connections.elsewhere' => [...config('database.connections.pgsql'), 'database' => 'baselineCL']]);

    expect(fn () => DB::connection('elsewhere')->select('select 1'))->toThrow(RuntimeException::class, 'Tests refuse to run against database [baselineCL]');

    // The same check does not get in the way of the test database itself.
    DB::purge();

    expect(DB::connection()->select('select 1 as one')[0]->one)->toBe(1);
});

it('QA-01 starts with every outside service set to its stand-in, and refuses a web request nobody faked', function (): void {
    expect(config('mail.default'))->toBe('array')
        ->and(config('queue.default'))->toBe('sync')
        ->and(config('mail_centre.fake_servers'))->toBeTrue()
        ->and(config('ai.driver'))->toBe('fake')
        ->and(config('payments.gateway'))->toBe('fake')
        ->and(config('messaging.sms'))->toBe('log')
        ->and(config('messaging.whatsapp'))->toBe('log')
        ->and(config('services.fcm.credentials_path'))->toBeEmpty()
        ->and(config('services.fcm.credentials_base64'))->toBeEmpty()
        ->and(app()->configurationIsCached())->toBeFalse()
        ->and(fn () => Http::get('https://example.com'))->toThrow(RuntimeException::class);
});

it('QA D-03 uses the sender address for backup notices when the backup address is left empty', function (): void {
    $config = (string) file_get_contents(config_path('backup.php'));

    // An empty line in .env gives an empty string, which the old form passed on instead of falling back.
    expect($config)->toContain("env('BACKUP_NOTIFY_EMAIL') ?: env('MAIL_FROM_ADDRESS'")
        ->and(config('backup.notifications.mail.to'))->not->toBeEmpty();
});
