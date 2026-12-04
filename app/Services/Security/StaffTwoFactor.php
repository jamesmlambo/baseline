<?php

declare(strict_types=1);

namespace App\Services\Security;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use SensitiveParameter;

/**
 * MP-01, SEC-03: the same two-factor sign-in for the staff API as for the web panels. It uses the secret and
 * recovery codes Filament keeps on the user, Filament's code check (a code is accepted once) and the same rule for
 * who must use it.
 */
final class StaffTwoFactor
{
    public function isSetUp(User $user): bool
    {
        return filled($user->getAppAuthenticationSecret());
    }

    /**
     * Admin panel users always need it (Filament requires it there for every user); other roles when the role says so.
     */
    public function isRequired(User $user): bool
    {
        return $user->requiresTwoFactor() || $user->canAccessPanel(Filament::getPanel('admin'));
    }

    public function verify(User $user, #[SensitiveParameter] ?string $code, #[SensitiveParameter] ?string $recoveryCode): bool
    {
        $check = AppAuthentication::make()->recoverable();

        if (filled($code)) {
            return $check->verifyCode((string) $code, $user->getAppAuthenticationSecret(), shouldPreventCodeReuse: true);
        }

        if (filled($recoveryCode)) {
            return $check->verifyRecoveryCode((string) $recoveryCode, $user);
        }

        return false;
    }
}
