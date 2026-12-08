<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MAIL-01: emails the Email Centre could not bring in (too large, or listed by the mail server but not handed
 * over). Each is kept by where it sits on the mail server, so it can be asked for again and staff can see that
 * something is waiting in the mailbox itself. Never holds message contents. New table only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mail_held_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mail_folder_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('uid_validity')->default(0);
            $table->unsignedBigInteger('uid');
            $table->string('reason', 20);
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestampTz('last_tried_at')->nullable();
            $table->timestampTz('resolved_at')->nullable();
            $table->timestampsTz();
            $table->unique(['mail_folder_id', 'uid_validity', 'uid']);
            $table->index(['mailbox_id', 'resolved_at']);
        });

        DB::statement("ALTER TABLE mail_held_messages ADD CONSTRAINT mail_held_messages_reason_check CHECK (reason IN ('too_large', 'not_handed_over'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_held_messages');
    }
};
