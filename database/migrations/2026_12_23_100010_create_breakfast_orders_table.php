<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Custom breakfast orders (client, 22 Dec 2026): one per booking per morning, a plate per guest, changeable until
 * the cut-off the evening before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('breakfast_orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->cascadeOnDelete();
            $table->date('served_on');
            $table->json('plates');
            $table->text('notes')->nullable();
            $table->string('source', 16);
            $table->timestampTz('submitted_at');
            $table->timestampsTz();
            $table->unique(['booking_id', 'served_on']);
            $table->index('served_on');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('breakfast_orders');
    }
};
