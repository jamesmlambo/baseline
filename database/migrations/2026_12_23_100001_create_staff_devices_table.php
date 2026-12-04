<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MP-01: phones, tablets and computers a staff member has signed in on through the staff API. Each holds one
 * Sanctum token; revoking the device deletes the token and keeps this row as history. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('personal_access_token_id')->nullable()->constrained()->nullOnDelete();
            $table->string('platform', 16);
            $table->string('name', 80);
            $table->string('app_version', 32)->nullable();
            $table->string('os_version', 32)->nullable();
            $table->text('push_token')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'revoked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_devices');
    }
};
