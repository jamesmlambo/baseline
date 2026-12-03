<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAIL-01: Email Centre, step 1 (receive and read). Mailboxes with their server settings (password encrypted),
 * who may open each one, the server folders and how far each was read (UID and UIDVALIDITY), conversations,
 * messages (addresses and bodies encrypted, like sent_emails), attachments (kept in the original .eml until
 * first opened) and a log of every sync run.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('mailboxes', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('address', 190)->unique();
            $table->string('imap_host', 190);
            $table->unsignedInteger('imap_port')->default(993);
            $table->string('imap_security', 16)->default('ssl');
            $table->string('smtp_host', 190);
            $table->unsignedInteger('smtp_port')->default(587);
            $table->string('smtp_security', 16)->default('starttls');
            $table->text('username');
            $table->text('password');
            $table->boolean('is_active')->default(false);
            $table->unsignedSmallInteger('import_days')->default(30);
            $table->boolean('save_sent_copy')->default(false);
            $table->string('driver', 16)->default('imap');
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampTz('last_sync_attempt_at')->nullable();
            $table->timestampTz('next_sync_at')->nullable();
            $table->unsignedInteger('sync_failures')->default(0);
            $table->text('last_sync_error')->nullable();
            $table->timestampsTz();
        });

        Schema::create('mailbox_user', function (Blueprint $table): void {
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['mailbox_id', 'user_id']);
        });

        Schema::create('mail_folders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('role', 16);
            $table->string('path', 255);
            $table->boolean('chosen_by_hand')->default(false);
            $table->unsignedBigInteger('uid_validity')->nullable();
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestampTz('last_synced_at')->nullable();
            $table->timestampsTz();

            $table->unique(['mailbox_id', 'role']);
        });

        Schema::create('mail_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 16)->default('email');
            $table->text('subject')->nullable();
            $table->foreignId('guest_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained()->nullOnDelete();
            $table->timestampTz('last_message_at')->nullable();
            $table->timestampsTz();

            $table->index(['mailbox_id', 'last_message_at']);
        });

        Schema::create('mail_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mail_conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('mail_folder_id')->nullable()->constrained()->nullOnDelete();
            $table->string('location', 16);
            $table->unsignedBigInteger('uid')->nullable();
            $table->string('message_id', 998);
            $table->text('in_reply_to')->nullable();
            $table->text('references')->nullable();
            $table->text('from_address')->nullable();
            $table->text('from_name')->nullable();
            $table->string('from_hash', 64)->nullable();
            $table->text('to_addresses')->nullable();
            $table->text('cc_addresses')->nullable();
            $table->text('bcc_addresses')->nullable();
            $table->text('reply_to')->nullable();
            $table->text('subject')->nullable();
            $table->text('snippet')->nullable();
            $table->text('text_body')->nullable();
            $table->text('html_body')->nullable();
            $table->boolean('has_remote_images')->default(false);
            $table->boolean('is_outgoing')->default(false);
            $table->boolean('is_read')->default(false);
            $table->boolean('is_starred')->default(false);
            $table->unsignedInteger('size')->nullable();
            $table->string('eml_path')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampsTz();

            $table->unique(['mailbox_id', 'message_id']);
            $table->index(['mailbox_id', 'location', 'is_read']);
            $table->index(['mail_conversation_id', 'sent_at']);
            $table->index(['mailbox_id', 'from_hash']);
        });

        Schema::create('mail_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mail_message_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('part_index');
            $table->text('filename');
            $table->string('mime_type', 190);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('content_id')->nullable();
            $table->boolean('is_inline')->default(false);
            $table->string('scan_status', 16)->nullable();
            $table->timestampsTz();

            $table->unique(['mail_message_id', 'part_index']);
        });

        Schema::create('mail_sync_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('mailbox_id')->constrained()->cascadeOnDelete();
            $table->string('trigger', 16);
            $table->string('status', 16);
            $table->unsignedInteger('new_messages')->default(0);
            $table->text('error')->nullable();
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();

            $table->index(['mailbox_id', 'started_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mail_sync_runs');
        Schema::dropIfExists('mail_attachments');
        Schema::dropIfExists('mail_messages');
        Schema::dropIfExists('mail_conversations');
        Schema::dropIfExists('mail_folders');
        Schema::dropIfExists('mailbox_user');
        Schema::dropIfExists('mailboxes');
    }
};
