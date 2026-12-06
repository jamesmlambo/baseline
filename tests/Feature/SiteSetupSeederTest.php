<?php

declare(strict_types=1);

use App\Models\AccommodationType;
use App\Models\Employee;
use App\Models\Room;
use App\Models\Setting;
use Database\Seeders\SiteSetupSeeder;

it('fills in the missing site set-up, keeps what a site already changed and adds no rooms', function (): void {
    Setting::query()->create(['group' => 'general', 'key' => 'general.site_name', 'label' => 'Site name', 'value' => 'Edited on Cloud', 'type' => 'string']);

    $this->seed(SiteSetupSeeder::class);
    $this->seed(SiteSetupSeeder::class);

    expect(Employee::query()->count())->toBe(7)
        ->and(Setting::query()->where('key', 'general.currency')->value('value'))->toBe('ZAR')
        ->and(Setting::query()->where('key', 'general.site_name')->value('value'))->toBe('Edited on Cloud')
        ->and(AccommodationType::query()->count())->toBe(0)
        ->and(Room::query()->count())->toBe(0);
});
