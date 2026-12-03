<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * WFM-11 (client request, 2 Dec 2026): a duty can be for one day only ("This day only", frequency `once`).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE duty_assignments DROP CONSTRAINT duty_assignments_frequency_check');
        DB::statement("ALTER TABLE duty_assignments ADD CONSTRAINT duty_assignments_frequency_check CHECK (frequency IN ('once', 'working_days', 'daily', 'weekdays', 'weekly', 'fortnightly', 'monthly', 'interval', 'dates'))");
    }

    public function down(): void
    {
        // One-day duties become "on specific dates" with that one date, so nothing is lost.
        DB::statement("UPDATE duty_assignments SET frequency = 'dates', dates = jsonb_build_array(to_char(starts_on, 'YYYY-MM-DD')) WHERE frequency = 'once'");
        DB::statement('ALTER TABLE duty_assignments DROP CONSTRAINT duty_assignments_frequency_check');
        DB::statement("ALTER TABLE duty_assignments ADD CONSTRAINT duty_assignments_frequency_check CHECK (frequency IN ('working_days', 'daily', 'weekdays', 'weekly', 'fortnightly', 'monthly', 'interval', 'dates'))");
    }
};
