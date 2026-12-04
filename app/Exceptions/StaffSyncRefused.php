<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * MP-05: why the staff API could not bring an app's offline copy up to date. `error` is a stable code for the apps.
 */
class StaffSyncRefused extends RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly int $status)
    {
        parent::__construct($message);
    }

    public static function fullSyncNeeded(): self
    {
        return new self('full_sync_needed', 'This copy is too old to bring up to date. Load the full list again.', 410);
    }
}
