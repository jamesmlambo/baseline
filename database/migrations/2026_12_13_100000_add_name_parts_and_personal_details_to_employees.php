<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WFM-01: employees complete their full name (first, middle, surname), date of birth and residential
 * address during onboarding. Date of birth and address are personal information and are stored
 * encrypted (text columns), like phone numbers and emergency contacts.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            $table->string('first_name', 80)->nullable()->after('employee_number');
            $table->string('middle_names', 120)->nullable()->after('first_name');
            $table->string('surname', 80)->nullable()->after('middle_names');
            $table->text('date_of_birth')->nullable()->after('job_title');
            $table->text('residential_address')->nullable()->after('date_of_birth');
        });
    }

    public function down(): void
    {
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn(['first_name', 'middle_names', 'surname', 'date_of_birth', 'residential_address']));
    }
};
