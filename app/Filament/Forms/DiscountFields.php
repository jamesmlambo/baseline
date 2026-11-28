<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Support\Discount;
use App\Support\Money;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The "Discount (optional)" section on the new invoice and new quotation forms (PAY-11):
 * none, a percentage, or a fixed amount in rand, with an optional reason.
 */
final class DiscountFields
{
    public const NONE = 'none';

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    public static function section(): Section
    {
        $chosen = fn (Get $get, string $type): bool => $get('discount_type') === $type;

        return Section::make('Discount (optional)')
            ->description('Taken off the subtotal before VAT. It is shown as its own line on the document.')
            ->columns(3)
            ->schema([
                Radio::make('discount_type')
                    ->hiddenLabel()
                    ->options([self::NONE => 'No discount', self::PERCENT => 'Percentage (%)', self::AMOUNT => 'Amount (R)'])
                    ->default(self::NONE)
                    ->inline()
                    ->live()
                    ->columnSpanFull(),
                TextInput::make('discount_percent')
                    ->label('Discount %')
                    ->numeric()
                    ->minValue(0.01)
                    ->maxValue(100)
                    ->step(0.01)
                    ->suffix('%')
                    ->required(fn (Get $get): bool => $chosen($get, self::PERCENT))
                    ->visible(fn (Get $get): bool => $chosen($get, self::PERCENT))
                    ->live(onBlur: true),
                MoneyInput::make('discount_amount')
                    ->label('Discount amount')
                    ->required(fn (Get $get): bool => $chosen($get, self::AMOUNT))
                    ->visible(fn (Get $get): bool => $chosen($get, self::AMOUNT))
                    ->helperText('More than the subtotal is reduced to the subtotal.')
                    ->live(onBlur: true),
                TextInput::make('discount_reason')
                    ->label('Reason (optional, printed on the document)')
                    ->maxLength(100)
                    ->placeholder('e.g. Returning guest')
                    ->visible(fn (Get $get): bool => ! $chosen($get, self::NONE) && filled($get('discount_type')))
                    ->columnSpan(2),
            ]);
    }

    /**
     * The discount chosen on the form, or null for none.
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromData(array $data): ?Discount
    {
        $reason = $data['discount_reason'] ?? null;

        return match ($data['discount_type'] ?? self::NONE) {
            self::PERCENT => Discount::percent((string) ($data['discount_percent'] ?? ''), $reason),
            self::AMOUNT => Discount::amount(self::money($data['discount_amount'] ?? null), $reason),
            default => null,
        };
    }

    private static function money(mixed $value): Money
    {
        return match (true) {
            $value instanceof Money => $value,
            filled($value) => Money::fromRands(str_replace(',', '', (string) $value)),
            default => Money::zero(),
        };
    }
}
