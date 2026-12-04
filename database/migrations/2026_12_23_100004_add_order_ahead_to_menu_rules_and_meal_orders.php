<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ordering a category ahead for a chosen day (LSR-04, owner rule 5 Dec 2026: breakfast is ordered in advance, by
 * 06:00 on the morning it is served).
 *
 * - menu_category_rules.order_ahead_until: when set, guests choose the day and orders for that day close at this
 *   time on that day; the open/close window is then not used, so it may be empty.
 * - guest_requests.served_on: the day a meal ordered ahead is for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('menu_category_rules', function (Blueprint $table): void {
            $table->time('order_ahead_until')->nullable();
            $table->time('orders_open_at')->nullable()->change();
            $table->time('orders_close_at')->nullable()->change();
        });

        Schema::table('guest_requests', function (Blueprint $table): void {
            $table->date('served_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('guest_requests', function (Blueprint $table): void {
            $table->dropColumn('served_on');
        });

        Schema::table('menu_category_rules', function (Blueprint $table): void {
            $table->dropColumn('order_ahead_until');
        });
    }
};
