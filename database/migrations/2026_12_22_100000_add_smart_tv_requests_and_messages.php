<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * TV-10, TV-11 (Smart TV Step 3): the request menu the TVs show, and where a request or message came from.
 * New table and nullable columns only. The menu starts with DEMO items (owner decision 3 Dec 2026) that an admin
 * edits or switches off; they are not business facts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tv_request_items', function (Blueprint $table): void {
            $table->id();
            $table->string('category', 40);
            $table->string('name', 80);
            $table->string('request_type', 20);
            $table->string('task_type', 40)->nullable();
            $table->unsignedSmallInteger('max_quantity')->default(1);
            $table->boolean('is_enabled')->default(true);
            $table->boolean('is_demo')->default(false);
            $table->integer('sort_order')->default(0);
            $table->timestampsTz();
        });

        Schema::table('guest_requests', function (Blueprint $table): void {
            $table->string('source', 16)->nullable();
            $table->foreignId('tv_device_id')->nullable()->constrained('tv_devices')->nullOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->string('idempotency_key', 64)->nullable()->unique();
        });

        Schema::table('guest_messages', function (Blueprint $table): void {
            $table->string('channel', 8)->nullable();
            $table->foreignId('tv_device_id')->nullable()->constrained('tv_devices')->nullOnDelete();
            $table->string('idempotency_key', 64)->nullable()->unique();
            $table->timestampTz('guest_seen_at')->nullable();
        });

        $now = now();
        $demo = [
            ['Housekeeping', 'Towels', 'towels', null, 4],
            ['Housekeeping', 'Extra blankets', 'towels', null, 2],
            ['Housekeeping', 'Toilet paper', 'toiletries', null, 4],
            ['Housekeeping', 'Room cleaning', 'assistance', 'daily_clean', 1],
            ['Help', 'Maintenance', 'assistance', 'maintenance', 1],
            ['Help', 'Wi-Fi help', 'assistance', null, 1],
            ['Help', 'Wake-up call', 'assistance', null, 1],
            ['Help', 'Late checkout', 'assistance', null, 1],
            ['Help', 'Other', 'other', null, 1],
        ];

        DB::table('tv_request_items')->insert(array_map(fn (array $item, int $index): array => [
            'category' => $item[0],
            'name' => $item[1],
            'request_type' => $item[2],
            'task_type' => $item[3],
            'max_quantity' => $item[4],
            'is_enabled' => true,
            'is_demo' => true,
            'sort_order' => ($index + 1) * 10,
            'created_at' => $now,
            'updated_at' => $now,
        ], $demo, array_keys($demo)));
    }

    public function down(): void
    {
        Schema::table('guest_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tv_device_id');
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['channel', 'idempotency_key', 'guest_seen_at']);
        });

        Schema::table('guest_requests', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('tv_device_id');
            $table->dropConstrainedForeignId('task_id');
            $table->dropUnique(['idempotency_key']);
            $table->dropColumn(['source', 'idempotency_key']);
        });

        Schema::dropIfExists('tv_request_items');
    }
};
