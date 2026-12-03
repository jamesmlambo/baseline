<?php

declare(strict_types=1);

namespace App\Actions\Reception;

use App\Models\Booking;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Quotation;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Finds what an office QR code points to (REC-06/07). Each invoice, quotation, receipt and credit note
 * carries its own QR that opens that exact document; older printouts carry the booking's code and open
 * the booking. The QR holds only an opaque, revocable code — never personal data — it only works for
 * signed-in staff, and every lookup is written to the audit log.
 */
class ResolveReceptionCode
{
    /** @var list<class-string<Invoice|Quotation|Receipt|CreditNote>> */
    private const DOCUMENT_MODELS = [Invoice::class, Quotation::class, Receipt::class, CreditNote::class];

    /**
     * The booking's QR: the admin scan page with the booking's opaque code.
     */
    public static function urlFor(Booking $booking): string
    {
        return url('/admin/scan?code='.self::ensureCode($booking));
    }

    /**
     * The QR printed on a document: opens this exact document in the staff system.
     */
    public static function urlForDocument(Invoice|Quotation|Receipt|CreditNote $document): string
    {
        if ($document->office_code === null) {
            $document->forceFill(['office_code' => Str::random(32)])->saveQuietly();
        }

        return url('/admin/scan?code='.$document->office_code);
    }

    public function handle(string $scanned, User $by): Booking|Invoice|Quotation|Receipt|CreditNote|null
    {
        $code = self::extractCode($scanned);

        if ($code === null) {
            return null;
        }

        $found = Booking::query()->where('reception_code', $code)->first();

        foreach (self::DOCUMENT_MODELS as $model) {
            $found ??= $model::query()->where('office_code', $code)->first();
        }

        activity('reception')
            ->causedBy($by)
            ->performedOn($found ?? new Booking)
            ->event($found ? 'document_scanned' : 'document_scan_unknown')
            ->log($found ? class_basename($found).' document scanned at reception' : 'Unknown document code scanned');

        return $found;
    }

    /**
     * Accepts the full QR URL (camera or USB scanner) or just the code.
     */
    public static function extractCode(string $scanned): ?string
    {
        $scanned = trim($scanned);

        if (preg_match('#/admin/scan\?(?:.*&)?code=([A-Za-z0-9]{32})#', $scanned, $match) === 1) {
            return $match[1];
        }

        return preg_match('/^[A-Za-z0-9]{32}$/', $scanned) === 1 ? $scanned : null;
    }

    public static function ensureCode(Booking $booking): string
    {
        if ($booking->reception_code === null) {
            $booking->forceFill(['reception_code' => Str::random(32)])->save();
        }

        return $booking->reception_code;
    }

    /**
     * Revoke a leaked code: old printed QRs for the booking and its documents stop working immediately
     * (each document gets a new code the next time it is printed).
     */
    public static function regenerate(Booking $booking, User $by): string
    {
        $booking->forceFill(['reception_code' => Str::random(32)])->save();

        foreach (self::DOCUMENT_MODELS as $model) {
            $model::query()->where('booking_id', $booking->id)->update(['office_code' => null]);
        }

        activity('reception')->causedBy($by)->performedOn($booking)->event('document_code_revoked')->log('Document QR code revoked and replaced');

        return $booking->reception_code;
    }
}
