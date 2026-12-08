<?php

declare(strict_types=1);

use App\Enums\BookingStatus;
use App\Enums\StaffRole;
use App\Http\Middleware\StagingEnvironment;
use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\Employee;
use App\Models\Mailbox;
use App\Models\MailMessage;
use App\Models\Room;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\StagingSeeder;
use Filament\Auth\Pages\Login;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;

function onStaging(): void
{
    config(['operations.staging.enabled' => true, 'operations.staging.access_password' => 'open-sesame', 'operations.staging.account_password' => 'staging-accounts', 'operations.staging.database' => config('database.connections.pgsql.database')]);
}

it('VERIFY-4 R4-07 seeds nothing unless the connected database is the one named for staging and every outside service is a stand-in', function (array $settings, string $message): void {
    onStaging();
    config($settings);
    $before = User::query()->count();

    expect(fn () => $this->seed(StagingSeeder::class))->toThrow(RuntimeException::class, $message)
        ->and(User::query()->count())->toBe($before);
})->with([
    'no staging database named' => [['operations.staging.database' => null], 'STAGING_DATABASE'],
    'another database named' => [['operations.staging.database' => 'staging'], 'not the one named for staging'],
    'a real payment gateway' => [['payments.gateway' => 'payfast'], 'payments.gateway'],
    'real text messages' => [['messaging.sms' => 'clickatell'], 'messaging.sms'],
    'real email' => [['mail.default' => 'smtp'], 'mail.default'],
    'real mailbox servers' => [['mail_centre.fake_servers' => false], 'mail_centre.fake_servers'],
]);

it('VERIFY-4 R4-07 takes a database for the staging one only when the server reports the very name set for staging, and never a live-looking one', function (string $connected, string $expected, bool $staging): void {
    expect(StagingSeeder::isTheStagingDatabase($connected, $expected))->toBe($staging);
})->with([
    'the staging database' => ['staging', 'staging', true],
    'the live database while staging is the one named' => ['production', 'staging', false],
    'the live database named for staging by mistake' => ['production', 'production', false],
    'a copy of the live database' => ['Production_copy', 'Production_copy', false],
    'a database called live' => ['lodge_live', 'lodge_live', false],
    'the same name in other letters' => ['Staging', 'staging', false],
    'no name set' => ['staging', '', false],
]);

it('STG-01 changes nothing on the live site, even one whose APP_ENV says staging', function (): void {
    app()['env'] = 'staging';
    config(['operations.staging.access_password' => 'open-sesame']);

    $response = $this->get('/')->assertOk();

    expect($response->headers->get('X-Robots-Tag'))->toBeNull()
        ->and($response->getContent())->not->toContain(StagingEnvironment::BANNER);
});

it('STG-01 asks for the staging password before any page, and never opens when no password is set', function (): void {
    onStaging();

    $this->get('/')->assertUnauthorized()->assertHeader('WWW-Authenticate');
    $this->withBasicAuth('staging', 'wrong')->get('/')->assertUnauthorized();
    $this->withBasicAuth('someone', 'open-sesame')->get('/')->assertUnauthorized();

    config(['operations.staging.access_password' => null]);
    $this->withBasicAuth('staging', '')->get('/')->assertUnauthorized();
});

it('STG-01 shows the test-site banner on every page and tells search engines to stay away', function (): void {
    onStaging();

    foreach (['/', '/admin/login'] as $page) {
        $response = $this->withBasicAuth('staging', 'open-sesame')->get($page)->assertOk();

        expect($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow')
            ->and($response->getContent())->toContain(StagingEnvironment::BANNER);
    }
});

it('STG-01 leaves the app APIs and the health check to their own guards', function (): void {
    onStaging();

    // No staging password prompt: the staff app is answered by its own "signed out" reply.
    $this->getJson(route('api.staff.me'))->assertUnauthorized()->assertJsonPath('error', 'signed_out')->assertHeaderMissing('WWW-Authenticate');
    $this->get('/up')->assertOk();
});

it('STG-02 fills staging with made-up data only: one sign-in per role, demo staff and bookings, none of the real employees', function (): void {
    onStaging();

    $this->seed(StagingSeeder::class);
    // Safe on every deploy: a second run adds nothing.
    $this->seed(StagingSeeder::class);

    expect(User::query()->where('email', 'like', '%@'.StagingSeeder::ACCOUNT_DOMAIN)->count())->toBe(count(StaffRole::cases()))
        ->and(Hash::check('staging-accounts', User::query()->role(StaffRole::Receptionist->value)->sole()->password))->toBeTrue()
        ->and(Employee::query()->where('is_demo', false)->count())->toBe(0)
        ->and(Employee::query()->where('is_demo', true)->count())->toBeGreaterThan(0)
        ->and(Booking::query()->count())->toBe(3)
        ->and(Mailbox::query()->sole()->driver)->toBe(Mailbox::DRIVER_FAKE)
        ->and(MailMessage::query()->count())->toBe(3)
        ->and(Mailbox::query()->sole()->users()->count())->toBe(4)
        ->and(Booking::query()->where('status', BookingStatus::CheckedIn)->count())->toBe(1)
        // Stored encrypted, so read back: every guest uses a reserved example address.
        ->and(Booking::query()->get()->every(fn (Booking $booking): bool => str_ends_with((string) $booking->lead_guest_email, '@example.test')))->toBeTrue();
});

it('STG-02 refuses to run anywhere but staging, and without a password for the accounts', function (): void {
    expect(fn () => $this->seed(StagingSeeder::class))->toThrow(RuntimeException::class, 'staging');

    onStaging();
    config(['operations.staging.account_password' => null]);

    expect(fn () => $this->seed(StagingSeeder::class))->toThrow(RuntimeException::class, 'STAGING_ACCOUNT_PASSWORD');
});

it('STG-02 adds no demo rooms, website or menu beside the lodge\'s own once those were copied in, and still makes the people up', function (): void {
    onStaging();
    Setting::query()->create(['group' => 'staging', 'key' => StagingSeeder::CONTENT_COPIED, 'label' => 'Content copied', 'value' => '2026-12-08', 'type' => 'string']);
    $own = AccommodationType::factory()->create(['name' => 'The lodge\'s own room type', 'is_active' => true]);
    Room::factory()->for($own, 'accommodationType')->create();

    $this->seed(StagingSeeder::class);

    expect(AccommodationType::query()->pluck('name')->all())->toBe(['The lodge\'s own room type'])
        ->and(User::query()->where('email', 'like', '%@'.StagingSeeder::ACCOUNT_DOMAIN)->count())->toBe(count(StaffRole::cases()))
        ->and(Employee::query()->where('is_demo', false)->count())->toBe(0)
        ->and(Booking::query()->get()->every(fn (Booking $booking): bool => str_ends_with((string) $booking->lead_guest_email, '@example.test')))->toBeTrue();
});

it('VERIFY-3 enrols the made-up administrator for two-step sign-in when staging has an authenticator secret, and the panel then asks for a real code', function (): void {
    onStaging();
    $secret = (new Google2FA)->generateSecretKey(16);
    config(['operations.staging.admin_authenticator_secret' => strtolower($secret)]);

    $this->seed(StagingSeeder::class);
    $administrator = User::query()->where('email', 'administrator@'.StagingSeeder::ACCOUNT_DOMAIN)->sole();
    $manager = User::query()->where('email', 'manager@'.StagingSeeder::ACCOUNT_DOMAIN)->sole();

    expect($administrator->getAppAuthenticationSecret())->toBe($secret)
        ->and($manager->getAppAuthenticationSecret())->toBeNull();

    config(['operations.staging.enabled' => false]);
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $page = Livewire::test(Login::class)
        ->set('data.email', $administrator->email)
        ->set('data.password', 'staging-accounts')
        ->call('authenticate');

    $this->assertGuest();
    expect($page->get('userUndertakingMultiFactorAuthentication'))->not->toBeNull();

    $page->set('data.multiFactor.app.code', '000000')->call('authenticate');
    $this->assertGuest();

    $page->set('data.multiFactor.app.code', (new Google2FA)->getCurrentOtp($secret))->call('authenticate')->assertHasNoErrors();
    $this->assertAuthenticatedAs($administrator);
});

it('VERIFY-3 leaves two-step sign-in for the person to set up when staging has no authenticator secret, and refuses a malformed one', function (): void {
    onStaging();
    $this->seed(StagingSeeder::class);

    expect(User::query()->where('email', 'administrator@'.StagingSeeder::ACCOUNT_DOMAIN)->sole()->getAppAuthenticationSecret())->toBeNull();

    config(['operations.staging.admin_authenticator_secret' => 'not a secret']);

    expect(fn () => $this->seed(StagingSeeder::class))->toThrow(RuntimeException::class, 'STAGING_ADMIN_AUTHENTICATOR_SECRET');
});
