<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\TvInstallType;
use App\Enums\TvOperatingMode;
use Carbon\CarbonImmutable;
use Database\Factories\TvDeviceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * TV-01: a TV, box or stick that shows the guest screen in a room. Several per room are allowed. It holds only a
 * hashed, revocable token; replacing or moving a device never touches bookings, requests or money.
 */
#[Fillable(['room_id', 'name', 'make', 'model', 'android_version', 'api_level', 'app_version', 'firmware', 'install_type', 'hdmi_input', 'serial_number', 'asset_number', 'operating_mode', 'capabilities', 'notes'])]
#[Hidden(['token_hash'])]
class TvDevice extends Model
{
    /** @use HasFactory<TvDeviceFactory> */
    use HasFactory, LogsActivity;

    /** A device that has not been heard from for this long shows as offline. */
    public const ONLINE_MINUTES = 3;

    protected function casts(): array
    {
        return [
            'install_type' => TvInstallType::class,
            'operating_mode' => TvOperatingMode::class,
            'capabilities' => 'array',
            'api_level' => 'integer',
            'token_issued_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'disabled_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        // Never the token; not the frequent "last seen" and version reports either.
        return LogOptions::defaults()
            ->useLogName('smart_tv')
            ->logOnly(['name', 'room_id', 'install_type', 'operating_mode', 'hdmi_input', 'serial_number', 'asset_number', 'notes', 'revoked_at', 'disabled_at'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }

    /**
     * @return BelongsTo<Room, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function findByToken(string $token): ?self
    {
        if (strlen($token) < 40) {
            return null;
        }

        return static::query()->where('token_hash', self::hashToken($token))->first();
    }

    /** May this device use the API: paired, not revoked and not disabled. */
    public function canConnect(): bool
    {
        return $this->token_hash !== null && $this->revoked_at === null && $this->disabled_at === null;
    }

    public function isOnline(?CarbonImmutable $now = null): bool
    {
        return $this->last_seen_at !== null && $this->last_seen_at->greaterThan(($now ?? CarbonImmutable::now())->subMinutes(self::ONLINE_MINUTES));
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->revoked_at !== null || $this->token_hash === null => 'Unpaired',
            $this->disabled_at !== null => 'Disabled',
            $this->isOnline() => 'Online',
            default => 'Offline',
        };
    }

    /**
     * TV-07: the mode the TV last proved it is in, from its own heartbeat; null until it has reported.
     * Launcher needs Android to resolve Home to our app; Managed needs Device Owner with lock task allowed.
     */
    public function verifiedMode(): ?TvOperatingMode
    {
        $capabilities = (array) ($this->capabilities ?? []);

        if (! array_key_exists('is_home', $capabilities) && ! array_key_exists('device_owner', $capabilities)) {
            return null;
        }

        return match (true) {
            ($capabilities['device_owner'] ?? false) && ($capabilities['lock_task'] ?? false) => TvOperatingMode::Managed,
            (bool) ($capabilities['is_home'] ?? false) => TvOperatingMode::Launcher,
            default => TvOperatingMode::Compatibility,
        };
    }

    /**
     * TV-07: whether the selected mode is really working. A mode is never shown as working unless the TV reported it.
     */
    public function modeCheckLabel(): string
    {
        $verified = $this->verifiedMode();

        return match (true) {
            $verified === null => 'Not reported by the TV yet',
            $this->operating_mode === TvOperatingMode::Compatibility => 'Working',
            $this->operating_mode === TvOperatingMode::Managed && $verified === TvOperatingMode::Managed => 'Working',
            $this->operating_mode === TvOperatingMode::Launcher && $verified !== TvOperatingMode::Compatibility => 'Working',
            default => 'Selected, not active on the TV',
        };
    }

    public function modeCheckColor(): string
    {
        return match ($this->modeCheckLabel()) {
            'Working' => 'success',
            'Selected, not active on the TV' => 'danger',
            default => 'gray',
        };
    }

    public function statusColor(): string
    {
        return match ($this->statusLabel()) {
            'Online' => 'success',
            'Offline' => 'warning',
            default => 'gray',
        };
    }
}
