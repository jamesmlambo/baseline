<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MAIL-04: who handles a conversation, its status (empty = open, waiting, done), internal notes, and tasks made
 * from an email. New table and nullable columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_conversations', function (Blueprint $table): void {
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 20)->nullable();
            $table->timestampTz('status_changed_at')->nullable();
            $table->index(['mailbox_id', 'assigned_to']);
        });

        DB::statement("ALTER TABLE mail_conversations ADD CONSTRAINT mail_conversations_status_check CHECK (status IS NULL OR status IN ('waiting', 'done'))");

        Schema::create('mail_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->text('body');
            $table->timestampsTz();
        });

        Schema::table('tasks', function (Blueprint $table): void {
            $table->foreignId('mail_conversation_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('mail_conversation_id');
        });

        Schema::dropIfExists('mail_notes');

        DB::statement('ALTER TABLE mail_conversations DROP CONSTRAINT IF EXISTS mail_conversations_status_check');

        Schema::table('mail_conversations', function (Blueprint $table): void {
            $table->dropIndex(['mailbox_id', 'assigned_to']);
            $table->dropConstrainedForeignId('assigned_to');
            $table->dropColumn(['status', 'status_changed_at']);
        });
    }
};
