<?php

declare(strict_types=1);

namespace App\Filament\Actions;

use App\Filament\Forms\PhoneInput;
use App\Models\Booking;
use App\Services\Portal\BreakfastOrders;
use App\Support\PhoneNumbers;
use Filament\Actions\Action;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Throwable;

/**
 * Custom breakfast (client, 22 Dec 2026): reception sends a guest the breakfast link by WhatsApp or email, from the
 * booking page or from Front desk › Breakfast orders (choosing the stay there).
 */
final class BreakfastLinkActions
{
    /**
     * On a booking's page.
     */
    public static function forBooking(): Action
    {
        return Action::make('breakfastLink')
            ->label('Send breakfast link')
            ->icon('phosphor-coffee-duotone')
            ->authorize(fn (Booking $record): bool => auth()->user()->can('update', $record))
            ->visible(fn (Booking $record): bool => app(BreakfastOrders::class)->openMornings($record) !== [])
            ->modalHeading('Send the breakfast link')
            ->modalDescription(self::description(...))
            ->modalSubmitActionLabel('Send')
            ->fillForm(fn (Booking $record): array => self::contactDetails($record))
            ->schema(self::fields())
            ->action(fn (Booking $record, array $data, Action $action) => self::send($record, $data, $action));
    }

    /**
     * On Front desk › Breakfast orders: choose the stay first.
     */
    public static function chooseStay(): Action
    {
        return Action::make('sendBreakfastLink')
            ->label('Send breakfast link')
            ->icon('phosphor-coffee-duotone')
            ->authorize(fn (): bool => auth()->user()->can('viewAny', Booking::class))
            ->modalHeading('Send a guest the breakfast link')
            ->modalDescription(self::description(...))
            ->modalSubmitActionLabel('Send')
            ->fillForm(['send_by' => 'whatsapp'])
            ->schema([
                Select::make('booking_id')
                    ->label('Guest')
                    ->helperText('Confirmed or checked-in stays that can still order a breakfast.')
                    ->options(fn (): array => app(BreakfastOrders::class)->staysToInvite()
                        ->mapWithKeys(fn (Booking $booking): array => [$booking->id => self::stayLabel($booking)])->all())
                    ->searchable()
                    ->native(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(function (?string $state, Set $set): void {
                        $booking = $state !== null ? Booking::query()->find($state) : null;

                        foreach (self::contactDetails($booking) as $field => $value) {
                            $set($field, $value);
                        }
                    }),
                ...self::fields(),
            ])
            ->action(function (array $data, Action $action): void {
                $booking = app(BreakfastOrders::class)->staysToInvite()->firstWhere('id', (int) $data['booking_id']);

                if ($booking === null || ! auth()->user()->can('update', $booking)) {
                    Notification::make()->danger()->title('That stay can no longer order a breakfast.')->send();

                    return;
                }

                self::send($booking, $data, $action);
            });
    }

    /**
     * @return list<Component|Field>
     */
    private static function fields(): array
    {
        return [
            Radio::make('send_by')
                ->label('Send by')
                ->options(['whatsapp' => 'WhatsApp', 'email' => 'Email'])
                ->default('whatsapp')
                ->inline()
                ->required()
                ->live(),
            Group::make([
                PhoneInput::make('phone', 'WhatsApp number', helperText: 'Leave empty to choose the chat in WhatsApp.'),
            ])->visible(fn (Get $get): bool => $get('send_by') !== 'email'),
            TextInput::make('email')
                ->label('Email address')
                ->email()
                ->maxLength(255)
                ->required(fn (Get $get): bool => $get('send_by') === 'email')
                ->visible(fn (Get $get): bool => $get('send_by') === 'email'),
        ];
    }

    /**
     * @return array{phone: ?string, email: ?string, send_by: string}
     */
    private static function contactDetails(?Booking $booking): array
    {
        return [
            'phone' => $booking?->lead_guest_phone,
            'email' => $booking?->lead_guest_email,
            'send_by' => 'whatsapp',
        ];
    }

    private static function description(): string
    {
        return 'The guest chooses a breakfast for each guest from the menu, by '.app(BreakfastOrders::class)->cutoffTime()
            .' the evening before. Orders appear under Front desk › Breakfast orders.';
    }

    private static function stayLabel(Booking $booking): string
    {
        $room = $booking->activeBookingRooms->map(fn ($bookingRoom): ?string => $bookingRoom->room?->name)->filter()->implode(', ');

        return trim("{$booking->lead_guest_name} · {$booking->reference}".($room !== '' ? " · {$room}" : '')
            .' · '.$booking->arrival_date->format('j M').'–'.$booking->departure_date->format('j M'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function send(Booking $booking, array $data, Action $action): void
    {
        $orders = app(BreakfastOrders::class);

        if (($data['send_by'] ?? 'whatsapp') === 'email') {
            try {
                $orders->emailLink($booking, (string) $data['email']);
            } catch (Throwable $exception) {
                report($exception);
                Notification::make()->danger()->title('The email could not be sent. Please try again or use WhatsApp.')->send();

                return;
            }

            activity('breakfast')->performedOn($booking)->causedBy(auth()->user())->log("Breakfast link for {$booking->reference} emailed");
            Notification::make()->success()->title('Breakfast link emailed to '.$data['email'])->send();

            return;
        }

        $url = PhoneNumbers::whatsAppUrl($data['phone'] ?? null, $orders->whatsAppText($booking));
        activity('breakfast')->performedOn($booking)->causedBy(auth()->user())->log("Breakfast link for {$booking->reference} opened in WhatsApp to send");
        $action->getLivewire()->js('window.open('.json_encode($url).', "_blank")');
    }
}
