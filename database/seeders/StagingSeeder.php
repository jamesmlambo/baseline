<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Bookings\CreateReservation;
use App\Actions\Bookings\Data\ReservationRequest;
use App\Actions\Reception\CheckIn;
use App\Enums\BookingSource;
use App\Enums\BookingStatus;
use App\Enums\MailFolderRole;
use App\Enums\StaffRole;
use App\Http\Middleware\StagingEnvironment;
use App\Models\AccommodationType;
use App\Models\Booking;
use App\Models\Mailbox;
use App\Models\Setting;
use App\Models\User;
use App\Services\MailCentre\MessageStore;
use App\Support\StayDates;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

/**
 * Everything the test copy of the site (staging) needs, and nothing real: the site's set-up, DEMO rooms, menu,
 * services and staff, one sign-in for every staff role and a few made-up bookings.
 *
 * It never adds the lodge's real employees (WorkforceSeeder is left out on purpose) and never runs on the live
 * site. Safe to run on every deploy: it only adds what is missing.
 */
class StagingSeeder extends Seeder
{
    /** The demo staff seeder gives a demo employee record to the accounts on this (reserved, unreachable) domain. */
    public const ACCOUNT_DOMAIN = 'baseline-lodge.test';

    /** Set when the lodge's rooms, website, menu and services were copied in from the live site (never people). */
    public const CONTENT_COPIED = 'staging.content_copied_at';

    /** Made-up guests: reserved example names, addresses and numbers only. */
    private const GUESTS = [
        ['first' => 'Demo', 'last' => 'Arriving-Today', 'email' => 'arriving@example.test', 'phone' => '082 555 0101', 'in_days' => 0, 'nights' => 2, 'check_in' => false],
        ['first' => 'Demo', 'last' => 'In-House', 'email' => 'inhouse@example.test', 'phone' => '082 555 0102', 'in_days' => 0, 'nights' => 3, 'check_in' => true],
        ['first' => 'Demo', 'last' => 'Next-Week', 'email' => 'nextweek@example.test', 'phone' => '082 555 0103', 'in_days' => 7, 'nights' => 2, 'check_in' => false],
    ];

    public function run(): void
    {
        if (! StagingEnvironment::active()) {
            throw new RuntimeException('StagingSeeder may only run on the staging (test) site.');
        }

        $this->refuseAnythingButStaging();

        $this->call(RoleSeeder::class);
        $administrator = $this->accounts();

        // Once the lodge's own rooms, website, menu and services have been copied in, the DEMO ones are not added
        // beside them. Everything about people (staff, guests, bookings, mail) stays made-up either way.
        $demoContent = Setting::query()->where('key', self::CONTENT_COPIED)->exists()
            ? []
            : [DemoAccommodationSeeder::class, DemoWebsiteSeeder::class, DemoMenuSeeder::class, DemoLeisureSeeder::class];

        $this->call([
            SettingSeeder::class,
            WebsiteContentSeeder::class,
            MessageTemplateSeeder::class,
            TaskChecklistSeeder::class,
            ChannelSeeder::class,
            ...$demoContent,
            DemoStaffSeeder::class,
            WorkforceCatalogueSeeder::class,
        ]);

        $this->bookings($administrator);
        $this->simulatedMail();
    }

    /**
     * R4-07: the staging switch alone is a setting, and a setting can be wrong. Before anything is written, the
     * database really connected to must be the one named for staging, must not look like the live one, and every
     * outside service must be on its stand-in. Anything else stops the seeder with nothing changed.
     */
    public static function isTheStagingDatabase(string $connected, string $expected): bool
    {
        $name = strtolower($connected);

        return $expected !== '' && $connected === $expected && ! str_contains($name, 'prod') && ! str_contains($name, 'live');
    }

    private function refuseAnythingButStaging(): void
    {
        $expected = (string) config('operations.staging.database');
        $connected = (string) (DB::selectOne('select current_database() as name')->name ?? '');

        if ($expected === '') {
            throw new RuntimeException('Set STAGING_DATABASE to the name of the staging database before seeding it.');
        }

        if (! self::isTheStagingDatabase($connected, $expected) || DB::connection()->getDatabaseName() !== $expected) {
            throw new RuntimeException('StagingSeeder refuses to run: the connected database is not the one named for staging.');
        }

        $standIns = [
            'payments.gateway' => ['fake'],
            'messaging.sms' => ['log', 'fake'],
            'messaging.whatsapp' => ['log', 'fake'],
            'mail.default' => ['log', 'array'],
            'mail_centre.fake_servers' => [true],
        ];

        foreach ($standIns as $key => $allowed) {
            if (! in_array(config($key), $allowed, true)) {
                throw new RuntimeException("StagingSeeder refuses to run: [{$key}] is not set to a stand-in.");
            }
        }
    }

    /**
     * MAIL-01: a pretend mailbox with a few made-up emails, so the Email Centre can be tried. It uses the fake mail
     * driver: nothing is fetched from, or sent to, a real mail server.
     */
    private function simulatedMail(): void
    {
        if (Mailbox::query()->exists()) {
            return;
        }

        try {
            $mailbox = Mailbox::query()->create([
                'name' => 'Front desk (simulated)',
                'address' => 'frontdesk@mail.example.test',
                'imap_host' => 'imap.example.test',
                'imap_port' => 993,
                'imap_security' => 'ssl',
                'smtp_host' => 'smtp.example.test',
                'smtp_port' => 587,
                'smtp_security' => 'starttls',
                'username' => 'frontdesk@mail.example.test',
                'password' => 'not-a-real-password',
                'is_active' => true,
                'import_days' => 30,
                'save_sent_copy' => false,
                'driver' => Mailbox::DRIVER_FAKE,
            ]);

            // The Email Centre shows a mailbox only to the staff it has been given to.
            $mailbox->users()->syncWithoutDetaching(
                User::query()->role([StaffRole::Administrator->value, StaffRole::Owner->value, StaffRole::Manager->value, StaffRole::Receptionist->value])
                    ->where('email', 'like', '%@'.self::ACCOUNT_DOMAIN)->pluck('id')->all(),
            );

            $emails = [
                ['Demo Enquirer', 'enquiry@example.test', 'Do you have a room for two next weekend?', 'Good day. We are two adults looking for two nights next weekend. Is breakfast included? Thank you.'],
                ['Demo In-House', 'inhouse@example.test', 'Late check-out on our last day', 'Hello. Could we please check out at 12:00 instead of 10:00 on our last day? Thank you.'],
                ['Demo Supplier', 'supplier@example.test', 'Linen delivery on Thursday', 'Good morning. Your linen order will be delivered on Thursday before 10:00. Regards.'],
            ];

            foreach ($emails as $index => [$name, $from, $subject, $body]) {
                app(MessageStore::class)->save($mailbox, null, MailFolderRole::Inbox, null, implode("\r\n", [
                    "From: {$name} <{$from}>",
                    'To: Front desk <frontdesk@mail.example.test>',
                    "Subject: {$subject}",
                    'Date: '.now()->subHours(($index + 1) * 3)->toRfc2822String(),
                    'Message-ID: <staging-'.($index + 1).'@example.test>',
                    'MIME-Version: 1.0',
                    'Content-Type: text/plain; charset=utf-8',
                    '',
                    $body,
                    '',
                ]));
            }
        } catch (Throwable $exception) {
            $this->command?->warn("Simulated mailbox was not created: {$exception->getMessage()}");
        }
    }

    /**
     * One sign-in for each staff role. They all share the password set for staging, which is kept in the hosting
     * settings and never in the code.
     */
    private function accounts(): User
    {
        $password = (string) config('operations.staging.account_password');

        if ($password === '') {
            throw new RuntimeException('Set STAGING_ACCOUNT_PASSWORD before seeding the staging accounts.');
        }

        $administrator = null;

        foreach (StaffRole::cases() as $role) {
            $user = User::query()->firstOrNew(['email' => str_replace('_', '.', $role->value).'@'.self::ACCOUNT_DOMAIN]);
            $user->forceFill([
                'name' => 'Staging '.$role->label(),
                'password' => $password,
                'is_active' => true,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
            $user->syncRoles([$role->value]);

            if ($role === StaffRole::Administrator) {
                $administrator = $user;
                $this->enrolAuthenticator($user);
            }
        }

        return $administrator ?? throw new RuntimeException('No administrator role to create.');
    }

    /**
     * Gives the made-up administrator a real authenticator-app enrolment when a secret is set for staging, so the
     * admin panel's two-step sign-in is answered with real codes there. Nothing is switched off: without the setting
     * the account is sent to set two-step sign-in up at first sign-in, like anyone else.
     */
    private function enrolAuthenticator(User $administrator): void
    {
        $secret = strtoupper(trim((string) config('operations.staging.admin_authenticator_secret')));

        if ($secret === '') {
            return;
        }

        if (preg_match('/^[A-Z2-7]{16,64}$/', $secret) !== 1) {
            throw new RuntimeException('STAGING_ADMIN_AUTHENTICATOR_SECRET must be 16 to 64 base32 characters (A to Z and 2 to 7).');
        }

        if ($administrator->getAppAuthenticationSecret() !== $secret) {
            $administrator->saveAppAuthenticationSecret($secret);
        }
    }

    /**
     * A few made-up bookings, added once. A problem here is reported but never stops a deploy: the site is still
     * usable and bookings can be made by hand.
     */
    private function bookings(User $administrator): void
    {
        if (Booking::query()->exists()) {
            return;
        }

        $type = AccommodationType::query()->where('is_active', true)->orderBy('sort_order')->first();

        if ($type === null) {
            return;
        }

        $today = CarbonImmutable::today('Africa/Johannesburg');

        foreach (self::GUESTS as $guest) {
            try {
                $arrival = $today->addDays($guest['in_days']);
                $booking = app(CreateReservation::class)->handle(new ReservationRequest(
                    type: $type,
                    stay: new StayDates($arrival, $arrival->addDays($guest['nights'])),
                    adults: 2,
                    children: 0,
                    firstName: $guest['first'],
                    lastName: $guest['last'],
                    email: $guest['email'],
                    phone: $guest['phone'],
                    source: BookingSource::Phone,
                    status: BookingStatus::Confirmed,
                    termsAccepted: true,
                    createdBy: $administrator,
                ));

                if ($guest['check_in']) {
                    app(CheckIn::class)->handle($booking, $administrator, ['full_name' => $guest['first'].' '.$guest['last'], 'number_of_guests' => 2]);
                }
            } catch (Throwable $exception) {
                $this->command?->warn("Staging booking for {$guest['last']} was not created: {$exception->getMessage()}");
            }
        }
    }
}
