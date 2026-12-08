<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\TvInstallType;
use App\Models\Room;
use App\Models\TvDevice;
use App\Models\TvPairingCode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * TV-02: pairing. A new TV asks for a code and shows it; staff type the code and choose the room in Smart TV →
 * Devices → Pair; the TV collects its token with the secret only it received. Codes last 10 minutes and are kept
 * only as hashes; the token is stored hashed on the device and handed over once.
 */
final class DevicePairing
{
    /** No 0/O, 1/I/L: easy to read off a TV across the room. */
    private const ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';

    public const CODE_LENGTH = 6;

    /**
     * @param  array<string, mixed>  $deviceInfo  what the TV reports about itself (make, model, Android version …)
     * @return array{pairing_id: string, code: string, secret: string, expires_at: CarbonImmutable}
     */
    public function start(array $deviceInfo): array
    {
        // Old codes are not kept beyond a day.
        TvPairingCode::query()->where('expires_at', '<', now()->subDay())->delete();

        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (TvPairingCode::query()->where('code_hash', TvPairingCode::hashCode($code))->exists());

        $secret = Str::random(64);
        $pairing = TvPairingCode::query()->create([
            'public_id' => (string) Str::uuid(),
            'code_hash' => TvPairingCode::hashCode($code),
            'secret_hash' => hash('sha256', $secret),
            'device_info' => self::cleanDeviceInfo($deviceInfo),
            'expires_at' => now()->addMinutes(TvPairingCode::VALID_MINUTES),
        ]);

        return ['pairing_id' => $pairing->public_id, 'code' => $code, 'secret' => $secret, 'expires_at' => $pairing->expires_at];
    }

    /** How long a paired TV has to collect its token (it asks every 5 seconds). */
    public const COLLECT_MINUTES = 2;

    /**
     * Staff pair the TV showing $code with a room. Throws when the code is unknown, expired or already used.
     */
    public function pair(string $code, Room $room, string $name, TvInstallType $installType, User $by): TvDevice
    {
        if (! $by->can('create', TvDevice::class)) {
            throw new AuthorizationException('You cannot pair TVs.');
        }

        return DB::transaction(function () use ($code, $room, $name, $installType, $by): TvDevice {
            /** @var TvPairingCode|null $pairing */
            $pairing = TvPairingCode::query()->where('code_hash', TvPairingCode::hashCode($code))->lockForUpdate()->first();

            if ($pairing === null || $pairing->isExpired() || $pairing->tv_device_id !== null || $pairing->attempts >= TvPairingCode::MAX_ATTEMPTS) {
                throw new InvalidArgumentException('That code is not valid. Check the code on the TV; it changes every 10 minutes.');
            }

            $info = $pairing->device_info ?? [];
            $token = Str::random(64);

            $device = TvDevice::query()->create([
                'room_id' => $room->id,
                'name' => mb_substr(trim($name), 0, 80),
                'install_type' => $installType,
                'make' => $info['make'] ?? null,
                'model' => $info['model'] ?? null,
                'android_version' => $info['android_version'] ?? null,
                'api_level' => $info['api_level'] ?? null,
                'app_version' => $info['app_version'] ?? null,
                'firmware' => $info['firmware'] ?? null,
            ]);
            $device->forceFill(['token_hash' => TvDevice::hashToken($token), 'token_issued_at' => now(), 'last_seen_at' => now()])->save();

            $pairing->forceFill([
                'tv_device_id' => $device->id,
                'token_ciphertext' => Crypt::encryptString($token),
                'paired_by' => $by->id,
                'paired_at' => now(),
            ])->save();

            activity('smart_tv')->performedOn($device)->causedBy($by)->withProperties(['room' => $room->name])->log('TV paired');

            return $device;
        });
    }

    /**
     * The TV asks whether it has been paired yet. The token is handed over once; after that the pairing is spent.
     *
     * @return array{status: 'waiting'|'paired'|'expired', token?: string, device_id?: int}
     */
    public function collect(string $pairingId, string $secret): array
    {
        return DB::transaction(function () use ($pairingId, $secret): array {
            /** @var TvPairingCode|null $pairing */
            $pairing = Str::isUuid($pairingId) ? TvPairingCode::query()->where('public_id', $pairingId)->lockForUpdate()->first() : null;

            if ($pairing === null || $pairing->collected_at !== null || $pairing->attempts >= TvPairingCode::MAX_ATTEMPTS) {
                return ['status' => 'expired'];
            }

            if (! hash_equals($pairing->secret_hash, hash('sha256', $secret))) {
                $pairing->increment('attempts');

                return ['status' => 'expired'];
            }

            if ($pairing->tv_device_id === null) {
                return $pairing->isExpired() ? ['status' => 'expired'] : ['status' => 'waiting'];
            }

            // The token waits only a short while after pairing. A TV that comes for it later gets nothing, and the
            // token that was never handed over stops working, so no usable device is left without an owner.
            if ($pairing->paired_at === null || $pairing->paired_at->lt(now()->subMinutes(self::COLLECT_MINUTES))) {
                $pairing->forceFill(['token_ciphertext' => null, 'collected_at' => now()])->save();
                TvDevice::query()->whereKey($pairing->tv_device_id)->update(['token_hash' => null, 'revoked_at' => now()]);

                return ['status' => 'expired'];
            }

            // A device switched off or cancelled between pairing and collection gets no token at all.
            if (TvDevice::query()->find($pairing->tv_device_id)?->canConnect() !== true) {
                $pairing->forceFill(['token_ciphertext' => null, 'collected_at' => now()])->save();

                return ['status' => 'expired'];
            }

            $token = Crypt::decryptString((string) $pairing->token_ciphertext);
            $pairing->forceFill(['token_ciphertext' => null, 'collected_at' => now()])->save();

            return ['status' => 'paired', 'token' => $token, 'device_id' => (int) $pairing->tv_device_id];
        });
    }

    /**
     * The token stops working at once; the TV goes back to showing a pairing code.
     */
    public function revoke(TvDevice $device, User $by, bool $removeFromRoom = false): void
    {
        if (! $by->can('update', $device)) {
            throw new AuthorizationException('You cannot change TVs.');
        }

        $device->forceFill(['token_hash' => null, 'revoked_at' => now(), 'room_id' => $removeFromRoom ? null : $device->room_id])->save();
        activity('smart_tv')->performedOn($device)->causedBy($by)->log($removeFromRoom ? 'TV unpaired and removed from its room' : 'TV token revoked');
    }

    public function setDisabled(TvDevice $device, bool $disabled, User $by): void
    {
        if (! $by->can('update', $device)) {
            throw new AuthorizationException('You cannot change TVs.');
        }

        $device->forceFill(['disabled_at' => $disabled ? now() : null])->save();
    }

    /**
     * Only plain, short technical values are kept from what a TV says about itself.
     *
     * @param  array<string, mixed>  $info
     * @return array<string, string|int>
     */
    public static function cleanDeviceInfo(array $info): array
    {
        $clean = [];

        foreach (['make' => 80, 'model' => 80, 'android_version' => 32, 'app_version' => 32, 'firmware' => 120] as $key => $maxLength) {
            if (isset($info[$key]) && is_scalar($info[$key]) && trim((string) $info[$key]) !== '') {
                $clean[$key] = mb_substr(trim((string) $info[$key]), 0, $maxLength);
            }
        }

        if (isset($info['api_level']) && is_numeric($info['api_level'])) {
            $clean['api_level'] = max(1, min(100, (int) $info['api_level']));
        }

        return $clean;
    }
}
