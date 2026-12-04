# Testing

- Framework: **Pest 4** on PHPUnit 12.
- Database: **PostgreSQL** `baselineCL_testing`, never SQLite, so constraints, exclusion rules and locking behave as in production.
- Feature tests use `RefreshDatabase` and seed staff roles automatically (`tests/Pest.php`).
- Helper: `staffUser(StaffRole::Owner)` creates a user with the given roles.

## Commands

```powershell
php artisan test --compact
php artisan test --compact --filter=Availability
php vendor/bin/pint
npm run build
```

## Conventions
- Name tests after behaviour and, where possible, the requirement ID, e.g. `it('BOOK-04 releases expired holds')`.
- Concurrency tests open **separate database connections** to prove that only one of two simultaneous bookings for the last room succeeds (INV-03, INV-04).
- Never fake a pass. If a test can't run (e.g. it needs a real device), mark it skipped with the reason.

## Results log

| Date | Milestone | Tests | Result |
|---|---|---|---|
| 2026-11-20 | M1 | 31 | All passed |
| 2026-11-21 | M2 | 81 | All passed (incl. 2 two-connection concurrency tests) |
| 2026-11-21 | M3 | 144 | All passed. Manual check of homepage and availability page at desktop and 375 px. |
| 2026-11-21 | M4 | 186 | All passed. Manual end-to-end booking + fake Instant EFT payment in the browser. |
| 2026-11-21 | M5 | 215 | All passed. Admin reception screens covered by Livewire tests; not yet clicked through by a person (needs 2FA sign-in). |
| 2026-11-21 | M6 | 244 | All passed. Memory limit for tests raised to 512 MB. WhatsApp price-list page checked in the browser. |
| 2026-11-21 | M7 | 289 | All passed. Portal pages checked in the browser at 375 px; admin portal screens covered by Livewire tests. |
| 2026-11-21 | M8 | 322 | All passed. New admin and staff screens covered by Livewire tests only (sign-in needed for a manual check). |
| 2026-11-21 | M9 | 364 | All passed. New HR and staff screens covered by Livewire tests only. |
| 2026-11-21 | M10 | 392 | All passed. Portal Book page checked in the browser at 375 px; admin and kitchen screens by Livewire tests. |
| 2026-11-21 | M11 | 410 | All passed. Owner dashboard and report archive by Livewire tests (owner sign-in needs 2FA). |
| 2026-11-21 | M12 | 425 | All passed. Channel import, iCal and monitoring by feature tests with a fake connected driver; no real provider. |
| 2026-11-21 | M13 | 433 | Privacy, security, readiness tests added; accessibility checked in the browser; backup restore test passed. |
| 2026-11-21 | Final verification | 439 | All passed (parallel). Pint, build, composer audit, npm audit clean. Fixes: role escalation, contact encryption, walk-in double payment, log masking. |
| 2026-12-02 | Workforce expansion (WFM-01..19) | 600 | All passed (parallel). Pint and build clean. New admin and staff screens by Livewire tests only (admin sign-in needs 2FA). |
| 2026-12-02 | My details fields, employee Work page (WFM-01, WFM-20) | 606 | All passed (parallel). Pint and build clean. Work page by Livewire tests only. |
| 2026-12-03 | List sorting/search/delete, attendance day/week (LIST-01..03) | 618 | All passed (parallel). Every admin list sorted by each column and searched in a test. |
| 2026-12-03 | Worker's My tasks with recurring duties and status (WFM-21) | 622 | All passed (parallel). Pint and build clean. Staff screens by Livewire tests only. |
| 2026-12-03 | Duty run with several rooms; stale off-duty after timetable change (WFM-11, ATT-03) | 624 | All passed (parallel). Pint and build clean. |
| 2026-12-03 | Editing published timetables (WFM-22) | 629 | All passed (parallel). Pint and build clean. Edit screen by Livewire test only. |
| 2026-12-03 | Prices & room closures page (INV-09) | 636 | All passed (parallel). Pint and build clean. Page by Livewire test only. |
| 2026-12-03 | One-tap duty status, already done (WFM-23) | 639 | All passed (parallel). Pint and build clean. Panel and board by Livewire tests only. |
| 2026-12-03 | Start cleaning / Room already clean for rooms without a task (WFM-23) | 641 | All passed (parallel). Pint and build clean. Laptop: Thato's page renders both buttons on her 6 rooms. |
| 2026-12-03 | Staff messages and dashboard (MSG-07, DASH-01); admin address clash fixed; PDF and picture attachments | 651 | All passed (parallel). Pint and build clean. Laptop: Thato's dashboard and Messages render. Screens by Livewire tests only. |
| 2026-12-03 | International phone input and WhatsApp links (PHONE-01), libphonenumber added | 671 | All passed (parallel). Pint and build clean. Forms by Livewire tests only (admin sign-in needed for a browser check). |
| 2026-12-03 | Tappable guest links in WhatsApp messages (PHONE-02) | 679 | All passed (parallel). Pint clean. Not checked on a phone. |
| 2026-12-03 | Email Centre step 1: receive and read (MAIL-01), imapengine added | 717 | All passed (parallel). Pint and build clean. Tests use a fake mail server; the laptop synced the Gmail test mailbox. Page not checked in a browser (admin sign-in needs the user). |
| 2026-12-03 | Email Centre step 2: write and reply (MAIL-02) | 728 | All passed (parallel). Pint and build clean. One real send to the test mailbox only. |
| 2026-12-03 | Email Centre steps 3 and 4: guest panel, teamwork (MAIL-03, MAIL-04) | 739 | All passed (parallel). Pint and build clean. |
| 2026-12-03 | Email Centre step 5: instant delivery (MAIL-05), laravel/reverb added | 748 | All passed (parallel). Pint and build clean. Real IDLE run against the test mailbox. Reverb not run on the laptop yet. |
| 2026-12-03 | Email Centre step 6: AI assistant (MAIL-06), off by default | 762 | All passed (parallel). Pint and build clean. Tests use the fake AI driver (`AI_DRIVER=fake` in phpunit.xml) and faked HTTP; no real AI calls made. |
| 2026-12-03 | Push status shown per device; message-page push test (NOTIF-02 fix 3) | 811 | All passed (parallel). Pint and build clean. Fake push driver. |
| 2026-12-03 | Push alerts sent right after changes, test alert button (NOTIF-02 fix 2) | 809 | All passed (parallel). Pint and build clean. Fake push driver; the real push still to be confirmed on a phone against Cloud. |
| 2026-12-03 | Push alerts: only an on-screen page stops a push (NOTIF-02 fix) | 806 | All passed (parallel). Pint clean. Laptop browser: the page reports `check(true)` while on screen. |
| 2026-12-04 | Smart TV Step 2: entertainment apps, rooms without Entertainment, maintenance PIN, launcher modes (TV-07, TV-08) | 817 Laravel + 16 Android unit | All passed. Pint clean (no frontend change, so no asset build). Real KM7 Plus: new build runs, Back from YouTube returns to our screen. Entertainment tile and PIN on the TV wait for the Cloud deploy; Launcher/Managed modes and HDMI-CEC untested. |
| 2026-12-04 | Smart TV News & Events tile (TV-19) and Entertainment always opening the chooser (TV-08) | 840 Laravel + 28 Android unit | All passed. Pint clean (no frontend change). APK installed on the KM7 Plus; News not yet seen on the TV (needs the Cloud deploy). |
| 2026-12-05 | Android staff app, first version (MP-06, repo `lodge-nyala-staff`) | 10 Android unit | All passed (`gradlew testDebugUnitTest`), debug APK built. Cloud sign-in endpoint answered as expected for a wrong login. Not yet tried on a phone with a real staff login. |
| 2026-12-05 | Breakfast ordered ahead by 06:00 on the morning (LSR-04, TV-12) | 891 Laravel + 38 Android unit | All passed (parallel). Pint and build clean. Migration run on baselineCL (nullable columns). Not yet seen on the TV or on Cloud. |
| 2026-12-05 | Smart TV Order Food and Check Out tiles, feedback (TV-12, TV-14, TV-15) | 887 Laravel + 36 Android unit | All passed (parallel). Pint clean (no frontend change). Migration run on baselineCL (one nullable column). APK built; not yet tried on the KM7 Plus. |
| 2026-12-05 | Firebase push driver for the staff app (MP-04, PEND-19) | 877 | All passed (parallel). Pint clean (no frontend change). Google and Firebase faked (`Http::preventStrayRequests`); not tried against a real Firebase project yet. |
| 2026-12-04 | Offline sync and safe retries for the staff apps (MP-05) | 871 | All passed (parallel). Pint clean (no frontend change). Migration run on baselineCL (new tables only). |
| 2026-12-04 | Phone push for the staff apps, log driver (MP-04) | 861 | All passed (parallel). Pint clean (no frontend change). Log driver only; no live push provider tried. |
| 2026-12-04 | Live update signals for the staff apps (MP-03) | 858 | All passed (parallel). Pint clean (no frontend change). Reverb tested against a closed port (outage) and with faked events; not tried against a running Reverb. |
| 2026-12-04 | Staff API tasks, messages, day card, alerts (MP-02) | 854 | All passed (parallel). Pint clean (no frontend change). |
| 2026-12-04 | Staff API sign-in and devices (MP-01), laravel/sanctum added | 849 | All passed (parallel). Pint clean (no frontend change). |
| 2026-12-04 | Smart TV verified mode in the admin (TV-07) and offline screen (TV-20) | 841 Laravel + 29 Android unit | All passed. Pint clean (no frontend change). APK installed on the KM7 Plus; owner checked Home button, a restart and a full power cycle all return to Lodge@Nyala after the Google apps were switched off. |
| 2026-12-04 | Smart TV My Stay (TV-13) | 836 Laravel + 27 Android unit | All passed. Pint clean (no frontend change). APK installed on the KM7 Plus; My Stay not yet seen on the TV (needs the Cloud deploy). |
| 2026-12-04 | Smart TV Wi-Fi and Lodge Info screens (TV-19) | 831 Laravel + 26 Android unit | All passed. Pint clean (no frontend change). APK installed on the KM7 Plus; the screens not yet seen on the TV (need the Cloud deploy, and the Wi-Fi details entered in TV settings). |
| 2026-12-04 | Smart TV Step 3, Laravel side: TV request menu, requests and messages API (TV-10, TV-11) | 826 Laravel + 25 Android unit | All passed. Pint clean (no frontend change). APK installed on the KM7 Plus; not yet tried on the TV (needs the Cloud deploy and a checked-in guest). |
| 2026-12-04 | Smart TV Android app, first version (`C:\Projects\lodge-nyala-tv`; TV-02, TV-03, TV-04, TV-06) | 14 (Android unit) | All passed (`gradlew testDebugUnitTest`), debug APK built. Real MECOOL KM7 Plus (Android 14 / API 34, 32-bit): installed, paired via the Cloud admin, welcome screen shown, token kept after restart, remote focus works. No emulator. Revoke/disable on the TV, offline behaviour and the Xiaomi box not tried yet. |
| 2026-12-03 | Push alerts to staff devices (NOTIF-02), minishlink/web-push added | 804 | All passed (parallel). Pint and build clean. Tests use a fake push driver; no real push was sent. Laptop browser: the switch says it needs https (laptop is http). |
| 2026-12-03 | Installable staff app (APP-01) | 796 | All passed (parallel). Pint and build clean. Laptop browser: manifest, icons and `/app` redirect work; installing needs https, so the Install button could not be tried on the laptop (card checked by forcing it visible). |
| 2026-12-03 | Staff sound alerts (NOTIF-01) | 788 | All passed (parallel). Pint and build clean. Speaker button and sounds checked in the browser on the admin and staff apps; a live alert was not triggered on the laptop (no test data created). |
| 2026-12-03 | Smart TV Step 1, Laravel side: devices, pairing, device API, welcome data, TV settings (TV-01 … TV-06) | 780 | All passed (parallel). Pint and build clean. Devices and TV settings pages checked in the browser. No Android app or real TV yet. Also fixed a flaky MAIL-02 template test (random non-ASCII manager names are encoded in the raw email). |
| 2026-12-03 | Price-list booking: no ticked greyed-out payment choice; notice when bank transfer is not set up (WA-02) | 681 | All passed (parallel). Pint and build clean. Laptop: price-list booking page shows the notice and a turned-off button. |

## Global acceptance criteria (FINAL_SPECIFICATION §23)

| # | Criterion | Demonstrated by |
|---|---|---|
| 1 | Every source uses the same inventory checks; no overlapping assignments, even concurrently | `tests/Concurrency/LastRoomRaceTest` (two real connections, "INV-03 lets exactly one of two bookings for the last room succeed"), "INV-04 lets the database refuse overlapping active assignments", `ChannelsTest` "DEC-02 never overbooks", `ChannelsTest` iCal clash test |
| 2 | Booking, payment and room-readiness statuses separate and correct | `BOOK-03` state-machine tests, `PAY-07` tests, `HousekeepingTest` HK-06 tests |
| 3 | EFT verification, duplicate/out-of-order webhooks, late payments, dual-approval refunds | "PAY-07 never confirms a booking on proof of EFT alone", "PAY-06 processes a duplicated webhook only once", "PAY-06 ignores a failure that arrives after the success", "PEND-02 flags money that arrives after the hold expired, then reinstates if the room is free" (all `PaymentsTest`), "DEC-06 needs a second, different person", "DEC-06 is also enforced by the database" |
| 4 | QR alone reveals nothing; portal ends at checkout/reassignment; OTP limits | `PortalAccessTest` GST-02 (anti-enumeration, 5 tries, 3 sends/15 min, expiry, device rate limit) and GST-06 (checkout, room move, QR replaced, revoke) |
| 5 | Clean → inspect → fail → rework → re-inspect → Ready | "HK-05 sends failed items back to the same worker as rework and inspects again", "HK-06 sends a finished checkout clean to inspection, and a pass makes the room ready" |
| 6 | Off-duty never absent; duplicate attendance imports have no effect | "EMP-04 never marks off-duty staff absent", "ATT-02 imports a CSV once: importing it again adds nothing" |
| 7 | Role permissions and audit logs for sensitive actions | Policy tests in every milestone; `PrivacyAndSecurityTest` "SEC-02 refuses a housekeeping worker on a payment screen and logs the attempt"; audit assertions on refunds, corrections (ATT-04), overrides (HK-06), anonymisation |
| 8 | 17:00 report generates, delivers, logs and retries | `ReportsTest` REP-03 tests (once per day, email + push log, retries with back-off, no guest data in email) |
| 9 | Backup restore tested and documented | `php artisan backup:restore-test` — passed 21 Nov 2026 (docs/BACKUP_RESTORE.md results log) |
| 10 | No demo content/accounts/fake drivers in production; PENDING flagged | `php artisan app:production-check`; "ACC-10 blocks go-live while demo data, demo accounts or fake drivers are active" |

Run time: about 5–10 minutes one at a time, or about **3 minutes in parallel**: `php artisan test --parallel --processes=4` (paratest comes with Pest; 4 workers were as fast as 12 on the development laptop). Each worker gets its own copy of the test database (`baselineCL_testing_test_1`, `_2`, …), created and reused automatically. Never point these at the live or another project's database.
