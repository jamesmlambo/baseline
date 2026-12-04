<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\TvGreetingStyle;
use App\Enums\TvTile;
use App\Models\Booking;
use App\Models\GuestMessage;
use App\Models\Setting;
use App\Models\TvDevice;
use App\Services\Portal\PortalAccess;
use Illuminate\Support\Facades\Storage;

/**
 * TV-04, TV-05, TV-06: what a TV shows on its home screen, worked out fresh on every call from the device's own
 * room. The stay is the checked-in booking on this room's active booking-room, so check-in, room moves,
 * extensions and checkout show by themselves. The only personal detail sent is the name in the greeting.
 */
final class TvHome
{
    public const TIMEZONE = 'Africa/Johannesburg';

    /** Capability flags a TV may report (TV-07). Anything else is ignored. */
    public const CAPABILITY_FLAGS = ['can_be_home', 'is_home', 'device_owner', 'lock_task', 'overlay_permission', 'play_services'];

    public function __construct(
        private readonly PortalAccess $portal,
        private readonly TvSettings $settings,
    ) {}

    public function stayFor(TvDevice $device): ?Booking
    {
        $room = $device->room;

        return $room !== null ? $this->portal->activeStayForRoom($room) : null;
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(TvDevice $device): array
    {
        $stay = $this->stayFor($device);
        $entertainment = $this->settings->entertainmentOnIn($device->room);
        // The Wi-Fi tile only shows once a network name is set (TV settings → Guest Wi-Fi).
        $hasWifi = app(TvInfo::class)->hasWifi();
        // The News tile only shows while the website has published (non-DEMO) posts.
        $hasNews = app(TvNews::class)->hasPosts();
        $lodgeName = (string) Setting::get('general.site_name', 'Lodge@Nyala');

        return [
            'server_time' => now()->setTimezone(self::TIMEZONE)->toIso8601String(),
            'timezone' => self::TIMEZONE,
            'poll_seconds' => $this->settings->pollSeconds(),
            'lodge' => [
                'name' => $lodgeName,
                'logo_url' => asset('images/logo.webp'),
            ],
            'device' => [
                'id' => $device->id,
                'name' => $device->name,
                'operating_mode' => $device->operating_mode->value,
            ],
            'room' => $device->room !== null ? ['name' => $device->room->name] : null,
            'occupied' => $stay !== null,
            // Changes whenever the stay in the room changes, so the TV knows to drop anything it kept from the last one.
            'stay_key' => $stay !== null ? $this->stayKey($device, $stay) : null,
            // TV-11: replies from reception the guest has not seen on the TV yet.
            'unread_messages' => $stay !== null ? GuestMessage::query()->where('booking_id', $stay->id)->where('direction', GuestMessage::OUT)->whereNull('guest_seen_at')->count() : 0,
            'greeting' => $this->greeting($stay, $lodgeName),
            'tiles' => collect($this->settings->tiles())
                ->reject(fn (TvTile $tile): bool => ($tile->needsStay() && $stay === null) || ($tile === TvTile::Entertainment && ! $entertainment) || ($tile === TvTile::WiFi && ! $hasWifi) || ($tile === TvTile::News && ! $hasNews))
                ->map(fn (TvTile $tile): array => ['key' => $tile->value, 'label' => $tile->label()])
                ->values()->all(),
            // TV-08: the TV offers only the ones it has installed, and hides the tile when it has none.
            'apps' => $entertainment ? $this->settings->entertainmentApps() : [],
            // TV-07: a TV only offers maintenance mode once a PIN is set.
            'maintenance_pin_set' => $this->settings->hasMaintenancePin(),
            'backgrounds' => array_map(fn (string $path): string => Storage::disk('public')->url($path), $this->settings->backgroundPhotos()),
        ];
    }

    /**
     * Changes whenever the stay in the room changes. Guest actions from the TV carry it, so an action meant for a
     * stay that has ended is refused (TV-10, TV-11).
     */
    public function stayKey(TvDevice $device, Booking $stay): string
    {
        return hash_hmac('sha256', 'stay:'.$stay->id.':room:'.$device->room_id, (string) config('app.key'));
    }

    public function greeting(?Booking $stay, string $lodgeName = 'Lodge@Nyala'): string
    {
        $generic = 'Welcome to '.$lodgeName;
        $guest = $stay?->guest;

        if ($guest === null) {
            return $generic;
        }

        $first = trim((string) $guest->first_name);
        $last = trim((string) $guest->last_name);
        $title = trim((string) $guest->title);

        return match ($this->settings->greetingStyle()) {
            TvGreetingStyle::NoName => $generic,
            TvGreetingStyle::FirstName => $first !== '' ? 'Welcome, '.$first : $generic,
            TvGreetingStyle::TitleSurname => match (true) {
                $title !== '' && $last !== '' => 'Welcome, '.$title.' '.$last,
                $first !== '' => 'Welcome, '.$first,
                default => $generic,
            },
        };
    }

    /**
     * TV-06: the TV says it is alive and what it is. Only technical facts are kept.
     *
     * @param  array<string, mixed>  $report
     */
    public function heartbeat(TvDevice $device, array $report): TvDevice
    {
        $info = DevicePairing::cleanDeviceInfo($report);
        $capabilities = [];

        foreach (self::CAPABILITY_FLAGS as $flag) {
            if (array_key_exists($flag, (array) ($report['capabilities'] ?? []))) {
                $capabilities[$flag] = (bool) $report['capabilities'][$flag];
            }
        }

        $packages = collect((array) ($report['capabilities']['installed_packages'] ?? []))
            ->filter(fn (mixed $package): bool => is_string($package) && preg_match('/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z0-9_]+)+$/', $package) === 1 && strlen($package) <= 120)
            ->unique()->take(30)->values()->all();
        $capabilities['installed_packages'] = $packages;

        $device->forceFill([...$info, 'capabilities' => $capabilities, 'last_seen_at' => now()])->save();

        return $device;
    }
}
