<?php

declare(strict_types=1);

namespace App\Support;

use App\Actions\Bookings\Data\GuestDetails;
use App\Models\Guest;

/**
 * Who an invoice or quotation is billed to, as printed on the document (client requirement): everything
 * collected except the ID or passport number and the country of residence. A company shows its name,
 * address, VAT number, contact person and phone; everyone shows the guest's email, phone and, for a
 * private guest, tax number. Stored as an encrypted copy on the document ("bill_to"), so the document
 * never changes when the guest profile is edited later. The country is kept but not printed.
 */
final readonly class BillTo
{
    public function __construct(
        public bool $isCompany = false,
        public ?string $companyName = null,
        public ?string $address = null,
        public ?string $vatNumber = null,
        public ?string $taxNumber = null,
        public ?string $contactPerson = null,
        public ?string $phone = null,
        public ?string $countryCode = null,
        public ?string $email = null,
        public ?string $guestPhone = null,
    ) {}

    public static function fromGuest(?Guest $guest): ?self
    {
        if ($guest === null) {
            return null;
        }

        return self::filledOrNull(new self(
            isCompany: (bool) $guest->is_company && filled($guest->company_name),
            companyName: $guest->is_company ? $guest->company_name : null,
            address: $guest->is_company ? $guest->company_address : null,
            vatNumber: $guest->is_company ? $guest->vat_number : null,
            taxNumber: $guest->is_company ? null : $guest->tax_number,
            contactPerson: $guest->is_company ? $guest->company_contact_person : null,
            phone: $guest->is_company ? $guest->company_phone : null,
            countryCode: $guest->country_code,
            email: $guest->email,
            guestPhone: $guest->phone,
        ));
    }

    public static function fromDetails(GuestDetails $details, ?string $email = null, ?string $guestPhone = null): ?self
    {
        return self::filledOrNull(new self(
            isCompany: $details->isCompany && $details->companyName !== null,
            companyName: $details->companyName,
            address: $details->companyAddress,
            vatNumber: $details->vatNumber,
            taxNumber: $details->taxNumber,
            contactPerson: $details->companyContactPerson,
            phone: $details->companyPhone,
            countryCode: $details->countryCode,
            email: filled($email) ? trim($email) : null,
            guestPhone: filled($guestPhone) ? trim($guestPhone) : null,
        ));
    }

    /**
     * @param  array<string, mixed>|null  $data
     */
    public static function fromArray(?array $data): ?self
    {
        if ($data === null || $data === []) {
            return null;
        }

        return new self(
            isCompany: (bool) ($data['is_company'] ?? false),
            companyName: $data['company_name'] ?? null,
            address: $data['address'] ?? null,
            vatNumber: $data['vat_number'] ?? null,
            taxNumber: $data['tax_number'] ?? null,
            contactPerson: $data['contact_person'] ?? null,
            phone: $data['phone'] ?? null,
            countryCode: $data['country_code'] ?? null,
            email: $data['email'] ?? null,
            guestPhone: $data['guest_phone'] ?? null,
        );
    }

    /**
     * @return array{is_company: bool, company_name: ?string, address: ?string, vat_number: ?string, tax_number: ?string, contact_person: ?string, phone: ?string, country_code: ?string, email: ?string, guest_phone: ?string}
     */
    public function toArray(): array
    {
        return [
            'is_company' => $this->isCompany,
            'company_name' => $this->companyName,
            'address' => $this->address,
            'vat_number' => $this->vatNumber,
            'tax_number' => $this->taxNumber,
            'contact_person' => $this->contactPerson,
            'phone' => $this->phone,
            'country_code' => $this->countryCode,
            'email' => $this->email,
            'guest_phone' => $this->guestPhone,
        ];
    }

    private static function filledOrNull(self $billTo): ?self
    {
        return $billTo->isCompany || $billTo->vatNumber !== null || $billTo->taxNumber !== null || $billTo->countryCode !== null
            || $billTo->email !== null || $billTo->guestPhone !== null ? $billTo : null;
    }
}
