<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MSG-07: private one-to-one messages between people with a staff login. The text is encrypted at rest;
 * only the sender and the recipient can read it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recipient_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            $table->index(['recipient_id', 'read_at']);
            $table->index(['sender_id', 'recipient_id', 'created_at']);
        });

        DB::statement('ALTER TABLE staff_messages ADD CONSTRAINT staff_messages_not_to_self CHECK (sender_id <> recipient_id)');
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_messages');
    }
};
