<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Workforce tasks and activities (client specification, 2 Dec 2026):
 *
 * - task_categories / task_definitions (WFM-08): a catalogue of reusable tasks that belong to nobody.
 *   Tasks can point at the definition they were made from; maintenance checklists keep a result per item.
 * - accommodation_types.features (WFM-14): what a room type has (kitchenette, bath, …), so checks only
 *   apply where they fit.
 * - duty_assignments / duty_transfers (WFM-11..13): recurring responsibilities (who does what, where, how
 *   often, and what happens when they are off), and temporary or permanent hand-overs.
 * - activity_types / work_activities (WFM-15): "What I Am Doing". The partial unique index means one
 *   person can never have two activities running at once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('task_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->unique();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::create('task_definitions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_category_id')->constrained()->restrictOnDelete();
            $table->string('name', 150)->unique();
            $table->text('description')->nullable();
            $table->text('instructions')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('task_type', 40);
            $table->string('applies_to', 16)->default('none');
            $table->string('room_feature', 40)->nullable();
            $table->string('default_priority', 16)->default('normal');
            $table->unsignedSmallInteger('estimated_minutes')->nullable();
            $table->jsonb('checklist')->nullable();
            $table->boolean('requires_photo')->default(false);
            $table->boolean('requires_verification')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::table('accommodation_types', function (Blueprint $table): void {
            $table->jsonb('features')->nullable();
        });

        Schema::create('duty_assignments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('task_definition_id')->constrained()->restrictOnDelete();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->string('frequency', 24)->default('working_days');
            $table->jsonb('weekdays')->nullable();
            $table->unsignedSmallInteger('interval_days')->nullable();
            $table->jsonb('dates')->nullable();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->time('time_of_day')->nullable();
            $table->string('when_off', 24)->default('unassigned');
            $table->foreignId('replacement_employee_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('priority', 16)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['is_active', 'starts_on']);
            $table->index(['room_id', 'is_active']);
        });

        Schema::create('duty_transfers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('duty_assignment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('starts_on');
            $table->date('ends_on')->nullable();
            $table->string('reason');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['duty_assignment_id', 'starts_on']);
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('task_definition_id')->nullable()->after('type')->constrained()->nullOnDelete();
            $table->foreignId('duty_assignment_id')->nullable()->after('maintenance_schedule_id')->constrained()->nullOnDelete();
            $table->jsonb('checklist_results')->nullable()->after('checklist');
        });

        Schema::create('activity_types', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('kind', 16)->default('work');
            $table->string('needs', 16)->default('none');
            $table->foreignId('task_definition_id')->nullable()->constrained()->nullOnDelete();
            $table->jsonb('task_types')->nullable();
            $table->string('icon', 64)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });

        Schema::create('work_activities', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('activity_type_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location')->nullable();
            $table->string('description')->nullable();
            $table->foreignId('task_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('is_break')->default(false);
            $table->string('status', 16)->default('active');
            $table->timestampTz('started_at');
            $table->timestampTz('paused_at')->nullable();
            $table->unsignedInteger('paused_seconds')->default(0);
            $table->timestampTz('finished_at')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->timestampTz('flagged_at')->nullable();
            $table->timestampsTz();

            $table->index(['employee_id', 'started_at']);
            $table->index(['status', 'started_at']);
            $table->index(['room_id', 'started_at']);
        });

        DB::statement("ALTER TABLE task_definitions ADD CONSTRAINT task_definitions_applies_to_check CHECK (applies_to IN ('room', 'location', 'none'))");
        DB::statement("ALTER TABLE duty_assignments ADD CONSTRAINT duty_assignments_frequency_check CHECK (frequency IN ('working_days', 'daily', 'weekdays', 'weekly', 'fortnightly', 'monthly', 'interval', 'dates'))");
        DB::statement("ALTER TABLE duty_assignments ADD CONSTRAINT duty_assignments_when_off_check CHECK (when_off IN ('skip', 'unassigned', 'replacement', 'next_working_day'))");
        DB::statement('ALTER TABLE duty_assignments ADD CONSTRAINT duty_assignments_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        DB::statement("ALTER TABLE duty_assignments ADD CONSTRAINT duty_assignments_replacement_check CHECK (when_off <> 'replacement' OR replacement_employee_id IS NOT NULL)");
        DB::statement('ALTER TABLE duty_transfers ADD CONSTRAINT duty_transfers_dates_check CHECK (ends_on IS NULL OR ends_on >= starts_on)');
        DB::statement("ALTER TABLE activity_types ADD CONSTRAINT activity_types_kind_check CHECK (kind IN ('work', 'break'))");
        DB::statement("ALTER TABLE activity_types ADD CONSTRAINT activity_types_needs_check CHECK (needs IN ('none', 'room', 'location', 'description', 'task'))");
        DB::statement("ALTER TABLE work_activities ADD CONSTRAINT work_activities_status_check CHECK (status IN ('active', 'paused', 'finished'))");
        DB::statement("ALTER TABLE work_activities ADD CONSTRAINT work_activities_finished_check CHECK (status <> 'finished' OR (finished_at IS NOT NULL AND duration_seconds IS NOT NULL))");
        DB::statement("CREATE UNIQUE INDEX work_activities_one_running_per_employee ON work_activities (employee_id) WHERE status IN ('active', 'paused')");
    }

    public function down(): void
    {
        Schema::dropIfExists('work_activities');
        Schema::dropIfExists('activity_types');

        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('task_definition_id');
            $table->dropConstrainedForeignId('duty_assignment_id');
            $table->dropColumn('checklist_results');
        });

        Schema::dropIfExists('duty_transfers');
        Schema::dropIfExists('duty_assignments');

        Schema::table('accommodation_types', fn (Blueprint $table) => $table->dropColumn('features'));

        Schema::dropIfExists('task_definitions');
        Schema::dropIfExists('task_categories');
    }
};
