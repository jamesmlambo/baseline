<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WFM-06: early departures — minutes between the last clock-out and the scheduled finish, recorded only
 * when there is a real clock-out (never assumed).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_days', function (Blueprint $table): void {
            $table->unsignedInteger('early_leave_minutes')->default(0)->after('late_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_days', fn (Blueprint $table) => $table->dropColumn('early_leave_minutes'));
    }
};
