<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MAIL-06: the AI assistant. Every AI call is recorded with its tokens and cost (millionths of a US dollar,
 * the provider's billing currency), and a conversation keeps its latest summary, sorting and picked-out details.
 * New table and nullable columns only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('mail_conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('feature', 30);
            $table->string('model', 60);
            $table->string('status', 20);
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->bigInteger('cost_micro_usd')->default(0);
            $table->string('error', 500)->nullable();
            $table->timestampsTz();
            $table->index(['status', 'created_at']);
        });

        DB::statement("ALTER TABLE ai_calls ADD CONSTRAINT ai_calls_status_check CHECK (status IN ('ok', 'failed'))");

        Schema::table('mail_conversations', function (Blueprint $table): void {
            $table->text('ai_summary')->nullable();
            $table->string('ai_category', 20)->nullable();
            $table->boolean('ai_urgent')->nullable();
            $table->string('ai_template', 120)->nullable();
            $table->text('ai_details')->nullable();
            $table->timestampTz('ai_updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('mail_conversations', function (Blueprint $table): void {
            $table->dropColumn(['ai_summary', 'ai_category', 'ai_urgent', 'ai_template', 'ai_details', 'ai_updated_at']);
        });

        Schema::dropIfExists('ai_calls');
    }
};
