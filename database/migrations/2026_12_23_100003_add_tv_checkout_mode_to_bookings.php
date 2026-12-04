<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TV-14: how this stay may check out from the room TV, when it differs from the Smart TV setting
 * (reception-approved or automatic). Null follows the setting. Nullable column only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('tv_checkout_mode', 16)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('tv_checkout_mode');
        });
    }
};
