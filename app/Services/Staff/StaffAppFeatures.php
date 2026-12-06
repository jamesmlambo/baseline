<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\User;
use App\Services\Staff\Screens\StaffAppScreens;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Pages\Dashboard;
use Filament\Pages\Page;
use Filament\Resources\Resource as PanelResource;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Guard;
use Illuminate\Support\Facades\Auth;

/**
 * MP-07: what a person may use in the staff apps, read from the staff panel itself.
 *
 * Every page and resource in the /staff panel that this person can open becomes one feature, decided by that screen's
 * own access check (its roles and policies). So giving someone a role, or adding a new screen to the staff panel,
 * changes what their phone shows on its next refresh, with no app update. The app opens features it has a screen for
 * natively and opens the rest on the staff website. MP-08: "screen" is true when the app can draw it from
 * GET /features/{key}, with no app update.
 */
final class StaffAppFeatures
{
    /**
     * The staff panel draws Phosphor icons; the apps already know these icons by their earlier Heroicon names, so the
     * API keeps sending those and no app needs an update for the new look.
     *
     * @var array<string, string>
     */
    private const APP_ICON_NAMES = [
        'calendar-dots' => 'calendar-days',
        'chats-circle' => 'chat-bubble-left-right',
        'clipboard-text' => 'clipboard-document-list',
        'cooking-pot' => 'fire',
        'fingerprint' => 'finger-print',
        'package' => 'archive-box',
        'play-circle' => 'play-circle',
        'seal-check' => 'clipboard-document-check',
        'sun-horizon' => 'sun',
        'user-circle' => 'user-circle',
    ];

    public function __construct(private readonly StaffAppScreens $screens) {}

    /**
     * @return list<array{key: string, label: string, group: string|null, icon: string|null, url: string, screen: bool}>
     */
    public function for(User $user): array
    {
        $panel = Filament::getPanel('staff');
        $panelGuard = Auth::guard($panel->getAuthGuard());
        $previousPanel = Filament::getCurrentPanel();
        $previousUser = Auth::hasUser() ? Auth::user() : null;
        $previousPanelUser = $panelGuard->hasUser() ? $panelGuard->user() : null;

        // The screens check access through the staff panel and its own guard, so ask them as this person, in memory only.
        Filament::setCurrentPanel($panel);
        Auth::setUser($user);
        $panelGuard->setUser($user);

        try {
            $features = [];

            foreach ($panel->getResources() as $resource) {
                /** @var class-string<PanelResource> $resource */
                if ($resource::shouldRegisterNavigation() && $resource::canAccess()) {
                    $features[] = $this->feature($resource::getSlug($panel), $resource::getNavigationLabel(), $resource::getNavigationGroup(), $resource::getNavigationIcon(), $resource::getUrl(panel: 'staff'), $resource::getNavigationSort());
                }
            }

            foreach ($panel->getPages() as $page) {
                /** @var class-string<Page> $page */
                if (is_a($page, Dashboard::class, true) || ! $page::shouldRegisterNavigation() || ! $page::canAccess()) {
                    continue;
                }
                $features[] = $this->feature($page::getSlug($panel), $page::getNavigationLabel(), $page::getNavigationGroup(), $page::getNavigationIcon(), $page::getUrl(panel: 'staff'), $page::getNavigationSort());
            }

            usort($features, fn (array $a, array $b): int => [$a['sort'], $a['label']] <=> [$b['sort'], $b['label']]);

            return array_map(fn (array $feature): array => array_diff_key($feature, ['sort' => true]), $features);
        } finally {
            $this->restore(Auth::guard(), $previousUser);
            $this->restore($panelGuard, $previousPanelUser);
            Filament::setCurrentPanel($previousPanel);
        }
    }

    /**
     * @return array{key: string, label: string, group: string|null, icon: string|null, url: string, screen: bool, sort: int}
     */
    private function feature(string $slug, mixed $label, mixed $group, mixed $icon, string $url, ?int $sort): array
    {
        return [
            'key' => $slug,
            'label' => strip_tags((string) $label),
            'group' => $group === null ? null : strip_tags((string) ($group instanceof BackedEnum ? $group->value : $group)),
            'icon' => $this->iconName($icon),
            'url' => $url,
            'screen' => $this->screens->has($slug),
            'sort' => $sort ?? PHP_INT_MAX,
        ];
    }

    /**
     * A Heroicon name without its style prefix ("heroicon-o-clipboard" or "o-clipboard" becomes "clipboard"), so an
     * app can draw its own matching icon; null when the screen has none.
     */
    private function iconName(mixed $icon): ?string
    {
        $name = $icon instanceof BackedEnum ? (string) $icon->value : (is_string($icon) ? $icon : null);

        if ($name === null || $name === '') {
            return null;
        }

        if (str_starts_with($name, 'phosphor-')) {
            $base = (string) preg_replace('/^phosphor-|-(duotone|fill|bold|light|thin)$/', '', $name);

            return self::APP_ICON_NAMES[$base] ?? $base;
        }

        return (string) preg_replace('/^(heroicon-)?[osmc]-/', '', $name);
    }

    private function restore(Guard $guard, ?Authenticatable $previous): void
    {
        if ($previous !== null) {
            $guard->setUser($previous);

            return;
        }

        if (method_exists($guard, 'forgetUser')) {
            $guard->forgetUser();
        }
    }
}
