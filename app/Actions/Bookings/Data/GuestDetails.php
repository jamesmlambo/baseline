<?php

declare(strict_types=1);

namespace App\Actions\Bookings\Data;

use App\Support\Countries;
use Illuminate\Validation\Rule;

/**
 * Identity, residence, tax and company details collected with every booking and guest
 * (client requirement, BOOK-06): ID or passport number, country of residence and, for a private
 * guest, their tax number if any. When booking for a company: the company's name, address,
 * VAT number (if any), contact person and phone.
 */
final readonly class GuestDetails
{
    public function __construct(
        public ?string $idNumber = null,
        public ?string $countryCode = null,
        public ?string $taxNumber = null,
        public ?string $vatNumber = null,
        public bool $isCompany = false,
        public ?string $companyName = null,
        public ?string $companyAddress = null,
        public ?string $companyContactPerson = null,
        public ?string $companyPhone = null,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validated form input using the keys from rules()
     */
    public static function fromArray(array $data): self
    {
        $text = fn (string $key): ?string => filled($data[$key] ?? null) ? trim((string) $data[$key]) : null;
        $isCompany = (bool) ($data['is_company'] ?? false);

        return new self(
            idNumber: $text('id_number'),
            countryCode: ($country = $text('country')) !== null ? strtoupper($country) : null,
            taxNumber: $isCompany ? null : $text('tax_number'),
            vatNumber: $isCompany ? $text('vat_number') : null,
            isCompany: $isCompany,
            companyName: $isCompany ? $text('company_name') : null,
            companyAddress: $isCompany ? $text('company_address') : null,
            companyContactPerson: $isCompany ? $text('company_contact_person') : null,
            companyPhone: $isCompany ? $text('company_phone') : null,
        );
    }

    /**
     * Validation for the details. Identity (ID number and country) is required when a guest is
     * booked or created; quotations only use the company part, the tax number and the country.
     *
     * @return array<string, list<mixed>>
     */
    public static function rules(bool $requireIdentity = true): array
    {
        return [
            'id_number' => [$requireIdentity ? 'required' : 'nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9][A-Za-z0-9 \/-]{3,29}$/'],
            'country' => [$requireIdentity ? 'required' : 'nullable', 'string', Rule::in(Countries::codes())],
            'tax_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9 \/-]{4,30}$/'],
            'is_company' => ['nullable', 'boolean'],
            'company_name' => ['nullable', 'required_if_accepted:is_company', 'string', 'max:150'],
            'company_address' => ['nullable', 'required_if_accepted:is_company', 'string', 'max:500'],
            'company_contact_person' => ['nullable', 'required_if_accepted:is_company', 'string', 'max:120'],
            'company_phone' => ['nullable', 'required_if_accepted:is_company', 'string', 'max:32', 'regex:/^[+0-9 ()-]{7,32}$/'],
            'vat_number' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9 \/-]{4,30}$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'id_number.required' => 'Please enter your ID or passport number.',
            'id_number.regex' => 'Please enter a valid ID or passport number (letters and numbers only).',
            'country.required' => 'Please choose your country of residence.',
            'tax_number.regex' => 'Please enter a valid tax number.',
            'vat_number.regex' => 'Please enter a valid VAT number.',
            'company_name.required_if_accepted' => 'Please enter the company name.',
            'company_address.required_if_accepted' => 'Please enter the company address.',
            'company_contact_person.required_if_accepted' => 'Please enter the contact person at the company.',
            'company_phone.required_if_accepted' => 'Please enter the company phone number.',
            'company_phone.regex' => 'Please enter a valid company phone number.',
        ];
    }

    /**
     * Guest profile attributes. ID, country and tax number are only replaced when given, so a returning
     * guest keeps what is already on file; the company part (including its VAT number) always reflects
     * this booking.
     *
     * @return array<string, mixed>
     */
    public function guestAttributes(): array
    {
        $attributes = array_filter([
            'id_number' => $this->idNumber,
            'country_code' => $this->countryCode,
            'tax_number' => $this->taxNumber,
        ], fn (?string $value): bool => $value !== null);

        return $attributes + [
            'is_company' => $this->isCompany,
            'vat_number' => $this->vatNumber,
            'company_name' => $this->companyName,
            'company_address' => $this->companyAddress,
            'company_contact_person' => $this->companyContactPerson,
            'company_phone' => $this->companyPhone,
        ];
    }
}
