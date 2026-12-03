<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Client requirement (30 Nov 2026): every guest gives an ID or passport number, country of residence and
 * VAT number if any, and company bookings give the company's name, address, VAT number, contact person
 * and phone. The ID number is personal information and is stored encrypted (text column).
 * Invoices and quotations keep a copy of who they are billed to ("bill_to"), so a document never
 * changes when the guest profile is edited later.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('guests', function (Blueprint $table): void {
            $table->text('id_number')->nullable()->after('phone');
            $table->char('country_code', 2)->nullable()->after('id_number');
            $table->string('vat_number', 30)->nullable()->after('country_code');
            $table->boolean('is_company')->default(false)->after('vat_number');
            $table->string('company_name', 150)->nullable()->after('is_company');
            $table->text('company_address')->nullable()->after('company_name');
            $table->string('company_contact_person', 120)->nullable()->after('company_address');
            $table->string('company_phone', 32)->nullable()->after('company_contact_person');
        });

        Schema::table('invoices', function (Blueprint $table): void {
            $table->jsonb('bill_to')->nullable()->after('recipient_name');
        });

        Schema::table('quotations', function (Blueprint $table): void {
            $table->jsonb('bill_to')->nullable()->after('recipient_name');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', fn (Blueprint $table) => $table->dropColumn('bill_to'));
        Schema::table('invoices', fn (Blueprint $table) => $table->dropColumn('bill_to'));
        Schema::table('guests', fn (Blueprint $table) => $table->dropColumn([
            'id_number', 'country_code', 'vat_number', 'is_company', 'company_name', 'company_address', 'company_contact_person', 'company_phone',
        ]));
    }
};
