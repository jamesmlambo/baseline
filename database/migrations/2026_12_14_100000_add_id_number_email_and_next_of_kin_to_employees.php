<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WFM-01 (client request, 2 Dec 2026): staff give their ID or passport number, an email address and
 * their next of kin's relationship. The existing emergency contact name and number are the next of kin.
 * All three are personal information, stored encrypted (text columns).
 *
 * Changes waiting for approval (`pending_changes`) hold the same details, so that column is encrypted too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->text('id_number')->nullable()->after('date_of_birth');
            $table->text('email')->nullable()->after('phone');
            $table->text('next_of_kin_relationship')->nullable()->after('emergency_contact_phone');
        });

        DB::statement('ALTER TABLE employees ALTER COLUMN pending_changes TYPE text USING pending_changes::text');

        DB::table('employees')->whereNotNull('pending_changes')->orderBy('id')->each(function (object $row): void {
            DB::table('employees')->where('id', $row->id)->update(['pending_changes' => Crypt::encryptString($row->pending_changes)]);
        });
    }

    public function down(): void
    {
        DB::table('employees')->whereNotNull('pending_changes')->orderBy('id')->each(function (object $row): void {
            DB::table('employees')->where('id', $row->id)->update(['pending_changes' => Crypt::decryptString($row->pending_changes)]);
        });

        DB::statement('ALTER TABLE employees ALTER COLUMN pending_changes TYPE jsonb USING pending_changes::jsonb');

        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(['id_number', 'email', 'next_of_kin_relationship']));
    }
};
