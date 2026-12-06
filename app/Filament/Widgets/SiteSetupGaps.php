<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Enums\StaffRole;
use App\Filament\Pages\AiAssistantSettings;
use App\Filament\Resources\AccommodationTypes\AccommodationTypeResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\Mailboxes\MailboxResource;
use App\Filament\Resources\Settings\SettingResource;
use App\Services\Operations\SiteSetupCheck;
use Filament\Widgets\Widget;

/**
 * DASH-02: under the opening panel, what this site still needs set up, each with a link to where it is fixed (only
 * links the person may open). For the people who set the site up; hidden when nothing is missing.
 */
class SiteSetupGaps extends Widget
{
    protected string $view = 'filament.widgets.site-setup-gaps';

    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = -15;

    /** @var list<array{key: string, title: string, detail: string}>|null */
    private ?array $gaps = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user !== null
            && $user->hasAnyRole([StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value])
            && app(SiteSetupCheck::class)->missing() !== [];
    }

    /**
     * @return list<array{key: string, title: string, detail: string, url: ?string, link: ?string}>
     */
    public function gaps(): array
    {
        $this->gaps ??= app(SiteSetupCheck::class)->missing();

        return array_map(function (array $gap): array {
            [$url, $link] = $this->fixAt($gap['key']);

            return [...$gap, 'url' => $url, 'link' => $link];
        }, $this->gaps);
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function fixAt(string $key): array
    {
        return match ($key) {
            'mailbox', 'mailbox_failing' => MailboxResource::canViewAny() ? [MailboxResource::getUrl(), 'Mailboxes'] : [null, null],
            'ai' => AiAssistantSettings::canAccess() ? [AiAssistantSettings::getUrl(), 'AI assistant settings'] : [null, null],
            'rooms' => AccommodationTypeResource::canViewAny() ? [AccommodationTypeResource::getUrl(), 'Rooms & rates'] : [null, null],
            'contact' => SettingResource::canViewAny() ? [SettingResource::getUrl(), 'Settings'] : [null, null],
            'staff_logins' => EmployeeResource::canViewAny() ? [EmployeeResource::getUrl(), 'Employees'] : [null, null],
            default => [null, null],
        };
    }
}
