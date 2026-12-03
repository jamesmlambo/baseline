<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Client requirement (30 Nov 2026): private guests may give their tax number; companies give their VAT number
 * (guests.vat_number is now used for companies only). Existing private guests' VAT numbers move across.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table): void {
            $table->string('tax_number', 30)->nullable()->after('country_code');
        });

        DB::table('guests')->where('is_company', false)->whereNotNull('vat_number')
            ->update(['tax_number' => DB::raw('vat_number'), 'vat_number' => null]);
    }

    public function down(): void
    {
        DB::table('guests')->where('is_company', false)->whereNotNull('tax_number')
            ->update(['vat_number' => DB::raw('tax_number')]);

        Schema::table('guests', fn (Blueprint $table) => $table->dropColumn('tax_number'));
    }
};
