<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WFM-04/05: an employee's weekly timetable as management prepares it — working days with their own
 * start and finish times and optional lunch break, an effective start date and a recurrence — drafted,
 * previewed and then published. Publishing writes the roster patterns that the roster engine (EMP-02)
 * already uses, so there is still only one scheduling engine. Published schedules are never edited;
 * a change is a new schedule (permanent from a date, or temporary for a period).
 *
 * Roster patterns may now also record a day off (no shift) so a temporary timetable can switch a
 * working day off, and carry the day's break.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('work_schedules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('name');
            $table->string('status', 16)->default('draft');
            $table->string('kind', 16)->default('permanent');
            $table->date('effective_from')->nullable();
            $table->string('recurrence', 24)->default('indefinite');
            $table->unsignedSmallInteger('recurrence_count')->nullable();
            $table->date('effective_until')->nullable();
            $table->jsonb('days');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('published_at')->nullable();
            $table->timestampsTz();

            $table->index(['employee_id', 'status']);
        });

        Schema::table('roster_patterns', function (Blueprint $table): void {
            $table->foreignId('work_schedule_id')->nullable()->after('employee_id')->constrained()->nullOnDelete();
            $table->time('break_starts_at')->nullable()->after('works_public_holidays');
            $table->unsignedSmallInteger('break_minutes')->nullable()->after('break_starts_at');
        });

        DB::statement('ALTER TABLE roster_patterns ALTER COLUMN shift_id DROP NOT NULL');
        DB::statement("ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_status_check CHECK (status IN ('draft', 'published'))");
        DB::statement("ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_kind_check CHECK (kind IN ('permanent', 'temporary'))");
        DB::statement("ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_published_has_dates CHECK (status <> 'published' OR (effective_from IS NOT NULL AND published_at IS NOT NULL))");
        DB::statement('ALTER TABLE work_schedules ADD CONSTRAINT work_schedules_dates_check CHECK (effective_until IS NULL OR effective_from IS NULL OR effective_until >= effective_from)');
    }

    public function down(): void
    {
        DB::table('roster_patterns')->whereNull('shift_id')->delete();
        DB::statement('ALTER TABLE roster_patterns ALTER COLUMN shift_id SET NOT NULL');

        Schema::table('roster_patterns', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('work_schedule_id');
            $table->dropColumn(['break_starts_at', 'break_minutes']);
        });

        Schema::dropIfExists('work_schedules');
    }
};
