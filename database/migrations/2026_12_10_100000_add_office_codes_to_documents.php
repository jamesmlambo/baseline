<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client requirement (30 Nov 2026): invoices, quotations, receipts and credit notes each carry an office
 * QR code that opens that exact document in the staff system. The QR holds only this opaque random code,
 * created the first time the document is printed; it never contains personal data.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['invoices', 'quotations', 'receipts', 'credit_notes'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->string('office_code', 32)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropUnique(["{$table->getTable()}_office_code_unique"]);
                $table->dropColumn('office_code');
            });
        }
    }
};
