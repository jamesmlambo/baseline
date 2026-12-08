<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Hosts a test database may live on: this machine, or the throwaway PostgreSQL that GitHub Actions starts.
     */
    private const array LOCAL_DATABASE_HOSTS = ['127.0.0.1', 'localhost', '::1', 'postgres'];

    /**
     * QA-01: tests wipe their database, so they refuse to start against anything but a local test database, and
     * any outside web request a test did not fake is refused instead of sent.
     */
    protected function refreshApplication(): void
    {
        parent::refreshApplication();

        $connection = (array) config('database.connections.'.config('database.default'));
        $database = (string) ($connection['database'] ?? '');
        $host = (string) ($connection['host'] ?? '');

        if (! str_ends_with($database, '_testing') || ! in_array($host, self::LOCAL_DATABASE_HOSTS, true) || filled($connection['url'] ?? null)) {
            throw new RuntimeException("Tests refuse to run against database [{$database}] on host [{$host}]: only a local database ending in _testing is allowed.");
        }

        Http::preventStrayRequests();
    }
}
