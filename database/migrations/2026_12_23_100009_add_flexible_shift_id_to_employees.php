<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ATT-03: staff who work changing days without a rota (client, 22 Dec 2026: Simon and Tumi on nights). On a day
 * they are not rostered, clockings inside this shift's window are recorded as a worked shift; a day without
 * clockings is simply off duty, never absent.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->foreignId('flexible_shift_id')->nullable()->after('device_person_id')->constrained('shifts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('flexible_shift_id');
        });
    }
};
