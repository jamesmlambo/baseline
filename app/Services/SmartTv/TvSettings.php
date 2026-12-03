<?php

declare(strict_types=1);

namespace App\Services\SmartTv;

use App\Enums\TvGreetingStyle;
use App\Enums\TvTile;
use App\Models\Setting;

/**
 * TV-04, TV-05: Smart TV settings, kept as `Setting` rows in group `tv` and edited on the Smart TV settings page.
 */
final class TvSettings
{
    public const GREETING_STYLE = 'tv.greeting_style';

    public const TILES = 'tv.tiles';

    public const BACKGROUND_PHOTOS = 'tv.background_photos';

    public const POLL_SECONDS = 'tv.poll_seconds';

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
     * @param  array{greeting_style: string, tiles: list<string>, background_photos: list<string>, poll_seconds: int}  $values
     */
    public function save(array $values): void
    {
        $this->put(self::GREETING_STYLE, 'TV greeting', TvGreetingStyle::from($values['greeting_style'])->value, 'string');
        $this->put(self::TILES, 'TV home screen tiles, in order', array_values(array_map(fn (string $tile): string => TvTile::from($tile)->value, $values['tiles'])), 'list');
        $this->put(self::BACKGROUND_PHOTOS, 'TV background photos', array_values($values['background_photos']), 'list');
        $this->put(self::POLL_SECONDS, 'TV checks the server every (seconds)', max(self::MIN_POLL_SECONDS, min(self::MAX_POLL_SECONDS, $values['poll_seconds'])), 'integer');
    }

    private function put(string $key, string $label, mixed $value, string $type): void
    {
        $setting = Setting::query()->firstOrNew(['key' => $key]);
        $setting->fill(['group' => 'tv', 'label' => $label, 'type' => $type, 'value' => $value, 'is_pending_client_decision' => false]);
        $setting->save();
    }
}
