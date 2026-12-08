<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\StaffRole;
use App\Enums\TvCheckoutMode;
use App\Enums\TvGreetingStyle;
use App\Enums\TvTile;
use App\Filament\Resources\TvDevices\TvDeviceResource;
use App\Models\TvDevice;
use App\Services\SmartTv\TvInfo;
use App\Services\SmartTv\TvSettings;
use App\Support\StoredPicture;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * TV-04, TV-05, TV-07, TV-08: what every room TV shows on its home screen: the greeting, the tiles and their order,
 * the background photos, how often TVs check the server, the entertainment apps and the rooms without them, and
 * (Administrator and Owner only) the maintenance PIN.
 */
class SmartTvSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'phosphor-sliders-horizontal-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'Smart TV';

    protected static ?string $navigationLabel = 'TV settings';

    protected static ?string $title = 'Smart TV settings';

    protected static ?string $slug = 'smart-tv-settings';

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.pages.smart-tv-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->can('create', TvDevice::class) ?? false;
    }

    public function mount(): void
    {
        $settings = app(TvSettings::class);

        $this->form->fill([
            'greeting_style' => $settings->greetingStyle()->value,
            'tiles' => array_map(fn (TvTile $tile): string => $tile->value, $settings->tiles()),
            'background_photos' => $settings->backgroundPhotos(),
            'poll_seconds' => $settings->pollSeconds(),
            'entertainment_apps' => $settings->entertainmentApps(),
            'entertainment_off_rooms' => $settings->entertainmentOffRooms(),
            'request_notes' => $settings->requestNotes(),
            'message_presets' => $settings->messagePresets(),
            'wifi_networks' => app(TvInfo::class)->wifiNetworks(),
            'checkout_mode' => $settings->checkoutMode()->value,
            'farewell_text' => $settings->farewellText(),
            'farewell_seconds' => $settings->farewellSeconds(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Greeting')->schema([
                Select::make('greeting_style')->label('How the TV greets the guest')->options(TvGreetingStyle::options())->required()->native(false)
                    ->helperText('Only the name is shown, never other details. An empty room shows "Welcome to Lodge@Nyala". Set a guest\'s title on their guest record.'),
            ]),
            Section::make('Home screen tiles')->schema([
                Repeater::make('tiles')->label('Tiles, in order')
                    ->simple(Select::make('tile')->options(TvTile::options())->required()->distinct()->native(false))
                    ->reorderable()->addActionLabel('Add a tile')->minItems(1)->maxItems(count(TvTile::cases()))
                    ->helperText('Drag to change the order. Requests, Order Food, Messages, My Stay and Check Out only show while a guest is checked in.'),
            ]),
            Section::make('Background photos')->schema([
                FileUpload::make('background_photos')->label('Photos behind the home screen')->image()->multiple()->reorderable()
                    ->disk('public')->directory('tv/backgrounds')->visibility('public')->maxFiles(10)->maxSize(4096)
                    ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                    ->helperText('Landscape photos, at least 1920 × 1080. Use real Lodge@Nyala photos only; none are set yet.'),
            ]),
            Section::make('Updates')->schema([
                TextInput::make('poll_seconds')->label('TVs check the server every (seconds)')->integer()->required()
                    ->minValue(TvSettings::MIN_POLL_SECONDS)->maxValue(TvSettings::MAX_POLL_SECONDS)
                    ->helperText('How quickly a check-in, checkout or room move shows on the TV. 20 seconds is a good balance.'),
            ]),
            Section::make('Entertainment')->schema([
                Repeater::make('entertainment_apps')->label('Apps on the Entertainment tile, in order')
                    ->schema([
                        TextInput::make('label')->label('Name on the TV')->required()->maxLength(40),
                        TextInput::make('package')->label('Android package name')->required()->maxLength(120)
                            ->regex(TvSettings::PACKAGE_PATTERN)->distinct()
                            ->helperText('YouTube for Android TV is com.google.android.youtube.tv.'),
                    ])->columns(2)->reorderable()->addActionLabel('Add an app')->maxItems(10)->defaultItems(0)
                    ->helperText('A TV only shows the apps it has installed, and hides the tile when it has none. Netflix and DStv are not offered (no commercial licence). The TV never signs in to an app for the guest.'),
                Select::make('entertainment_off_rooms')->label('Rooms without Entertainment')->multiple()
                    ->options(TvDeviceResource::roomOptions())->searchable()
                    ->helperText('TVs in these rooms do not show the Entertainment tile.'),
            ]),
            Section::make('Requests and messages')->description('What guests ask for is set in Smart TV → Request menu. These are the ready-made phrases they can pick with the remote. The starting phrases are DEMO.')->schema([
                TagsInput::make('request_notes')->label('Notes a guest can add to a request')->placeholder('Add a note')->nestedRecursiveRules(['max:80']),
                TagsInput::make('message_presets')->label('Ready-made messages to reception')->placeholder('Add a message')->nestedRecursiveRules(['max:80']),
            ])->columns(2),
            Section::make('Check out')->description('TV-14: how guests check out from the room TV. Reception can change this for one stay on the booking (Front desk → TV checkout).')->schema([
                Select::make('checkout_mode')->label('Checking out on the TV')->options(TvCheckoutMode::options())->required()->native(false)
                    ->helperText('Either way, the TV never checks out a stay that owes money, has a payment being checked or a food order still open: reception is asked instead.'),
                TextInput::make('farewell_seconds')->label('Goodbye screen shows for (seconds)')->integer()->required()
                    ->minValue(TvSettings::MIN_FAREWELL_SECONDS)->maxValue(TvSettings::MAX_FAREWELL_SECONDS),
                Textarea::make('farewell_text')->label('Goodbye message')->rows(2)->maxLength(200)->columnSpanFull()
                    ->helperText('Shown on the TV after checkout, over the background photos.'),
            ])->columns(2),
            Section::make('Guest Wi-Fi')
                ->description(fn (): string => 'Shown on the TV Wi-Fi screen with a QR code that phones scan to join, and on the guest portal. '
                    .(app(TvInfo::class)->wifiPassword() !== null ? 'A password is set.' : 'No password is set yet.')
                    .' The Wi-Fi tile only shows once a network is listed.')
                ->schema([
                    TagsInput::make('wifi_networks')->label('Network names')->placeholder('Add a network name')
                        ->nestedRecursiveRules(['max:32'])
                        ->helperText('Every guest network, exactly as phones show it. Guests choose theirs on the TV.'),
                    TextInput::make('new_wifi_password')->label('New Wi-Fi password')->password()->revealable()->maxLength(63)
                        ->autocomplete('new-password')->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText('Leave empty to keep the current password. It is not kept in the settings history.'),
                ])->columns(2),
            Section::make('Maintenance PIN')
                ->description(fn (): string => app(TvSettings::class)->hasMaintenancePin()
                    ? 'A PIN is set. Staff hold OK on the lodge name at the top of the TV screen and type it to reach the normal Android settings.'
                    : 'No PIN is set, so maintenance mode on the TVs stays locked.')
                ->visible(fn (): bool => self::setsMaintenancePin())
                ->schema([
                    TextInput::make('new_pin')->label('New PIN')->password()->revealable()->regex('/^[0-9]{4,8}$/')
                        ->autocomplete('new-password')->dehydrated(fn (?string $state): bool => filled($state))
                        ->helperText('4 to 8 digits. Leave empty to keep the current PIN. Five wrong tries lock a TV for 15 minutes.'),
                    TextInput::make('new_pin_confirmation')->label('Type the new PIN again')->password()->same('new_pin')
                        ->requiredWith('new_pin')->autocomplete('new-password')->dehydrated(false),
                ])->columns(2),
        ]);
    }

    /** TV-07: the maintenance PIN is set by an Administrator or the Owner (decision 3 Dec 2026). */
    public static function setsMaintenancePin(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->is_active && $user->hasAnyRole([StaffRole::Administrator->value, StaffRole::Owner->value]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        // SEC-08: a photo added just now is cleaned of camera and location data before the TVs are told about it.
        // One that cannot be cleaned is removed and the save stops with the reason.
        foreach (array_diff(array_map('strval', (array) ($data['background_photos'] ?? [])), app(TvSettings::class)->backgroundPhotos()) as $added) {
            StoredPicture::clean('public', $added);
        }

        app(TvSettings::class)->save([
            'greeting_style' => (string) $data['greeting_style'],
            'tiles' => array_values(array_map('strval', (array) $data['tiles'])),
            'background_photos' => array_values(array_map('strval', (array) ($data['background_photos'] ?? []))),
            'poll_seconds' => (int) $data['poll_seconds'],
            'entertainment_apps' => array_values(array_map(fn (array $app): array => ['label' => (string) $app['label'], 'package' => (string) $app['package']], (array) ($data['entertainment_apps'] ?? []))),
            'entertainment_off_rooms' => array_values(array_map('intval', (array) ($data['entertainment_off_rooms'] ?? []))),
            'request_notes' => array_values(array_map('strval', (array) ($data['request_notes'] ?? []))),
            'message_presets' => array_values(array_map('strval', (array) ($data['message_presets'] ?? []))),
            'checkout_mode' => (string) $data['checkout_mode'],
            'farewell_text' => (string) ($data['farewell_text'] ?? ''),
            'farewell_seconds' => (int) $data['farewell_seconds'],
        ]);

        app(TvInfo::class)->saveWifi(
            array_values(array_map('strval', (array) ($data['wifi_networks'] ?? []))),
            filled($data['new_wifi_password'] ?? null) ? (string) $data['new_wifi_password'] : null,
            auth()->user(),
        );
        $this->data['new_wifi_password'] = null;

        if (filled($data['new_pin'] ?? null) && self::setsMaintenancePin()) {
            app(TvSettings::class)->setMaintenancePin((string) $data['new_pin'], auth()->user());
            $this->data['new_pin'] = null;
            $this->data['new_pin_confirmation'] = null;
        }

        Notification::make()->success()->title('Smart TV settings saved')->body('TVs pick them up at their next check.')->send();
    }
}
