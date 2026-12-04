<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\TvGreetingStyle;
use App\Enums\TvTile;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Hash;

/**
 * TV-04, TV-05, TV-07, TV-08: Smart TV settings, kept as `Setting` rows in group `tv` and edited on the Smart TV settings page.
 */
final class TvSettings
{
    public const GREETING_STYLE = 'tv.greeting_style';

    public const TILES = 'tv.tiles';

    public const BACKGROUND_PHOTOS = 'tv.background_photos';

    public const POLL_SECONDS = 'tv.poll_seconds';

    public const ENTERTAINMENT_APPS = 'tv.entertainment_apps';

    public const ENTERTAINMENT_OFF_ROOMS = 'tv.entertainment_off_rooms';

    public const MAINTENANCE_PIN = 'tv.maintenance_pin';

    /** TV-08: the official YouTube app for Android TV. Netflix and DStv are not offered (no commercial licence). */
    public const YOUTUBE_PACKAGE = 'com.google.android.youtube.tv';

    /** An Android package name, e.g. com.google.android.youtube.tv. */
    public const PACKAGE_PATTERN = '/^[a-zA-Z][a-zA-Z0-9_]*(\.[a-zA-Z][a-zA-Z0-9_]*)+$/';

    public const MIN_POLL_SECONDS = 15;

    public const MAX_POLL_SECONDS = 60;

    public function greetingStyle(): TvGreetingStyle
    {
        return TvGreetingStyle::tryFrom((string) Setting::get(self::GREETING_STYLE)) ?? TvGreetingStyle::TitleSurname;
    }

    /**
     * The tiles shown, in order. All tiles in the standard order until an admin changes it.
     *
     * @return list<TvTile>
     */
    public function tiles(): array
    {
        $stored = Setting::get(self::TILES);

        if (! is_array($stored)) {
            return TvTile::cases();
        }

        return array_values(array_unique(array_filter(array_map(fn (mixed $value): ?TvTile => TvTile::tryFrom((string) $value), $stored)), SORT_REGULAR));
    }

    /**
     * Paths on the public disk.
     *
     * @return list<string>
     */
    public function backgroundPhotos(): array
    {
        $stored = Setting::get(self::BACKGROUND_PHOTOS);

        return is_array($stored) ? array_values(array_filter($stored, fn (mixed $path): bool => is_string($path) && $path !== '')) : [];
    }

    public function pollSeconds(): int
    {
        $stored = Setting::get(self::POLL_SECONDS);

        return is_numeric($stored) ? max(self::MIN_POLL_SECONDS, min(self::MAX_POLL_SECONDS, (int) $stored)) : 20;
    }

    /**
     * TV-08: the apps the Entertainment tile offers, in order. YouTube until an admin changes it. A TV only shows
     * the ones it actually has installed.
     *
     * @return list<array{label: string, package: string}>
     */
    public function entertainmentApps(): array
    {
        $stored = Setting::get(self::ENTERTAINMENT_APPS);

        if (! is_array($stored)) {
            return [['label' => 'YouTube', 'package' => self::YOUTUBE_PACKAGE]];
        }

        return collect($stored)
            ->filter(fn (mixed $app): bool => is_array($app) && is_string($app['package'] ?? null) && preg_match(self::PACKAGE_PATTERN, $app['package']) === 1)
            ->map(fn (array $app): array => ['label' => trim((string) ($app['label'] ?? '')) ?: $app['package'], 'package' => $app['package']])
            ->unique('package')->values()->all();
    }

    /**
     * TV-08: rooms whose TVs do not offer Entertainment.
     *
     * @return list<int>
     */
    public function entertainmentOffRooms(): array
    {
        $stored = Setting::get(self::ENTERTAINMENT_OFF_ROOMS);

        return is_array($stored) ? array_values(array_unique(array_map('intval', array_filter($stored, 'is_numeric')))) : [];
    }

    public function entertainmentOnIn(?Room $room): bool
    {
        return $room !== null && ! in_array($room->id, $this->entertainmentOffRooms(), true);
    }

    /** TV-07: maintenance mode stays locked until an Administrator or the Owner sets a PIN. */
    public function hasMaintenancePin(): bool
    {
        return is_string(Setting::get(self::MAINTENANCE_PIN)) && Setting::get(self::MAINTENANCE_PIN) !== '';
    }

    public function maintenancePinMatches(string $pin): bool
    {
        $hash = Setting::get(self::MAINTENANCE_PIN);

        return is_string($hash) && $hash !== '' && Hash::check($pin, $hash);
    }

    /**
     * Only a hash is kept, and it stays out of the settings history (a short PIN's hash is easy to guess); the
     * history only says who changed it.
     */
    public function setMaintenancePin(string $pin, User $by): void
    {
        $setting = Setting::query()->firstOrNew(['key' => self::MAINTENANCE_PIN]);
        $setting->fill(['group' => 'tv', 'label' => 'TV maintenance PIN (hashed)', 'type' => 'string', 'value' => Hash::make($pin), 'is_pending_client_decision' => false]);
        $setting->disableLogging()->save();

        activity('smart_tv')->causedBy($by)->log('TV maintenance PIN changed');
    }

    /**
     * @param  array{greeting_style: string, tiles: list<string>, background_photos: list<string>, poll_seconds: int, entertainment_apps?: list<array{label: string, package: string}>, entertainment_off_rooms?: list<int>}  $values
     */
    public function save(array $values): void
    {
        $this->put(self::GREETING_STYLE, 'TV greeting', TvGreetingStyle::from($values['greeting_style'])->value, 'string');
        $this->put(self::TILES, 'TV home screen tiles, in order', array_values(array_map(fn (string $tile): string => TvTile::from($tile)->value, $values['tiles'])), 'list');
        $this->put(self::BACKGROUND_PHOTOS, 'TV background photos', array_values($values['background_photos']), 'list');
        $this->put(self::POLL_SECONDS, 'TV checks the server every (seconds)', max(self::MIN_POLL_SECONDS, min(self::MAX_POLL_SECONDS, $values['poll_seconds'])), 'integer');

        if (array_key_exists('entertainment_apps', $values)) {
            $apps = collect($values['entertainment_apps'])
                ->filter(fn (array $app): bool => preg_match(self::PACKAGE_PATTERN, $app['package']) === 1)
                ->map(fn (array $app): array => ['label' => mb_substr(trim($app['label']), 0, 40), 'package' => $app['package']])
                ->unique('package')->values()->all();
            $this->put(self::ENTERTAINMENT_APPS, 'TV entertainment apps, in order', $apps, 'list');
        }

        if (array_key_exists('entertainment_off_rooms', $values)) {
            $this->put(self::ENTERTAINMENT_OFF_ROOMS, 'Rooms without TV entertainment', array_values(array_unique(array_map('intval', $values['entertainment_off_rooms']))), 'list');
        }
    }

    private function put(string $key, string $label, mixed $value, string $type): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $setting->fill(['group' => 'tv', 'label' => $label, 'type' => $type, 'value' => $value, 'is_pending_client_decision' => false]);
        $setting->save();
    }
}
