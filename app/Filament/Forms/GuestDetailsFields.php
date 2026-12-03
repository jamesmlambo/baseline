<?php

declare(strict_types=1);

namespace App\Filament\Forms;

use App\Support\Countries;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/**
 * The guest identity, residence, VAT and company fields, the same in every staff form that creates
 * or books a guest (client requirement). Field names match GuestDetails::rules() and the guest columns
 * (except "country", which is "country_code" on a guest profile).
 */
final class GuestDetailsFields
{
    /**
     * @param  bool  $requireIdentity  false on quotations, where only the company part and country are asked
     * @param  string  $countryField  "country" for booking forms, "country_code" when editing a guest profile
     * @return list<mixed>
     */
    public static function make(bool $requireIdentity = true, string $countryField = 'country'): array
    {
        $isCompany = fn (Get $get): bool => (bool) $get('is_company');

        return array_values(array_filter([
            $requireIdentity
                ? TextInput::make('id_number')
                    ->label('ID or passport number')
                    ->validationAttribute('ID or passport number')
                    ->required()
                    ->maxLength(30)
                    ->regex('/^[A-Za-z0-9][A-Za-z0-9 \/-]{3,29}$/')
                : null,
            Select::make($countryField)
                ->label('Country of residence')
                ->options(Countries::options())
                ->default(Countries::DEFAULT)
                ->searchable()
                ->required($requireIdentity),
            // A private guest gives a tax number; a company gives its VAT number (client requirement).
            TextInput::make('tax_number')
                ->label('Tax number (if any)')
                ->maxLength(30)
                ->regex('/^[A-Za-z0-9 \/-]{4,30}$/')
                ->hidden($isCompany),
            Toggle::make('is_company')
                ->label('Booking for a company')
                ->live()
                ->columnSpanFull(),
            Grid::make(2)
                ->visible($isCompany)
                ->columnSpanFull()
                ->schema([
                    TextInput::make('company_name')->label('Company name')->required($isCompany)->maxLength(150),
                    TextInput::make('vat_number')->label('Company VAT number (if any)')->maxLength(30)->regex('/^[A-Za-z0-9 \/-]{4,30}$/'),
                    TextInput::make('company_contact_person')->label('Contact person')->required($isCompany)->maxLength(120),
                    PhoneInput::make('company_phone', 'Company phone number', required: $isCompany, whatsApp: false)->columnSpanFull(),
                    Textarea::make('company_address')->label('Company address')->rows(2)->required($isCompany)->maxLength(500)->columnSpanFull(),
                ]),
        ]));
    }
}
