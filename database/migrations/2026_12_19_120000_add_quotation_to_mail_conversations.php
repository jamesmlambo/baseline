<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * MAIL-03: a conversation can also point at the quotation made from it. Nullable column only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('mail_conversations', function (Blueprint $table): void {
            $table->foreignId('quotation_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('mail_conversations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('quotation_id');
        });
    }
};
