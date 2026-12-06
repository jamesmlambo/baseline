<?php

declare(strict_types=1);

use App\Enums\EmployeeStatus;
use App\Enums\StaffRole;
use App\Filament\Resources\Mailboxes\MailboxResource;
use App\Filament\Widgets\SiteSetupGaps;
use App\Models\AccommodationType;
use App\Models\Employee;
use App\Models\Mailbox;
use App\Models\Setting;
use App\Services\Ai\AiSettings;
use App\Services\Operations\SiteSetupCheck;
use Livewire\Livewire;

/**
 * Everything the set-up check looks for, done.
 */
function completeSiteSetup(): void
{
    Mailbox::factory()->create();
    app(AiSettings::class)->save([
        'enabled' => true,
        'api_key' => 'test-key-not-real',
        'quick_model' => 'claude-haiku-5-5',
        'writing_model' => 'claude-sonnet-5-5',
        'monthly_cap_usd_cents' => 1000,
        'sort_new_emails' => false,
    ]);
    AccommodationType::factory()->withRooms(1)->create();

    foreach (['contact.phone' => '000 000 0000', 'contact.email' => 'reception@example.test'] as $key => $value) {
        Setting::query()->updateOrCreate(['key' => $key], ['group' => 'contact', 'label' => $key, 'value' => $value, 'type' => 'string']);
    }
}

/**
 * @return list<string>
 */
function missingSetup(): array
{
    return array_column(app(SiteSetupCheck::class)->missing(), 'key');
}

it('DASH-02 finds nothing missing on a site that is fully set up', function (): void {
    completeSiteSetup();
    Employee::query()->create(['full_name' => 'Has Login', 'status' => EmployeeStatus::Active, 'user_id' => staffUser(StaffRole::HousekeepingWorker)->id]);

    expect(missingSetup())->toBe([]);
});

it('DASH-02 lists each piece of set-up a new site is missing', function (): void {
    Employee::query()->create(['full_name' => 'Thato Mokoena', 'status' => EmployeeStatus::Active]);
    Employee::query()->create(['full_name' => 'Waiting Starter', 'status' => EmployeeStatus::Pending]);

    expect(missingSetup())->toBe(['mailbox', 'ai', 'rooms', 'contact', 'staff_logins'])
        ->and(collect(app(SiteSetupCheck::class)->missing())->firstWhere('key', 'staff_logins'))
        ->toMatchArray(['title' => '1 staff member without a login', 'detail' => 'They cannot use the staff app or staff site: Thato Mokoena.']);
});

it('DASH-02 reports a mailbox only once its checks keep failing', function (int $failures, bool $reported): void {
    completeSiteSetup();
    Mailbox::query()->first()->forceFill(['sync_failures' => $failures, 'last_sync_error' => 'Login failed'])->save();

    expect(in_array('mailbox_failing', missingSetup(), true))->toBe($reported);
})->with([
    'a failure that may clear by itself' => [SiteSetupCheck::MAILBOX_FAILURES_REPORTED - 1, false],
    'failing again and again' => [SiteSetupCheck::MAILBOX_FAILURES_REPORTED, true],
]);

it('DASH-02 shows the gaps on the dashboard to those who set the site up, with a link to fix each', function (): void {
    $this->actingAs(staffUser(StaffRole::Administrator));

    Livewire::test(SiteSetupGaps::class)
        ->assertOk()
        ->assertSee('No mailbox connected')
        ->assertSee(MailboxResource::getUrl());
});

it('DASH-02 hides the set-up panel from other staff and once nothing is missing', function (): void {
    $this->actingAs(staffUser(StaffRole::Receptionist));
    expect(SiteSetupGaps::canView())->toBeFalse();

    completeSiteSetup();
    $this->actingAs(staffUser(StaffRole::Owner));
    expect(SiteSetupGaps::canView())->toBeFalse();
});
