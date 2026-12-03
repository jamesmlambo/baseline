<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TV-01, TV-02, TV-05: Smart TV devices and pairing codes, and an optional guest title for the TV greeting.
 * Only new tables and a nullable column: nothing existing changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table): void {
            $table->string('title', 16)->nullable()->after('id');
        });

        Schema::create('tv_devices', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 80);
            $table->string('make', 80)->nullable();
            $table->string('model', 80)->nullable();
            $table->string('android_version', 32)->nullable();
            $table->unsignedSmallInteger('api_level')->nullable();
            $table->string('app_version', 32)->nullable();
            $table->string('firmware', 120)->nullable();
            $table->string('install_type', 16)->default('box');
            $table->string('hdmi_input', 32)->nullable();
            $table->string('serial_number', 80)->nullable();
            $table->string('asset_number', 80)->nullable();
            $table->string('operating_mode', 16)->default('compatibility');
            $table->jsonb('capabilities')->nullable();
            $table->text('notes')->nullable();
            $table->string('token_hash', 64)->nullable()->unique();
            $table->timestampTz('token_issued_at')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampTz('disabled_at')->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->timestampsTz();

            $table->index(['room_id', 'revoked_at']);
        });

        DB::statement("ALTER TABLE tv_devices ADD CONSTRAINT tv_devices_install_type_check CHECK (install_type IN ('built_in', 'box', 'stick'))");
        DB::statement("ALTER TABLE tv_devices ADD CONSTRAINT tv_devices_operating_mode_check CHECK (operating_mode IN ('compatibility', 'launcher', 'managed'))");

        Schema::create('tv_pairing_codes', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('code_hash', 64)->unique();
            $table->string('secret_hash', 64);
            $table->jsonb('device_info')->nullable();
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestampTz('expires_at');
            $table->foreignId('tv_device_id')->nullable()->constrained()->nullOnDelete();
            $table->text('token_ciphertext')->nullable();
            $table->foreignId('paired_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('paired_at')->nullable();
            $table->timestampTz('collected_at')->nullable();
            $table->timestampsTz();

            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tv_pairing_codes');
        Schema::dropIfExists('tv_devices');

        Schema::table('guests', function (Blueprint $table): void {
            $table->dropColumn('title');
        });
    }
};
