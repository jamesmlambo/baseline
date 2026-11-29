<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Optional prices by group size for a service (e.g. decorations: 10 people R2 500, 15 people R3 000):
 * [{"people": 10, "price_cents": 250000}, …]. Null for services with one price.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->jsonb('price_tiers')->nullable()->after('pricing');
        });
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table): void {
            $table->dropColumn('price_tiers');
        });
    }
};
