<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Enums\StaffDevicePlatform;
use App\Exceptions\StaffSignInRefused;
use App\Models\StaffDevice;
use App\Models\User;
use App\Services\Notifications\PushAlerts;
use App\Services\Security\StaffTwoFactor;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use SensitiveParameter;

/**
 * MP-01: signs a staff member in on a phone, tablet or computer. Same rules as the web: an active login with a
 * staff role, the right password and, where needed, a two-factor code. Each device gets its own token, which the
 * app keeps; only its hash is stored.
 */
final class SignInStaffDevice
{
    /** The token's ability: everything in staff API v1 that the user's roles and policies allow. */
    public const ABILITY = 'staff:v1';

    public function __construct(private readonly StaffTwoFactor $twoFactor, private readonly PushAlerts $alerts, private readonly ClaimPushAddress $claim) {}

    /**
     * @param  array{platform: StaffDevicePlatform, name: string, app_version?: ?string, os_version?: ?string, push_token?: ?string}  $device
     * @return array{device: StaffDevice, token: string}
     */
    public function handle(
        string $email,
        #[SensitiveParameter] string $password,
        #[SensitiveParameter] ?string $code,
        #[SensitiveParameter] ?string $recoveryCode,
        array $device,
    ): array {
        $user = User::query()->whereRaw('lower(email) = ?', [mb_strtolower(trim($email))])->first();

        if ($user === null || ! Hash::check($password, $user->password) || ! $user->canAccessPanel(Filament::getPanel('staff'))) {
            throw StaffSignInRefused::invalidCredentials();
        }

        if ($this->twoFactor->isSetUp($user)) {
            if (blank($code) && blank($recoveryCode)) {
                throw StaffSignInRefused::twoFactorRequired();
            }

            if (! $this->twoFactor->verify($user, $code, $recoveryCode)) {
                throw StaffSignInRefused::invalidTwoFactorCode();
            }
        } elseif ($this->twoFactor->isRequired($user)) {
            throw StaffSignInRefused::twoFactorSetupRequired();
        }

        return DB::transaction(function () use ($user, $device): array {
            $staffDevice = StaffDevice::query()->create([
                'user_id' => $user->id,
                'platform' => $device['platform'],
                'name' => $device['name'],
                'app_version' => $device['app_version'] ?? null,
                'os_version' => $device['os_version'] ?? null,
                'push_token' => $device['push_token'] ?? null,
                'last_seen_at' => now(),
            ]);

            $token = $user->createToken('staff-device:'.$staffDevice->id, [self::ABILITY]);
            $staffDevice->forceFill(['personal_access_token_id' => $token->accessToken->getKey()])->save();
            $user->forceFill(['last_login_at' => now()])->saveQuietly();

            activity('staff_devices')->performedOn($staffDevice)->causedBy($user)
                ->withProperties(['platform' => $staffDevice->platform->value, 'name' => $staffDevice->name])
                ->log('Signed in on a staff device');

            if (filled($staffDevice->push_token)) {
                $this->claim->handle($staffDevice);
                $this->alerts->remember($user);
            }

            return ['device' => $staffDevice, 'token' => $token->plainTextToken];
        });
    }
}
