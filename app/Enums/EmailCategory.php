<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * MAIL-06: the label the AI assistant suggests for a conversation. Staff can change it.
 */
enum EmailCategory: string
{
    case Enquiry = 'enquiry';
    case BookingChange = 'booking_change';
    case Payment = 'payment';
    case Complaint = 'complaint';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Enquiry => 'Enquiry',
            self::BookingChange => 'Booking change',
            self::Payment => 'Payment',
            self::Complaint => 'Complaint',
            self::Other => 'Other',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Enquiry => 'info',
            self::BookingChange => 'warning',
            self::Payment => 'success',
            self::Complaint => 'danger',
            self::Other => 'gray',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $case): array => [$case->value => $case->label()])->all();
    }
}
