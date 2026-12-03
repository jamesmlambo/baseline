<?php

declare(strict_types=1);

namespace App\Support;

use App\Models\Setting;

/**
 * The terms and conditions printed at the bottom of every invoice, quotation, receipt and
 * credit note (PAY-02). The wording is the client's (supplied 30 Nov 2026) and can be edited in
 * the admin settings ("payments.document_terms"): one section per paragraph, each starting with
 * its heading in capitals followed by a colon.
 */
final class DocumentTerms
{
    public const SETTING_KEY = 'payments.document_terms';

    public const CLIENT_WORDING = <<<'TEXT'
        CANCELLATION POLICY: No-shows or cancellations on the day of arrival will incur a charge of 100% of the total booking value. Cancellations made 1–7 days before arrival will incur a 50% charge, while cancellations made 7–14 days before arrival will incur a 25% charge. A R250 administration fee applies to all refunds and will be deducted from the refundable amount. In the event of early departure, the full cost of the originally confirmed booking remains payable.

        HOUSE RULES: Visitors are not permitted inside guest rooms. Visiting hours end at 8:00 PM, and visitors are subject to applicable entrance fees. Indoor furniture, linen and towels may not be taken outside. The establishment operates spa and function facilities, and events may occasionally take place at short notice without prior notification. Guests are responsible for any damage caused to the property or its contents. Accommodation rates are based on prices applicable at the time of booking. Personal speakers and decorations are not permitted on the premises. Full payment must be received at least 7 days before arrival. Check-in is from 2:00 PM, and check-out is strictly at 10:00 AM. Rooms must be vacated by 10:00 AM for cleaning, and failure to check out on time will result in an additional day's accommodation charge. Smoking is prohibited inside all rooms. Noise levels must be kept to a minimum. Maximum room occupancy must be observed and includes children of all ages.

        LIABILITY: All guests enter and use the premises at their own risk, and vehicles are parked at the owner's risk, subject to applicable law. The owners and management of Lodge@Nyala are not responsible for lost, stolen or damaged personal belongings, except where liability cannot lawfully be excluded. The owners' and management's private residential areas are strictly off-limits to guests.

        SAFETY AND SECURITY: Guests must ensure that their room doors are securely locked, particularly at night and whenever rooms are unattended. Valuables should not be left inside parked vehicles. Unauthorized persons are strictly prohibited from entering or remaining on the premises.

        ACCEPTANCE OF TERMS: By confirming a reservation or checking in, guests acknowledge and agree to comply with the establishment's Terms and Conditions, Cancellation Policy, House Rules and Safety and Security requirements.
        TEXT;

    /**
     * The sections to print, each split into its heading (if any) and text.
     *
     * @return list<array{heading: ?string, text: string}>
     */
    public static function sections(): array
    {
        $wording = Setting::get(self::SETTING_KEY);

        if (! is_string($wording) || trim($wording) === '') {
            return [];
        }

        $paragraphs = preg_split('/\R\s*\R/', trim($wording)) ?: [];

        return array_values(array_map(function (string $paragraph): array {
            $paragraph = trim((string) preg_replace('/\s+/', ' ', $paragraph));

            if (preg_match('/^([A-Z][A-Z &\'-]{2,40}):\s*(.+)$/u', $paragraph, $matches) === 1) {
                return ['heading' => $matches[1], 'text' => $matches[2]];
            }

            return ['heading' => null, 'text' => $paragraph];
        }, array_filter($paragraphs, fn (string $paragraph): bool => trim($paragraph) !== '')));
    }
}
