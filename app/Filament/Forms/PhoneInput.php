<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Support\GuestLinks;
use App\Support\PhoneNumbers;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\FusedGroup;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Illuminate\Support\Js;

/**
 * PHONE-01: one phone field for every form — a searchable country list (South Africa first, shown as
 * "🇿🇦 South Africa (+27)", searchable by name or "+263") fused with the number box.
 *
 * - The country follows a number typed with its country code ("+263…", "00263…", "263…").
 * - The number is checked for the chosen country and saved in E.164 form (+27821234567).
 * - Below it, the WhatsApp link (https://wa.me/27821234567) with Copy link and Open WhatsApp buttons,
 *   updated as the number is typed. An optional message closure adds the ready-to-send text.
 * - A number already on file that does not check out is left exactly as it is until someone changes it.
 */
final class PhoneInput
{
    /**
     * @param  Closure|null  $whatsAppMessage  The text to put in the WhatsApp message; may inject $record and $get.
     */
    public static function make(
        string $name,
        string $label = 'Phone number',
        bool|Closure $required = false,
        bool $whatsApp = true,
        ?Closure $whatsAppMessage = null,
        ?string $helperText = null,
    ): Group {
        $countryKey = self::countryKey($name);
        $originalKey = $name.'_on_file';

        return Group::make([
            Hidden::make($originalKey)->dehydrated(false),
            FusedGroup::make([
                Select::make($countryKey)
                    ->hiddenLabel()
                    ->label('Country')
                    ->options(PhoneNumbers::countryOptions())
                    ->default(PhoneNumbers::DEFAULT_REGION)
                    ->searchable()
                    ->native(false)
                    ->selectablePlaceholder(false)
                    ->required()
                    ->live()
                    ->dehydrated(false)
                    ->extraAttributes(['data-phone-country' => $name])
                    ->columnSpan(['default' => 1, 'sm' => 2]),
                TextInput::make($name)
                    ->hiddenLabel()
                    ->label($label)
                    ->tel()
                    ->autocomplete('tel')
                    ->maxLength(32)
                    ->required($required)
                    ->placeholder(fn (Get $get): ?string => PhoneNumbers::example($get($countryKey)))
                    ->live(debounce: 500)
                    ->afterStateHydrated(function (TextInput $component, ?string $state, Set $set) use ($countryKey, $originalKey): void {
                        $set($originalKey, filled($state) ? trim($state) : null);
                        $region = PhoneNumbers::detectRegion($state) ?? PhoneNumbers::DEFAULT_REGION;
                        $set($countryKey, $region);

                        $national = PhoneNumbers::national($state, $region);

                        if ($national !== null) {
                            $component->state($national);
                        }
                    })
                    ->afterStateUpdated(function (?string $state, Get $get, Set $set) use ($countryKey): void {
                        $detected = PhoneNumbers::detectRegion($state, $get($countryKey));

                        if ($detected !== null && $detected !== $get($countryKey)) {
                            $set($countryKey, $detected);
                        }
                    })
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get, $countryKey, $originalKey): void {
                        if (blank($value) || PhoneNumbers::isValid((string) $value, $get($countryKey))) {
                            return;
                        }

                        // A number already on file that libphonenumber cannot confirm is kept until someone changes it.
                        if (trim((string) $value) === $get($originalKey)) {
                            return;
                        }

                        $fail(PhoneNumbers::invalidMessage($get($countryKey)));
                    })
                    ->dehydrateStateUsing(fn (?string $state, Get $get): ?string => self::toStore($state, $get($countryKey), $get($originalKey)))
                    ->columnSpan(['default' => 1, 'sm' => 3]),
            ])
                ->label($label)
                ->key('phone-'.$name)
                ->columns(['default' => 1, 'sm' => 5])
                ->belowContent(fn (FusedGroup $component, Get $get): array => self::below(
                    $component,
                    $get($name),
                    $get($countryKey),
                    $whatsApp,
                    $whatsAppMessage,
                    $helperText,
                )),
        ]);
    }

    /**
     * The value to save: E.164 for a valid number, or the number on file exactly as it was when the same
     * number was left unchanged (so nothing looks edited and no stored record is rewritten).
     */
    public static function toStore(?string $typed, ?string $region, ?string $onFile = null): ?string
    {
        if (blank($typed)) {
            return null;
        }

        $typed = trim($typed);
        $e164 = PhoneNumbers::normalise($typed, $region);

        if (filled($onFile) && ($typed === $onFile || ($e164 !== null && $e164 === PhoneNumbers::normalise($onFile, PhoneNumbers::detectRegion($onFile))))) {
            return $onFile;
        }

        return $e164 ?? $typed;
    }

    public static function countryKey(string $name): string
    {
        return $name.'_country';
    }

    /**
     * @return array<int, Text|Action|string>
     */
    private static function below(FusedGroup $component, ?string $number, ?string $region, bool $whatsApp, ?Closure $whatsAppMessage, ?string $helperText): array
    {
        $below = $helperText !== null ? [Text::make($helperText)->color('gray')] : [];

        // PHONE-02: a message carrying a guest link is only tappable when the link is a real https address.
        if ($whatsApp && $whatsAppMessage !== null && ($warning = GuestLinks::warning()) !== null) {
            $below[] = Text::make($warning)->color('danger');
        }

        if (blank($number)) {
            return $below;
        }

        $display = PhoneNumbers::display($number, $region);

        if ($display === null) {
            return [...$below, Text::make(PhoneNumbers::invalidMessage($region))->color('danger')];
        }

        if (! $whatsApp) {
            return [...$below, Text::make("Saved as {$display}")->color('gray')];
        }

        $message = $whatsAppMessage !== null ? $component->evaluate($whatsAppMessage) : null;
        $url = PhoneNumbers::whatsAppUrl($number, is_string($message) ? $message : null, $region);
        $shortUrl = PhoneNumbers::whatsAppUrl($number, null, $region);

        return [
            ...$below,
            Text::make("Saved as {$display} · {$shortUrl}")->color('gray'),
            Action::make('copyWhatsAppLink')
                ->label('Copy link')
                ->icon('heroicon-o-clipboard-document')
                ->color('gray')
                ->link()
                ->alpineClickHandler(self::copyJs($url)),
            Action::make('openWhatsApp')
                ->label('Open WhatsApp')
                ->icon('heroicon-o-chat-bubble-oval-left')
                ->color('success')
                ->link()
                ->url($url, shouldOpenInNewTab: true),
        ];
    }

    /**
     * Copies the link, also on plain-http sites where the Clipboard API is not available.
     */
    private static function copyJs(string $url): string
    {
        $text = Js::from($url);

        return <<<JS
            const text = {$text};
            const copied = () => \$tooltip('Link copied', { theme: \$store.theme, timeout: 2000 });
            if (window.isSecureContext && window.navigator.clipboard) {
                window.navigator.clipboard.writeText(text).then(copied);
            } else {
                const box = document.createElement('textarea');
                box.value = text;
                box.setAttribute('readonly', '');
                box.style.position = 'fixed';
                box.style.opacity = '0';
                document.body.appendChild(box);
                box.select();
                document.execCommand('copy');
                box.remove();
                copied();
            }
            JS;
    }
}
