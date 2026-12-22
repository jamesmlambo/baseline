<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Room Inspection Checklist (client, 22 Dec 2026): each inspection is kept whole, and each thing found wrong stays
 * open per room until it is fixed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_inspections', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('inspector_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('inspected_at');
            $table->jsonb('results');
            $table->unsignedSmallInteger('attention_count')->default(0);
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->index(['room_id', 'inspected_at']);
            $table->index('inspected_at');
            $table->index('inspector_id');
        });

        Schema::create('room_problems', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->foreignId('found_in_id')->constrained('room_inspections')->restrictOnDelete();
            $table->foreignId('last_seen_in_id')->constrained('room_inspections')->restrictOnDelete();
            $table->string('item_key', 40);
            $table->string('section');
            $table->string('label');
            $table->text('note')->nullable();
            $table->boolean('is_urgent')->default(false);
            $table->timestampTz('found_at');
            $table->timestampTz('warned_at')->nullable();
            $table->timestampTz('fixed_at')->nullable();
            $table->foreignId('fixed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('fix_note')->nullable();
            $table->timestampsTz();
            $table->index('found_in_id');
            $table->index('last_seen_in_id');
            $table->index('fixed_by');
            $table->index(['fixed_at', 'found_at']);
        });

        DB::statement('CREATE UNIQUE INDEX room_problems_one_open_per_item ON room_problems (room_id, item_key) WHERE fixed_at IS NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('room_problems');
        Schema::dropIfExists('room_inspections');
    }
};
