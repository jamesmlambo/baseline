<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * NOTIF-02: what was last sent to a device, or why it failed, so staff can see alerts are getting through.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->string('last_alert', 160)->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestampTz('last_error_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('push_subscriptions', function (Blueprint $table): void {
            $table->dropColumn(['last_alert', 'last_error', 'last_error_at']);
        });
    }
};
