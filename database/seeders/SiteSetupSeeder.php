<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * The set-up every site needs, run by each Cloud deploy after the migrations, so set-up added on the laptop reaches
 * Cloud with the code instead of only living in the laptop's database (owner request 6 Dec 2026).
 *
 * Only seeders that add what is missing and never change what is there. Rooms, amenities and photos are left out on
 * purpose: they are edited by hand on each site, and re-adding one deleted on Cloud would be wrong. Nothing here
 * holds passwords or accounts: mailboxes and staff logins are set up in the admin of each site.
 */
class SiteSetupSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RoleSeeder::class,
            SettingSeeder::class,
            WebsiteContentSeeder::class,
            MessageTemplateSeeder::class,
            TaskChecklistSeeder::class,
            ChannelSeeder::class,
            WorkforceSeeder::class,
            WorkforceCatalogueSeeder::class,
        ]);
    }
}
