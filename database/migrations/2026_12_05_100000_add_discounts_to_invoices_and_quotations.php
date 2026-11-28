<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Discounts on invoices and quotations (PAY-11): a percentage or a fixed amount, taken off the
 * subtotal before VAT. discount_percent is null for a fixed amount. total_cents is after discount.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['invoices', 'quotations'] as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->bigInteger('discount_cents')->default(0)->after('subtotal_cents');
                $blueprint->decimal('discount_percent', 5, 2)->nullable()->after('discount_cents');
                $blueprint->string('discount_reason')->nullable()->after('discount_percent');
            });

            DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$table}_discount_valid CHECK (discount_cents >= 0 AND discount_cents <= subtotal_cents AND (discount_percent IS NULL OR (discount_percent > 0 AND discount_percent <= 100)))");
        }
    }

    public function down(): void
    {
        foreach (['invoices', 'quotations'] as $table) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$table}_discount_valid");

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropColumn(['discount_cents', 'discount_percent', 'discount_reason']);
            });
        }
    }
};
