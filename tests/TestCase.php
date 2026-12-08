<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Database\Events\ConnectionEstablished;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Hosts a test database may live on: this machine, or the throwaway PostgreSQL that GitHub Actions starts.
     */
    private const array LOCAL_DATABASE_HOSTS = ['127.0.0.1', 'localhost', '::1', 'postgres'];

    /**
     * Settings that decide whether a test could reach the outside world, and the only values allowed for each.
     * A test that needs another value sets it itself, after the application has started.
     *
     * @var array<string, list<mixed>>
     */
    private const array SAFE_SETTINGS = [
        'mail.default' => ['array', 'log'],
        'queue.default' => ['sync', 'null'],
        'broadcasting.default' => [null, 'null', 'log'],
        'mail_centre.fake_servers' => [true],
        'ai.driver' => ['fake'],
        'messaging.sms' => ['log', 'fake'],
        'messaging.whatsapp' => ['log', 'fake'],
        'payments.gateway' => ['fake'],
        'services.fcm.credentials_path' => [null, ''],
        'services.fcm.credentials_base64' => [null, ''],
    ];

    /**
     * QA-01: tests wipe their database, so they refuse to start against anything but a local test database; they
     * refuse to start unless email, text messages, push, the mailbox reader and the AI assistant are all set to
     * their stand-ins; and any outside web request a test did not fake is refused instead of sent.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        // Saved settings would silently replace the test settings from phpunit.xml.
        if ($this->app->configurationIsCached()) {
            throw new RuntimeException('Tests refuse to run with saved (cached) settings. Run "php artisan config:clear" first.');
        }

        if (! $this->app->environment('testing')) {
            throw new RuntimeException('Tests refuse to run outside the testing environment.');
        }

        self::refuseUnsafeDatabase((array) config('database.connections.'.config('database.default')));

        foreach (self::SAFE_SETTINGS as $key => $allowed) {
            if (! in_array(config($key), $allowed, true)) {
                throw new RuntimeException("Tests refuse to run with [{$key}] set to something that could reach a real service.");
            }
        }

        // Every connection is checked again at the moment it is opened: the default one, any other one a test or
        // the code under test asks for, and one whose settings were changed after the application started.
        Event::listen(ConnectionEstablished::class, function (ConnectionEstablished $event): void {
            self::refuseUnsafeDatabase($event->connection->getConfig());
        });

        Http::preventStrayRequests();
    }

    /**
     * @param  array<string, mixed>  $connection
     */
    public static function refuseUnsafeDatabase(array $connection): void
    {
        // R4-08: separate read and write servers each override the settings above them, so each is checked as the
        // connection it would really open.
        foreach (['read', 'write'] as $side) {
            if (is_array($connection[$side] ?? null)) {
                $overrides = array_is_list($connection[$side]) ? $connection[$side] : [$connection[$side]];

                foreach ($overrides as $override) {
                    self::refuseUnsafeDatabase(array_merge(array_diff_key($connection, ['read' => true, 'write' => true]), (array) $override));
                }
            }
        }

        $driver = (string) ($connection['driver'] ?? '');
        $database = (string) ($connection['database'] ?? '');
        $host = $connection['host'] ?? '';
        $hosts = is_array($host) ? $host : [$host];

        $local = $hosts !== [] && array_filter($hosts, fn (mixed $one): bool => ! in_array($one, self::LOCAL_DATABASE_HOSTS, true)) === [];

        if ($driver !== 'pgsql' || ! str_ends_with($database, '_testing') || ! $local || filled($connection['url'] ?? null)) {
            $shown = implode(', ', array_map(strval(...), $hosts));

            throw new RuntimeException("Tests refuse to run against database [{$database}] on host [{$shown}]: only a local PostgreSQL database ending in _testing is allowed.");
        }
    }
}
