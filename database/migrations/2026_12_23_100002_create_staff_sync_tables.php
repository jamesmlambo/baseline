<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MP-05: what the staff apps need to work offline and retry safely.
 * - api_idempotency_keys: the stored answer to a POST sent with an Idempotency-Key, so a retry gets the same answer
 *   instead of doing the work twice. Kept 48 hours.
 * - staff_sync_removals: tombstones — a record that left a person's list (task reassigned or deleted), so an app
 *   syncing with ?since= can drop it. Kept 30 days.
 * New tables only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('key', 100);
            $table->string('method', 10);
            $table->string('path', 255);
            $table->char('request_hash', 64);
            $table->unsignedSmallInteger('status_code')->nullable();
            $table->text('response_body')->nullable();
            $table->timestampsTz();

            $table->unique(['user_id', 'key']);
            $table->index('created_at');
        });

        Schema::create('staff_sync_removals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->unsignedBigInteger('record_id');
            $table->timestampTz('removed_at');

            $table->index(['user_id', 'kind', 'removed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_sync_removals');
        Schema::dropIfExists('api_idempotency_keys');
    }
};
