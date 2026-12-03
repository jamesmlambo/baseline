<?php

declare(strict_types=1);

namespace App\Support;

use libphonenumber\NumberParseException;
use libphonenumber\PhoneNumber;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberType;
use libphonenumber\PhoneNumberUtil;
use Locale;

/**
 * PHONE-01: international phone numbers, parsed and checked with Google's libphonenumber.
 *
 * Staff type a number the way the guest gave it ("082 123 4567", "+263 77 123 4567", "0027 82…") and pick
 * the country (South Africa by default). Numbers are stored in E.164 form (+27821234567) and WhatsApp links
 * use the same digits without the plus (https://wa.me/27821234567).
 */
final class PhoneNumbers
{
    public const DEFAULT_REGION = Countries::DEFAULT;

    /** @var array<string, string>|null */
    private static ?array $options = null;

    /**
     * The number as libphonenumber reads it, valid or not, or null when it cannot be read at all.
     * Spaces, brackets, hyphens, the leading 0 of a local number and a repeated country code are dealt with here.
     */
    public static function parse(?string $input, ?string $region = self::DEFAULT_REGION): ?PhoneNumber
    {
        $input = self::clean($input);

        if ($input === '') {
            return null;
        }

        try {
            return self::util()->parse($input, self::region($region));
        } catch (NumberParseException) {
            return null;
        }
    }

    /**
     * The valid number meant by the input: read as a number of the chosen country first, then, when it was
     * typed with its country code but without the plus ("263 77 123 4567"), as an international number.
     */
    public static function validNumber(?string $input, ?string $region = self::DEFAULT_REGION): ?PhoneNumber
    {
        $number = self::parse($input, $region);

        if ($number !== null && self::util()->isValidNumber($number)) {
            return $number;
        }

        // Only digits that could start with a country code: a leading 0 is a local trunk prefix, never a code.
        if ($number === null || self::hasCountryCode($input) || str_starts_with(self::clean($input), '0')) {
            return null;
        }

        $international = self::parse('+'.self::clean($input), $region);

        return $international !== null && self::util()->isValidNumber($international) ? $international : null;
    }

    /**
     * The number in E.164 form (+27821234567), or null when it is not a valid number.
     */
    public static function normalise(?string $input, ?string $region = self::DEFAULT_REGION): ?string
    {
        $number = self::validNumber($input, $region);

        return $number !== null ? self::util()->format($number, PhoneNumberFormat::E164) : null;
    }

    public static function isValid(?string $input, ?string $region = self::DEFAULT_REGION): bool
    {
        return self::validNumber($input, $region) !== null;
    }

    /**
     * The country a typed number belongs to. A number typed with its country code ("+263…", "00263…" or
     * "263…") picks its own country; a local number keeps the chosen one. Null when nothing can be told yet.
     */
    public static function detectRegion(?string $input, ?string $chosenRegion = self::DEFAULT_REGION): ?string
    {
        $chosenRegion = self::region($chosenRegion);
        $number = self::validNumber($input, $chosenRegion);

        if ($number === null) {
            // Still typing "+263 7…": the country code alone is enough to pick the country.
            $partial = self::hasCountryCode($input) ? self::parse($input, $chosenRegion) : null;

            return $partial !== null ? self::mainRegionFor((int) $partial->getCountryCode()) : null;
        }

        // A country code shared by several countries (+44 is the UK, Guernsey, Jersey and the Isle of Man)
        // keeps the chosen country when the number is valid there.
        if ($number->getCountryCode() === self::util()->getCountryCodeForRegion($chosenRegion)) {
            return $chosenRegion;
        }

        $main = self::mainRegionFor((int) $number->getCountryCode());

        if ($main !== null && self::util()->isValidNumberForRegion($number, $main)) {
            return $main;
        }

        $region = self::util()->getRegionCodeForNumber($number);

        return $region !== null && $region !== PhoneNumberUtil::UNKNOWN_REGION
            ? $region
            : self::mainRegionFor((int) $number->getCountryCode());
    }

    /**
     * Whether the typed text starts with an international prefix ("+" or "00").
     */
    public static function hasCountryCode(?string $input): bool
    {
        return str_starts_with(self::clean($input), '+');
    }

    /**
     * "+27 82 123 4567" — easy to read back to a guest.
     */
    public static function display(?string $input, ?string $region = self::DEFAULT_REGION): ?string
    {
        $number = self::validNumber($input, $region);

        return $number !== null ? self::util()->format($number, PhoneNumberFormat::INTERNATIONAL) : null;
    }

    /**
     * "082 123 4567" — the number as written inside its own country, for the input box.
     */
    public static function national(?string $input, ?string $region = self::DEFAULT_REGION): ?string
    {
        $number = self::validNumber($input, $region);

        return $number !== null ? self::util()->format($number, PhoneNumberFormat::NATIONAL) : null;
    }

    /**
     * WhatsApp click-to-chat link: https://wa.me/27821234567, with an optional message ready to send.
     * Without a valid number the link opens WhatsApp so staff can choose the chat themselves.
     */
    public static function whatsAppUrl(?string $input, ?string $message = null, ?string $region = self::DEFAULT_REGION): string
    {
        $e164 = self::normalise($input, $region);

        return 'https://wa.me/'.($e164 !== null ? ltrim($e164, '+') : '')
            .($message !== null && $message !== '' ? '?text='.rawurlencode($message) : '');
    }

    /**
     * +27, +263… for a country.
     */
    public static function callingCode(?string $region): string
    {
        return '+'.self::util()->getCountryCodeForRegion(self::region($region));
    }

    public static function countryName(?string $region): string
    {
        $region = self::region($region);

        return Countries::ALL[$region] ?? (Locale::getDisplayRegion('-'.$region, 'en') ?: $region);
    }

    /**
     * 🇿🇦 for ZA: the two regional-indicator letters of the country code.
     */
    public static function flag(?string $region): string
    {
        $region = self::region($region);

        return mb_chr(0x1F1E6 + ord($region[0]) - 65).mb_chr(0x1F1E6 + ord($region[1]) - 65);
    }

    /**
     * "🇿🇦 South Africa (+27)" — what the country list shows; searchable by name or calling code.
     */
    public static function countryLabel(?string $region): string
    {
        return self::flag($region).' '.self::countryName($region).' ('.self::callingCode($region).')';
    }

    /**
     * Every country libphonenumber knows, South Africa first, then alphabetical by name.
     *
     * @return array<string, string>
     */
    public static function countryOptions(): array
    {
        return self::$options ??= collect(self::util()->getSupportedRegions())
            ->reject(fn (string $region): bool => $region === self::DEFAULT_REGION)
            ->sortBy(fn (string $region): string => self::countryName($region))
            ->prepend(self::DEFAULT_REGION)
            ->mapWithKeys(fn (string $region): array => [$region => self::countryLabel($region)])
            ->all();
    }

    /**
     * A sample mobile number for the country, e.g. "071 123 4567", to show what is expected.
     */
    public static function example(?string $region): ?string
    {
        $example = self::util()->getExampleNumberForType(self::region($region), PhoneNumberType::MOBILE);

        return $example !== null ? self::util()->format($example, PhoneNumberFormat::NATIONAL) : null;
    }

    /**
     * The message shown when a number does not check out for the chosen country.
     */
    public static function invalidMessage(?string $region): string
    {
        $example = self::example($region);

        return sprintf(
            'This is not a valid %s (%s) number.%s',
            self::countryName($region),
            self::callingCode($region),
            $example !== null ? " Example: {$example}." : '',
        );
    }

    public static function isKnownRegion(?string $region): bool
    {
        return in_array(strtoupper(trim((string) $region)), self::util()->getSupportedRegions(), true);
    }

    private static function region(?string $region): string
    {
        return self::isKnownRegion($region) ? strtoupper(trim((string) $region)) : self::DEFAULT_REGION;
    }

    private static function mainRegionFor(int $countryCode): ?string
    {
        $region = self::util()->getRegionCodeForCountryCode($countryCode);

        return $region !== PhoneNumberUtil::UNKNOWN_REGION ? $region : null;
    }

    /**
     * Keeps digits and a leading plus; a "00" international prefix becomes "+".
     */
    private static function clean(?string $input): string
    {
        $input = trim((string) $input);
        $plus = str_starts_with($input, '+');
        $digits = preg_replace('/\D+/', '', $input) ?? '';

        if ($digits === '') {
            return '';
        }

        if (! $plus && str_starts_with($digits, '00')) {
            return '+'.substr($digits, 2);
        }

        return ($plus ? '+' : '').$digits;
    }

    private static function util(): PhoneNumberUtil
    {
        return PhoneNumberUtil::getInstance();
    }
}
