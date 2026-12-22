<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Add Banking Details" (client request 22 Dec 2026): whether an invoice or quotation prints the lodge's
 * banking details before the terms and conditions. Staff choose it when they create one; documents the
 * system issues on its own (website bookings, channel imports) keep printing them, as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'quotations'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->boolean('include_bank_details')->default(true);
            });
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'quotations'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn('include_bank_details');
            });
        }
    }
};
