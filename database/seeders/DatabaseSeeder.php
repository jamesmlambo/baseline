<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database. Every seeder here is idempotent and safe to re-run.
     * Demo seeders (DevelopmentUserSeeder, Demo…Seeder) are no longer run here: the client removed all
     * demo content and accounts on 30 Nov 2026. They are still used by the automated tests.
     */
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            SettingSeeder::class,
            AccommodationSeeder::class,
            AmenitySeeder::class,
            WebsiteContentSeeder::class,
            MessageTemplateSeeder::class,
            TaskChecklistSeeder::class,
            ChannelSeeder::class,
            WorkforceSeeder::class,
            WorkforceCatalogueSeeder::class,
        ]);
    }
}
