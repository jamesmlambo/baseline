<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\TvGreetingStyle;
use App\Enums\TvTile;
use App\Models\TvDevice;
use App\Services\SmartTv\TvSettings;
use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * TV-04, TV-05: what every room TV shows on its home screen: the greeting, the tiles and their order, the
 * background photos, and how often TVs check the server.
 */
class SmartTvSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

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
        ]);
    }

    public function save(): void
    {
        $data = $this->form->getState();

        app(TvSettings::class)->save([
            'greeting_style' => (string) $data['greeting_style'],
            'tiles' => array_values(array_map('strval', (array) $data['tiles'])),
            'background_photos' => array_values(array_map('strval', (array) ($data['background_photos'] ?? []))),
            'poll_seconds' => (int) $data['poll_seconds'],
        ]);

        Notification::make()->success()->title('Smart TV settings saved')->body('TVs pick them up at their next check.')->send();
    }
}
