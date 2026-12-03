<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAIL-02: drafts, the mailbox signature, and changes made in the Email Centre that still have to reach the
 * mail server (read/unread, star, move to Trash or Archive). New table and nullable columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mailboxes', function (Blueprint $table): void {
            $table->text('signature')->nullable();
        });

        Schema::table('mail_messages', function (Blueprint $table): void {
            $table->json('pending_flags')->nullable();
            $table->string('pending_move', 20)->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::create('mail_drafts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mail_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('reply_to_message_id')->nullable()->constrained('mail_messages')->nullOnDelete();
            $table->string('mode', 20)->default('new');
            $table->text('to_addresses')->nullable();
            $table->text('cc_addresses')->nullable();
            $table->text('bcc_addresses')->nullable();
            $table->text('subject')->nullable();
            $table->text('body')->nullable();
            $table->text('attachments')->nullable();
            $table->text('forwarded_attachment_ids')->nullable();
            $table->timestampsTz();
            $table->index(['mailbox_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_drafts');

        Schema::table('mail_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('sent_by');
            $table->dropColumn(['pending_flags', 'pending_move']);
        });

        Schema::table('mailboxes', function (Blueprint $table): void {
            $table->dropColumn('signature');
        });
    }
};
