<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ATT-03: how many minutes before the end of a shift a clock-out still counts as on time (client request
 * 22 Dec 2026: the night shift ends at 08:00 and may clock out from 07:30). 0 keeps every existing shift as it was.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table): void {
            $table->unsignedSmallInteger('early_leave_grace_minutes')->default(0)->after('late_after_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table): void {
            $table->dropColumn('early_leave_grace_minutes');
        });
    }
};
