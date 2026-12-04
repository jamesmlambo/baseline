<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * MP-01: why the staff API refused a sign-in. `error` is a stable code for the apps; `message` is for people.
 */
class StaffSignInRefused extends RuntimeException
{
    public function __construct(public readonly string $error, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }

    public static function invalidCredentials(): self
    {
        return new self('invalid_credentials', 'That email address and password do not match an active staff login.');
    }

    public static function twoFactorRequired(): self
    {
        return new self('two_factor_required', 'Enter the 6-digit code from your authenticator app, or a recovery code.');
    }

    public static function invalidTwoFactorCode(): self
    {
        return new self('invalid_two_factor_code', 'That code is not right. Codes change every 30 seconds; try the current one.');
    }

    public static function twoFactorSetupRequired(): self
    {
        return new self('two_factor_setup_required', 'Your role needs two-factor sign-in. Set it up on the web first (your profile), then sign in here.', 403);
    }
}
