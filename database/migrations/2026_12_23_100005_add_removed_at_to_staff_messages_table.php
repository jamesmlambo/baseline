<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MSG-07: the sender can delete a message for both people (owner decision 6 Dec 2026). The row stays so the chat shows
 * "Message deleted" in its place; its text is emptied and its files are removed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('staff_messages', function (Blueprint $table): void {
            $table->timestampTz('removed_at')->nullable()->after('read_at');
        });
    }

    public function down(): void
    {
        Schema::table('staff_messages', function (Blueprint $table): void {
            $table->dropColumn('removed_at');
        });
    }
};
