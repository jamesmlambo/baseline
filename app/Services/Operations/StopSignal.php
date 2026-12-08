<?php

declare(strict_types=1);

namespace App\Services\Operations;

/**
 * A shutdown request for a never-ending command. The signal handler and the loop share this one object, so the
 * loop always sees the request (a copied boolean inside an arrow function never changed).
 */
final class StopSignal
{
    private bool $requested = false;

    public function request(): void
    {
        $this->requested = true;
    }

    public function requested(): bool
    {
        return $this->requested;
    }
}
