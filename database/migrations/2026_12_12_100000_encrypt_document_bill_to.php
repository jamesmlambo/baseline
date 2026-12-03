<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * The "billed to" copy on invoices and quotations now includes the guest's email and phone (client
 * requirement: print everything collected except the ID number and country), so it is stored encrypted
 * like the guest profile (SEC-07). The column becomes text; existing copies are encrypted in place.
 */
return new class extends Migration
{
    /** @var list<string> */
    private const TABLES = ['invoices', 'quotations'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            DB::statement("ALTER TABLE {$table} ALTER COLUMN bill_to TYPE text USING bill_to::text");

            DB::table($table)->whereNotNull('bill_to')->orderBy('id')->each(function (object $row) use ($table): void {
                DB::table($table)->where('id', $row->id)->update(['bill_to' => Crypt::encryptString($row->bill_to)]);
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            DB::table($table)->whereNotNull('bill_to')->orderBy('id')->each(function (object $row) use ($table): void {
                DB::table($table)->where('id', $row->id)->update(['bill_to' => Crypt::decryptString($row->bill_to)]);
            });

            DB::statement("ALTER TABLE {$table} ALTER COLUMN bill_to TYPE jsonb USING bill_to::jsonb");
        }
    }
};
