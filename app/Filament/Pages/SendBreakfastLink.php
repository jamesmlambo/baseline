<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Enums\StaffRole;
use App\Filament\Actions\BreakfastLinkActions;
use App\Filament\Resources\BreakfastOrders\BreakfastOrderResource;
use App\Models\Booking;
use App\Services\Portal\BreakfastOrders;
use App\Support\BreakfastMenu;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use UnitEnum;

/**
 * Custom breakfast (client, 22 Dec 2026): reception's place to send a guest the breakfast link by WhatsApp or email.
 * The guest chooses a breakfast for each guest from the menu and it arrives under Front desk › Breakfast orders.
 *
 * @property-read Schema $form
 */
class SendBreakfastLink extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'phosphor-coffee-duotone';

    protected static string|UnitEnum|null $navigationGroup = 'Front desk';

    protected static ?string $navigationLabel = 'Send breakfast link';

    protected static ?string $title = 'Send a guest the breakfast link';

    protected static ?string $slug = 'send-breakfast-link';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.send-breakfast-link';

    /**
     * @var array<string, mixed>|null
     */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->hasAnyRole([
            StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Receptionist->value,
        ]) ?? false;
    }

    public function mount(): void
    {
        $booking = request()->integer('booking') ?: null;
        $this->form->fill(['booking_id' => $booking, ...BreakfastLinkActions::contactDetails($booking !== null ? Booking::query()->find($booking) : null)]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Form::make([
                    Section::make()
                        ->schema([
                            Text::make(fn (): string => BreakfastMenu::INSTRUCTION.' The guest fills it in on their phone for each guest, by '
                                .app(BreakfastOrders::class)->cutoffTime().' the evening before, and it arrives under Breakfast orders.'),
                            Select::make('booking_id')
                                ->label('Guest')
                                ->placeholder('Choose the guest')
                                ->helperText('Confirmed or checked-in stays that can still order a breakfast.')
                                ->options(fn (): array => app(BreakfastOrders::class)->staysToInvite()
                                    ->mapWithKeys(fn (Booking $booking): array => [$booking->id => BreakfastLinkActions::stayLabel($booking)])->all())
                                ->searchable()
                                ->native(false)
                                ->required()
                                ->live()
                                ->afterStateUpdated(function (?string $state, Set $set): void {
                                    foreach (BreakfastLinkActions::contactDetails($state !== null ? Booking::query()->find($state) : null) as $field => $value) {
                                        $set($field, $value);
                                    }
                                }),
                            ...BreakfastLinkActions::fields(),
                        ]),
                ])
                    ->livewireSubmitHandler('send')
                    ->footer([
                        Actions::make([
                            Action::make('send')->label('Send breakfast link')->icon('phosphor-paper-plane-tilt-duotone')->submit('send'),
                            Action::make('orders')->label('See breakfast orders')->color('gray')->url(BreakfastOrderResource::getUrl()),
                        ]),
                    ]),
            ])
            ->statePath('data');
    }

    public function send(): void
    {
        $data = $this->form->getState();
        $booking = app(BreakfastOrders::class)->staysToInvite()->firstWhere('id', (int) $data['booking_id']);

        if ($booking === null || ! auth()->user()->can('update', $booking)) {
            Notification::make()->danger()->title('That stay can no longer order a breakfast.')->send();

            return;
        }

        if (BreakfastLinkActions::deliver($booking, $data, fn (string $url) => $this->js('window.open('.json_encode($url).', "_blank")'))) {
            $this->form->fill(BreakfastLinkActions::contactDetails(null) + ['booking_id' => null]);
        }
    }
}
