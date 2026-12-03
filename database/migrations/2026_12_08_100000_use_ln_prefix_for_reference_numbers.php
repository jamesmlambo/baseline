<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Client decision (30 Nov 2026): every reference number starts with "LN" (Lodge@Nyala).
 * Bookings BL-XXXXXX → LN-XXXXXX, documents INV-000003 → LN-INV-000003 (also QUO, REC, CRN),
 * leisure bookings LS-XXXXXX → LN-LS-XXXXXX. Existing numbers are renamed, including the payment
 * reference guests are asked to use. Messages and emails already sent keep the number they were sent with.
 */
return new class extends Migration
{
    /** @var array<string, string> */
    private const DOCUMENT_PREFIXES = ['quotation' => 'QUO', 'invoice' => 'INV', 'receipt' => 'REC', 'credit_note' => 'CRN'];

    /** @var array<string, string> */
    private const DOCUMENT_TABLES = ['quotations' => 'QUO', 'invoices' => 'INV', 'receipts' => 'REC', 'credit_notes' => 'CRN'];

    public function up(): void
    {
        DB::transaction(function (): void {
            foreach (self::DOCUMENT_PREFIXES as $type => $prefix) {
                DB::table('document_sequences')->where('type', $type)->update(['prefix' => 'LN-'.$prefix, 'updated_at' => now()]);
            }

            foreach (self::DOCUMENT_TABLES as $table => $prefix) {
                DB::table($table)->where('number', 'like', $prefix.'-%')->update(['number' => DB::raw("'LN-' || number")]);
            }

            DB::table('payments')->where('payer_reference', 'like', 'BL-%')->update(['payer_reference' => DB::raw("'LN-' || substr(payer_reference, 4)")]);
            DB::table('payments')->where('payer_reference', '~', '^(QUO|INV|REC|CRN)-')->update(['payer_reference' => DB::raw("'LN-' || payer_reference")]);
            DB::table('bookings')->where('reference', 'like', 'BL-%')->update(['reference' => DB::raw("'LN-' || substr(reference, 4)")]);
            DB::table('service_bookings')->where('reference', 'like', 'LS-%')->update(['reference' => DB::raw("'LN-' || reference")]);
        });
    }

    public function down(): void
    {
        DB::transaction(function (): void {
            foreach (self::DOCUMENT_PREFIXES as $type => $prefix) {
                DB::table('document_sequences')->where('type', $type)->update(['prefix' => $prefix, 'updated_at' => now()]);
            }

            foreach (self::DOCUMENT_TABLES as $table => $prefix) {
                DB::table($table)->where('number', 'like', 'LN-'.$prefix.'-%')->update(['number' => DB::raw('substr(number, 4)')]);
            }

            DB::table('payments')->where('payer_reference', '~', '^LN-(QUO|INV|REC|CRN)-')->update(['payer_reference' => DB::raw('substr(payer_reference, 4)')]);
            DB::table('payments')->where('payer_reference', '~', '^LN-[A-Z0-9]{6}$')->update(['payer_reference' => DB::raw("'BL-' || substr(payer_reference, 4)")]);
            DB::table('bookings')->where('reference', 'like', 'LN-%')->update(['reference' => DB::raw("'BL-' || substr(reference, 4)")]);
            DB::table('service_bookings')->where('reference', 'like', 'LN-LS-%')->update(['reference' => DB::raw('substr(reference, 4)')]);
        });
    }
};
