# Architecture decisions

Record every compatibility or design decision here (MASTER_PROMPT §0).

| Date | Decision | Why |
|---|---|---|
| 2026-11-20 | Database is `baselineCL` / `baselineCL_testing`, not `baseline_lodge` | `baseline_lodge` belongs to another Laravel project (user instruction). |
| 2026-11-20 | Running on PHP 8.5 (Herd) instead of the 8.4 target | Every installed package resolved on 8.5 without conflicts. |
| 2026-11-20 | Filament 5.11 for `/admin` and `/staff` | Latest stable release that supports Laravel 13. |
| 2026-11-20 | **Filament's built-in multi-factor auth instead of Laravel Fortify** | Only staff sign in, and only through the Filament panels. Filament provides TOTP + recovery codes, login throttling and password reset, so Fortify would duplicate them. Fortify was removed. |
| 2026-11-20 | 2FA required for **every** `/admin` user (including Content editor) | Filament evaluates the "required" flag when routes are registered, before a user exists, so it can't vary by role. This is stricter than SEC-03, never looser. `/staff` keeps 2FA optional. |
| 2026-11-20 | Roles are a PHP enum (`StaffRole`) backed by spatie/laravel-permission roles | Type-safe role checks in code, with DB-backed assignment. Finer permissions will be added per module. |
| 2026-11-20 | Role changes go through `syncRoles()` and permission events (`events_enabled = true`) | So every role change reaches the audit log with who made it. |
| 2026-11-20 | Pest 4 on PHPUnit 12, against PostgreSQL | MASTER_PROMPT requires PostgreSQL for tests so constraints behave as in production. |
| 2026-11-20 | Settings are a key/value table with `is_pending_client_decision` + `decision_reference` | Makes PEND items in FINAL_SPECIFICATION §3.2 visible and auditable in admin. |
| 2026-11-20 | App timezone `Africa/Johannesburg` | Business times are SAST. Timestamp columns use `timestampTz`. |
| 2026-11-21 | Inventory = `room_nights` ledger with a **partial unique index** on active claims, plus a **GiST exclusion constraint** on `booking_rooms` | Two independent database guarantees against double-booking, as INV-03/04 require. Released rows stay as history. |
| 2026-11-21 | Conflicts detected by SQLSTATE `23505`/`23P01`, retried room by room in savepoints | No application-level locks needed. The database decides who wins a race; the loser tries the next free room or gets a clear "no longer available". |
| 2026-11-21 | Stay ranges are `[arrival, departure)`; room blocks use the same exclusive end ("back in service on") | Same-day turnover works naturally (one guest departs, the next arrives). |
| 2026-11-21 | Seasonal rates use inclusive ranges, with no overlap per type (exclusion constraint) | Staff think in "first night / last night". Each night has exactly one price. |
| 2026-11-21 | Booking status changes only through `BookingStateMachine` | One place for transition rules, history and inventory release (BOOK-03). |
| 2026-11-21 | Rate plans deferred to M4 | The spec lists them under INV-01, but there's no client input on which plans exist. Base + seasonal rates cover pricing until then. |
| 2026-11-21 | Local dev runs on port **8001** | Port 8000 is taken by the user's other Laravel project. |
| 2026-11-21 | Public site is plain Blade + Tailwind, no Livewire, JS-free mobile menu (`<details>`) | Fast, accessible and cacheable. Livewire comes in where interactivity is needed (M4 booking flow, M7 guest portal). |
| 2026-11-21 | Media via `spatie/laravel-medialibrary` on the public disk, with queued WebP conversions and responsive srcsets | MASTER_PROMPT names it. Covers WEB-03 responsive images. |
| 2026-11-21 | EXIF stripped by re-encoding the original on `MediaHasBeenAddedEvent` | Conversions alone would leave GPS data in the publicly served original (SEC-08). |
| 2026-11-21 | CMS HTML sanitised at render time with Symfony HtmlSanitizer (already a Filament dependency) | Defence against a compromised editor account; no new package. |
| 2026-11-21 | Sitemap and redirects built in-house, not with `spatie/laravel-sitemap` | A few dozen URLs and one table; a package would add more than it saves. |
| 2026-11-21 | `/book` saves an enquiry, not a booking, until M4 | The online booking flow needs payment rules (M4). An enquiry never claims inventory, so there's no risk of phantom holds. |
| 2026-11-21 | Catch-all `/{slug}` for CMS pages excludes `admin`, `staff`, `stay`, `livewire`, `storage`, `up` | Stops CMS slugs shadowing app routes. Page slugs are also validated against reserved words. |
| 2026-11-21 | Separate tables for quotations, invoices, receipts, credit notes; shared polymorphic `document_lines` | Spec requires separate entities (PAY-01) without duplicating line logic. |
| 2026-11-21 | Document numbers from a locked `document_sequences` row inside the issuing transaction | Gap-free, race-free sequential numbers (PAY-02). |
| 2026-11-21 | Immutability enforced in model events (`IsIssuedDocument`) | Any code path that tries to edit an issued document fails loudly (PAY-03). |
| 2026-11-21 | Payment status derived from the payments ledger (`PaymentLedger::sync`), never typed in | One source of truth; proof of EFT can never become "paid" (PAY-07). |
| 2026-11-21 | Webhooks: event row with unique (gateway, event_id) in its own savepoint | Idempotency without poisoning the outer transaction (PAY-06). |
| 2026-11-21 | Dual refund approval enforced in code **and** a DB CHECK (`approved_by <> requested_by`) | DEC-06 cannot be bypassed even by a bug. |
| 2026-11-21 | Fake payment gateway + `/dev/fake-gateway` page, not registered in production | Exercise the full flow, signatures included, with no real money until a provider is chosen (PEND-07). |
| 2026-11-21 | `Expired → Confirmed` allowed only via `ReinstateBooking`, guarded by "rooms must be re-claimed" | Implements the PEND-02 interim rule without letting a booking hold nothing. |
| 2026-11-21 | Guest email/phone encrypted with HMAC lookup hashes | SEC-07 and BOOK-06 together. |
| 2026-11-21 | PDFs use built-in Helvetica | DejaVu embedding made each PDF ~880 KB; Helvetica gives ~2 KB and covers the characters used. |
| 2026-11-21 | Reception bookings always start as a hold with a staff-chosen expiry | No uncontrolled indefinite holds while hold policy is pending (PEND-01). |
| 2026-11-21 | One `Messenger` with an idempotency key per message, every attempt stored (including skips with a reason) | MSG-02/05: no double messages on retries or repeated scheduler runs; staff can see exactly what a guest received and why something wasn't sent. |
| 2026-11-21 | Spend counted from queued + sent messages' cost; critical templates bypass the cap | MSG-06 hard stop without blocking payment confirmations. |
| 2026-11-21 | Time-based automations in one idempotent command every 5 minutes | Simpler than per-message schedules; repeats are harmless. |
| 2026-11-21 | WhatsApp click-to-chat (`wa.me`) for staff-sent price lists | Works today from the lodge's own WhatsApp with no API or provider contract. |
| 2026-11-21 | Price lists never hold rooms; bookings from them go through the normal flow with source WhatsApp | WA-03: availability re-checked at booking; one booking engine. |
| 2026-11-21 | Booking balance summed over all non-voided invoices (`Booking::balanceDue`) | Extensions and added charges are billed on supplementary invoices, because issued invoices are immutable. |
| 2026-11-21 | Document QR = `/admin/scan?code=<32 random chars>`, revocable per booking | Opaque, no personal data (REC-07); only opens inside an authenticated admin session; every scan audited. |
| 2026-11-21 | Camera scanning with `jsqr` in the browser, plus USB-scanner/typed input | `BarcodeDetector` isn't available in Chrome on Windows; jsQR works everywhere and keeps images on the device. |
| 2026-11-21 | Offline contingency = printable arrivals sheet, not a browser cache | Shared, unmanaged reception devices can't keep cached guest data secure; OFF-03 allows the printed fallback. |
| 2026-11-21 | Room calendar rendered server-side from the room-night ledger (no FullCalendar package) | Shows exactly what the booking engine holds; fewer dependencies. |
| 2026-11-21 | Guest register required fields are a setting (`register.required_fields`) | The legal requirement is unverified (REC-04, COMPLIANCE_TODO). |
| 2026-11-21 | Concurrency tests use `DatabaseTruncation` and a second connection | `RefreshDatabase` transactions are invisible to other connections, so a true race can't be shown with them. |
| 2026-11-21 | Room QR identifies the room only; access needs a 6-digit SMS code to a phone on the stay | A photographed or left-behind QR gives a later guest or visitor nothing (GST-01/02). |
| 2026-11-21 | Portal session bound to stay, room, QR token hash and phone; re-checked on every request | Check-out, room move, QR rotation, phone removal or "End access" end access immediately without tracking sessions (GST-06). |
| 2026-11-21 | Portal codes sent straight to the provider, logged with the code blanked | Staff can see a code was sent but can never read it (GST-03). |
| 2026-11-21 | Room service billed when reception marks it done, inside a row lock | No charges for orders that never arrived; double clicks can't bill twice. |
| 2026-11-21 | Reception alert = Livewire poll (15 s) + Web Audio chime on every admin page | No websockets or push service needed yet (M11 may replace it). |
| 2026-11-21 | Review publish needs consent in code **and** a DB CHECK | A review can never go public without the guest's permission. |
| 2026-11-21 | One `tasks` table for housekeeping, grounds and maintenance, with a unique idempotency key for system-created tasks | Checkout, deep-clean and schedule runs can retry safely (CHK-04); one task list for staff. |
| 2026-11-21 | Room readiness is an explicit `rooms.cleaning_status`, changed only through `TaskManager::setRoomStatus` (audited) | HK-06 needs a clear Ready gate and a trail of who changed it. |
| 2026-11-21 | Turnover runs as a queued job after the checkout commits | Checkout stays fast and never half-creates turnover; the job is idempotent. |
| 2026-11-21 | Rework = a child task with only the failed items, for the same worker; its completion opens a new inspection | HK-05 rework and re-inspection with one mechanism and a full history. |
| 2026-11-21 | Stock is a movement ledger with no editable quantity; rows are immutable | HK-09: counts can always be explained; corrections are visible adjustments. |
| 2026-11-21 | Check-in warns, but does not block, when the room isn't Ready | Blocking would stop reception when the inspector is unavailable; the owner override exists for the Ready gate itself. |
| 2026-11-21 | Raw `attendance_punches` (immutable, composite dedup key) kept apart from derived `attendance_days` | ATT-02: re-imports are harmless, and attendance can always be recalculated or explained from the source events. |
| 2026-11-21 | Roster resolved on the fly (change → leave → holiday → weekly pattern) instead of storing every future day | Fewer rows, and a roster or leave change takes effect everywhere at once. |
| 2026-11-21 | A rostered day is only decided after its clock-out window closes; corrected days are never recalculated | Avoids premature "Absent" and protects audited manual corrections (ATT-03/04). |
| 2026-11-21 | Off-duty suppression lives in `StaffAlert::via()` | EMP-04 applies to every staff notice in one place; urgent notices bypass it. |
| 2026-11-21 | HR access = Owner and Manager only, not Administrator | The administrator role is technical (users, settings); employee and attendance records are personal data (PRIV-01). |
| 2026-11-21 | Hikvision adapter is a stub behind `AttendanceSource`; CSV import is the working path | No live integration until the device test passes (ATT-06); CSV works with the device's own export today. |
| 2026-11-21 | Spa therapists/rooms held in `service_booking_resources` with a GiST exclusion constraint | LSR-03: the database itself refuses double-booking, the same guarantee as room inventory. |
| 2026-11-21 | Service capacity checked under a `FOR UPDATE` lock on the service row | Simple and correct for low booking volumes; no ledger rows per slot needed. |
| 2026-11-21 | Walk-in sales use invoices/receipts with no booking (`invoiceForWalkIn`, `recordWalkIn`) | Day visitors get proper sequential financial documents without a fake room booking. |
| 2026-11-21 | Room charges for services are added on completion, not at booking | Same rule as room service: cancellations and no-shows never need a credit note. |
| 2026-11-21 | Kitchen tickets copy items and allergens at order time | The kitchen sees what was ordered even if the menu changes later. |
| 2026-11-21 | Metrics computed live by `ReportMetrics`; the daily report stores a JSON snapshot | The dashboard is always current, while the 17:00 report stays exactly as sent (REP-03/04). |
| 2026-11-21 | Room revenue spreads a room's accommodation total evenly over its nights | Rates aren't stored per night; even spreading gives a stable, explainable ADR (docs/REPORT_METRICS.md). |
| 2026-11-21 | `reports:daily` runs every minute and is idempotent instead of one 17:00 cron entry | A missed run (deploy, outage) catches up automatically and the report time stays a setting. |
| 2026-11-21 | Web push behind `PushNotifier` with a log driver; log deliveries recorded as "skipped" | No live integration or new package without approval, and the delivery log never claims a push was sent. |
| 2026-11-21 | Campaign attribution = first-touch utm values or referrer host, kept in the session | REP-06 tracking without third-party scripts, cookies or personal data. |
| 2026-11-21 | PEND-08 interim: custom Laravel behind a `ChannelManager` interface (null driver) | Keeps both options open (channel manager or hybrid PMS); the exception queue and import rules are the same either way. |
| 2026-11-21 | OTA reservations go through `PlaceBooking` and get a physical room at import, or go to the exception queue | DEC-02: one booking engine, database-enforced inventory, never an overbooking. |
| 2026-11-21 | Date/room changes from a channel are not applied automatically | Moving a stay can collide with other bookings; a person decides, with an urgent alert. |
| 2026-11-21 | iCal imports become room blocks with reason "channel"; clashes go to the exception queue | Reuses inventory protection; reports can keep them apart from out-of-service rooms. |
| 2026-11-21 | iCal fetching off by default; manual upload/paste instead | Fetching is an outside connection, so it waits for approval (PEND-07). |
| 2026-11-21 | Anonymisation instead of deletion; invoices keep their printed name | POPIA requests without breaking immutable financial records or foreign keys; legal holds block it. |
| 2026-11-21 | Retention rules are settings with a separate on/off switch, default off | PRIV-03 / PEND-11: nothing irreversible happens until the periods are approved; the effect can be previewed. |
| 2026-11-21 | Refused access logged from the exception handler (render callback returning null) | One place covers policies, Filament and abort(403) without changing the normal 403 page. |
| 2026-11-21 | `spatie/laravel-backup` with a separate `backups` disk; restore proven by `backup:restore-test` into a `_restore_test` scratch database | The approved package; the command can only ever create/drop a database with that suffix. |
| 2026-11-21 | No Content-Security-Policy yet | Filament and Livewire rely on inline scripts; a strict CSP needs nonce support and testing at go-live. |
| 2026-11-21 | Final verification: bookings and enquiries encrypt their contact copies; booking audit entries no longer copy email/phone | SEC-07 applied consistently; no search depends on these columns. |
| 2026-11-21 | Role changes go through `SyncStaffRoles`; only an Owner grants/removes Owner | Stops an Administrator escalating to Owner (financial overrides, anonymisation). |
| 2026-12-02 | Workforce: the roster engine (`roster_patterns`) stays the only scheduling engine; a published work schedule writes dated patterns, never edits the past | One source of truth for who works when; attendance, duties and warnings all read `Roster::dayFor`. |
| 2026-12-02 | Attendance figures come only from `AttendanceSummary` (register screen, CSV, staff home) | Same numbers everywhere; clock punches stay the only evidence of attendance. |
| 2026-12-02 | "What I Am Doing" activities are a separate record (`work_activities`) and never create attendance or pay | Self-reported work must not be mistaken for verified presence; the board shows both side by side. |
| 2026-12-02 | Duties generate tasks daily with idempotency key `duty:{id}:{date}`; room responsibilities route cleans instead of making daily tasks | Safe to rerun; rooms are only cleaned when check-outs, stay-overs or management call for it. |

## TV integration map (Smart TV, TV-xx, Step 0 audit, 3 Dec 2026)

The Smart TV app (Android, separate repo `C:\Projects\lodge-nyala-tv`) is a remote control for this Laravel app. Laravel stays the only source of truth. This map records what exists today and how the TV plugs into it, so no parallel tables or flows get built.

| Area | What exists (audited) | How the TV uses it | Gap to close |
|---|---|---|---|
| Stay for a room | `PortalAccess::activeStayForRoom(Room)`: the checked-in booking whose **active** `BookingRoom` (not released) is this room. `ReassignRoom` releases the old `BookingRoom` (`released_at`) and creates the new one; `ExtendStay` changes dates only; `CheckOut` moves the booking to `checked_out`. | Every device call resolves the stay **live** from the device's room through this method, so check-in, room move, extension and checkout show on the next poll with no extra hooks. | None for the lookup. Greeting "Mr Smith" needs a title: `guests` has `first_name`/`last_name` only (no `title`). |
| Guest requests | `GuestRequest` (booking, room, type, status, details, items, total, charge_to_room, acknowledged/completed by+at, escalation). `GuestRequestType`: towels, toiletries, assistance, meal, checkout, other. `GuestRequestStatus`: new, acknowledged, done, cancelled. `GuestRequests::submit` / `acknowledge` / `complete` / `cancel`. Escalation timers in `EscalateGuestRequests` (every minute). Reception sees them in `GuestRequestResource`; `GuestPortalAlert` chimes on every admin page (poll 15 s). | TV requests are `GuestRequest`s, so they reach reception, the chime and escalation with no new screen. | No `source` or device column; `submit()` takes the room from the booking's **first** active room (wrong for multi-room bookings: the TV must pass its own room); no idempotency key; requests never create a `Task` today. |
| Staff tasks | `TaskManager::create`, `createOnce(idempotencyKey, …)`, `reportFault` (maintenance); `TaskChecklistTemplate::checklistFor(TaskType)`; `DutyAssignment` routing. | Room cleaning and maintenance requests become Tasks through `createOnce` (key `tv-request:{id}`) so they follow the existing allocation. | Mapping from TV menu items to task types (see FINAL_SPECIFICATION §19B, decision D-05). |
| Meals | `GuestRequests::orderMeal` (a service, used by `PortalController@order`): available `MenuItem`s, `MenuCategoryRule` hours, max 20 items, then `KitchenTickets::forMealOrder` → kitchen screen. Room charge is billed once, at delivery, by `GuestRequests::complete` → `AddCharge` inside a row lock. | TV orders call the same `orderMeal`, so they reach the same kitchen screen and billing. | `MenuItem` is **not** linked to `StockItem`: only `is_available` and hours can be enforced, not stock levels. No idempotency key. Room charge is the guest's choice; there is no per-booking "may charge to room" flag. |
| Money | `Booking::balanceDue()`, invoices (`voided_at` null) with lines, succeeded payments; `PaymentRecordStatus::PendingVerification`. Portal `bill` page shows exactly this. | My Stay reads the same figures; read-only. Payment happens on the phone through the portal. | None. The TV never writes money rows. |
| Messages | `GuestMessage` = guest ↔ reception chat **per booking** (direction in/out, staff reply via `GuestRequests::reply`, `read_at`). `Message` + `MessageChannel` (sms, whatsapp, email) = the **outbound provider log** with costs, caps and idempotency keys, not a chat. | TV chat = `GuestMessage`s of the current stay (reception replies from the existing screen). Announcements are a new, separate feature (TV-12). | No channel/device column on `guest_messages`. A booking with two rooms shares one conversation on both rooms' TVs. See decision D-07 about `MessageChannel`. |
| Checkout | `CheckOut::handle` (reception, owner override) and `CheckOut::byGuest` (portal: balance zero and no payment awaiting verification) → `BookingStateMachine`, farewell message (idempotent), `CreateTurnoverTasks` after commit (room Dirty + one checkout clean per room, idempotent). Portal fallback creates a `Checkout` `GuestRequest` for reception. | TV checkout calls `byGuest` (automatic mode) or creates the `Checkout` request (reception-approved mode); reception then uses the existing `handle`. Turnover tasks come for free. | No row lock around the guest checkout; no "no open meal orders" rule; no idempotency key. Portal sessions end by themselves (they require a checked-in stay); the room QR token is only rotated by hand (`rotateRoomQr`). |
| Review | `Review`, one per booking (`booking_id` unique), status pending, moderated (`ModerateReview`). | TV stars + preset comment create the booking's `Review` if none exists. | None. |
| Portal QR | `/stay/r/{token}` (room QR, then a code by SMS to a phone on the booking) and signed `/stay/link/{booking}`. | TV shows the **room QR** for typing, paying and leisure bookings. | A signed stay link on screen would let anyone who photographs the TV into the stay, so the TV uses the room QR (phone check). Path is `/stay`, not `/portal`. |
| Leisure | `Service`, `ServiceBooking`, portal `/stay/book`. | Tile opens a QR to `/stay/book`; nothing copied. | None. |
| Settings, roles, audit | `Setting::get` with `SettingSeeder` definitions (PENDING flags), spatie roles (`RoleSeeder`), activitylog on models, rate limiters in `AppServiceProvider`. | TV settings are `Setting` keys in a new group `tv`; new Filament group "Smart TV"; device and admin actions logged. | — |
| API and device auth | No `routes/api.php`, no Sanctum. | Add `routes/api.php` through `bootstrap/app.php` (no package needed), prefix `/api/tv/v1`, device middleware. | Token method: decision D-02. |
| Real-time | Reverb installed; channels only for users and mailboxes; default `BROADCAST_CONNECTION=log`. **Cloud (approved 3 Dec):** scheduler on, Reverb cluster attached, `BROADCAST_CONNECTION=reverb` set, `mail:listen` process; all take effect on the next deploy (not deployed yet). Queue default `database`. | Polling is the baseline (15–30 s on screen); Reverb only as an upgrade later. Scheduled announcements can use the scheduler once deployed. | Device auth for private channels would need its own `/broadcasting/auth` handling: later. |

## Smart TV devices and pairing (TV-01 … TV-06, Step 1)

- **Own device tokens, no Sanctum:** a token is 64 random characters, stored only as a sha256 hash on `tv_devices`. `AuthenticateTvDevice` looks it up per request; revoking clears the hash, disabling sets `disabled_at`. The APK holds nothing but this revocable token.
- **Pairing:** `DevicePairing::start` gives the TV a code (shown on screen), a pairing id and a secret; `pair` (staff, with a row lock) creates the device and keeps the token encrypted on the pairing row; `collect` hands it over once to whoever holds the secret, then forgets it.
- **Home data:** `TvHome::payload` resolves the stay live with `PortalAccess::activeStayForRoom` for the device's own room; no stay data is stored on the device row. Settings live in `Setting` group `tv` (`TvSettings`), hidden from the generic settings list.
- **Routing:** `routes/api.php` (registered in `bootstrap/app.php`), prefix `api/tv/v1`, rate limiters `tv-pairing`, `tv-pairing-status`, `tv-device` in `AppServiceProvider`.

## Smart TV food and checkout (TV-12, TV-14, TV-15)

- **`TvFood`** builds the menu from `MenuItem` and `MenuCategoryRule::closedAmong`, and places orders through `GuestRequests::orderMeal` with an `$origin` (source tv, device) so the kitchen, invoicing and the portal share one path. Idempotency keys are `tv-{device}-{key}`, with a unique-violation fallback.
- **`TvCheckout`** reads the mode from `TvSettings::checkoutModeFor($booking)` (`bookings.tv_checkout_mode` overrides the setting; `TvCheckoutMode` enum). It locks the booking row, then either calls `CheckOut::byGuest` (automatic, no blockers) or opens one `GuestRequest` of type Checkout. Answers are cached per device and key for a day, so a replay returns the first answer. Blockers: balance owed, payment pending verification, open meal request.
- Both refuse with 409 `no_stay` unless the TV sends the current `stay_key`; POSTs use the `tv-guest-action` rate limiter.
## Staff sound alerts (NOTIF-01)

`App\Livewire\StaffAlertCentre` is rendered at the end of every admin and staff page (`BODY_END` hook) and polls `check()` every 15 s with `keep-alive`. `App\Services\Notifications\StaffAlerts::snapshot()` returns, per alert kind the user's roles allow, the ids of records that currently need attention; the component keeps the last snapshot and alerts for new ids (no table, nothing stored). It shows a Filament notification and dispatches a browser event `lodge-alert` with one sound (the most important). The sound engine (`resources/views/filament/partials/alert-sounds.blade.php`, `HEAD_END` hook) makes the sounds with Web Audio and keeps per-device settings in localStorage; `sound-switch.blade.php` (`USER_MENU_BEFORE`) is the speaker button.

## Installable app and push alerts (APP-01, NOTIF-02)

`public/app.webmanifest` and `public/sw.js` (scope `/`, no page caching) make the panels installable; `/app` (`AppStartController`) picks the dashboard. Devices switch push on through `PushSubscriptionController` (one row per browser endpoint, encrypted). Saving any alert-related model (hooks in `AppServiceProvider`) makes `PushAlerts::somethingChanged()` run the check once after the response (`terminating`); `alerts:push` (every minute, one server) is the backup. Both call `PushAlerts` under a cache lock, which keeps each person's last `StaffAlerts` snapshot in the cache and sends new alerts through `PushNotifier` (`WebPushNotifier` when VAPID keys are set). `StaffAlertCentre` reports every 15 s whether the page is on screen; an on-screen page stores the snapshot it alerted on (so those are not pushed) and blocks pushes for 25 s. A page in the background does not.

## Staff API sign-in and devices (MP-01, 4 Dec 2026)

- **Sanctum 4.5 for tokens only** (owner approved the dependency, 4 Dec 2026): `config/sanctum.php` guard `[]` (no cookie sign-in on the API), token prefix `lnstaff_` (makes leaked tokens easy to spot), no expiry; devices are signed out instead. Token rows use `timestampTz` like the rest of the schema.
- **One token per device:** `SignInStaffDevice` checks the password, the staff panel rule (`canAccessPanel('staff')`, so inactive logins and logins without a role are refused with the same message) and two-factor, then creates a `staff_devices` row and a token with the single ability `staff:v1`. `RevokeStaffDevice` deletes the token and keeps the row (`revoked_at`).
- **Two-factor is the web's:** `StaffTwoFactor` uses Filament's `AppAuthentication` with the user's own secret and recovery codes (a code is accepted once). Required for admin panel users and `rolesRequiringTwoFactor`, as on the web; those without it set up are sent to the web first.
- **Every call:** `auth:sanctum` then `AuthenticateStaffDevice` (device still signed in, login still active with a staff role, HTTPS in production, last seen every 5 minutes). A missing or revoked token answers 401 `{"error":"signed_out"}` (`bootstrap/app.php`). Limits: `staff-sign-in` (5 a minute per email, 20 per address), `staff-api` (120 a minute per person).
- **Output:** `App\Http\Resources\Staff\V1` resources; errors `{error, message}`.

## First staff API features (MP-02, 4 Dec 2026)

- **Moved out of the staff screens into shared services** (the screens now call them, nothing else changed): `MyTasks` (the Today / Coming up / Done queries and making today's duty tasks, from `ListMyTasks`), `MyDay` (the home card data, from the `MyDay` widget), `StaffMessages::roleLabel` (from the Messages page). New `DeviceAlerts` keeps one alert snapshot per device on top of `StaffAlerts`.
- **Endpoints only call services:** `TaskController` → `TaskManager` (start, setProgress, markAlreadyDone, complete), `MessageController` → `StaffMessages`, `MyDayController` → `MyDay` / `DeviceAlerts`. Policies decide access (`TaskPolicy::view` / `work`, `StaffMessagePolicy::canMessage`).
- **Errors for the apps** (`bootstrap/app.php`, `api/staff/*` only): `InvalidArgumentException` from a service → 422 `{error: "refused", message}` (the same sentence the web shows), 403 → `{error: "forbidden"}` (still logged by `AccessDeniedLogger`), 404 → `{error: "not_found"}`.
- **Not yet:** the recurring-duties panel of My tasks and message attachment downloads; idempotency keys on POSTs come with step 5 (sync conventions).

## Live updates for the staff apps (MP-03, 4 Dec 2026)

- **Signal, then fetch:** `StaffUpdated` (`ShouldBroadcastNow`, `staff.updated`) goes to `private-App.Models.User.{id}` with only `{kind, id}`; the app reloads the task or conversation through the staff API, where policies apply. Nothing sensitive crosses the socket.
- **Hooked to the models, not the screens:** `Task::saved` and `StaffMessage::created` (in `AppServiceProvider`) call `StaffRealtime`, so web, API and scheduled changes all signal. A reassigned task also tells the previous person. `StaffRealtime` is request-scoped and sends each signal once per request; it only runs when `broadcasting.default` is `reverb`, and a failure is logged (`Staff apps: a live update could not be sent`) without stopping the save.
- **Channel sign-in for apps:** `/api/staff/v1/broadcasting/auth` uses Laravel's `BroadcastController` behind `auth:sanctum` and `AuthenticateStaffDevice`; the channel rules stay in `routes/channels.php`. Apps connect with any Pusher-protocol client to the Reverb host.
- **Fallback:** apps still poll `/alerts` (and the web keeps its 15-second check) when the socket is down.

## Phone push for the staff apps (MP-04, 4 Dec 2026)

- **One notifier, several channels:** `PushNotifier` is now a `CombinedPushNotifier` holding the browser channel (`WebPushNotifier` or the log driver) and `StaffAppPushNotifier`. `PushAlerts` and `DailyReports` are unchanged callers, so every platform gets the same alerts from the same decision point. An alert counts as delivered when any live channel took it; with nothing live, each channel only logs it (as before).
- **App channel:** sends to the person's devices that are not revoked and have a push token; data carries `kind` (from the alert tag), `url` and `urgent`, never guest details. A token the push service rejects is cleared on the device. The sender is the `AppPushSender` interface; only `LogAppPushSender` exists (`[App push NOT SENT — log driver]`).
- **Tokens:** set at sign-in (`device.push_token`) or with `PATCH /devices/current` (`UpdateStaffDevice`); either starts the person's alert snapshot so the first push is only for new things. Tokens are encrypted and hidden, and cleared on sign-out or revoke.
- **Live provider (approved 5 Dec 2026, PEND-19):** `FcmAppPushSender` calls FCM HTTP v1 with Laravel's HTTP client; no SDK. It signs a JWT with the service-account key (RS256, PHP OpenSSL), swaps it at Google's token endpoint (always `oauth2.googleapis.com`, whatever the key file says) and caches the access token for 50 minutes; a 401 refreshes it once. Urgent alerts go with Android priority high and APNs priority 10. 404/`UNREGISTERED` means the phone token is gone (cleared); other refusals throw without key material. Bound only when a usable key is configured (`services.fcm`), otherwise the log driver. Key files matching `*firebase-adminsdk*.json` are git-ignored. `app:production-check` reports whether app push is live.

## Offline sync and safe retries for the staff apps (MP-05, 4 Dec 2026)

- **Idempotent writes:** `IdempotentRequests` runs on every authenticated staff route. A POST/PATCH/PUT/DELETE with `Idempotency-Key` (8–100 of `A-Za-z0-9_-`, a UUID made once per action, also for actions queued offline) is reserved in `api_idempotency_keys` (unique per user and key) before it runs. Only 2xx answers are kept and replayed (`Idempotent-Replayed: true`); other answers free the key. The request fingerprint covers method, path, fields and uploaded file contents; a different request with a used key gets 422 `idempotency_key_reused`, a retry during the first gets 409 `in_progress`. Kept 48 hours. Without the header nothing changes (web and older clients). The key also serves as the client id for records made offline, so no separate client UUID column was needed.
- **Delta lists:** `GET /tasks?since=` and `GET /messages/{person}?since=`. Every list answer carries `next_since` (UTC, microseconds, taken before the query). Matching is `updated_at >= since`, so records sharing the exact time are never missed; apps merge by id. Pages of 500 with `more: true` and a `next_since` at the last record. `since` is moved into the app's zone before the query, because the database compares times without a zone.
- **Tombstones:** `staff_sync_removals` gets a row when a task leaves someone's list (reassigned or deleted, from the Task model events, so every client is covered); the row is cleared if the task comes back to them. Kept 30 days; an older `since` gets 410 `full_sync_needed`. Pruned with `model:prune` daily at 03:30.
- **Conflicts:** tasks carry `version` (last change to the microsecond). `If-Match: <version>` on start, progress, already-done or complete returns 409 `conflict` with the current task when it changed meanwhile; the server copy wins and the person decides again. The copy is only shown to someone allowed to view the task. Messages are append-only and need no conflict check.

## Multi-platform audit and plan (owner brief, 4 Dec 2026)

Target clients: web admin and reception (Filament, today), a native Android/iOS staff app, a Windows desktop app, and Android TV room apps (started). The Laravel app stays the one place for business rules; every client talks to it through versioned JSON APIs. The full mobile and desktop apps are **not** being built yet.

### What already fits

- **Logic is mostly outside the UI:** 37 Actions and 120 Services; booking state changes only through `BookingStateMachine`; money in cents; enums for statuses. Filament screens mostly call these (79 Filament files import an Action or Service).
- **Authorisation is reusable:** roles are the `StaffRole` enum on spatie/laravel-permission; 50 policies cover the main models. Policies work the same through `Gate` from an API controller.
- **A versioned device API exists:** `/api/tv/v1` with its own revocable hashed device tokens, per-endpoint rate limits, UUID idempotency keys on every POST and a `stay_key` guard against acting on an ended stay. These patterns carry over to the staff API.
- **Real time and push have seams:** Reverb is installed with private channels (`App.Models.User.{id}`, mailbox channels); push goes through the `PushNotifier` interface (`WebPushNotifier`); `StaffAlerts` decides centrally who hears what.
- **Audit trail:** spatie/laravel-activitylog on the models that matter.

### Gaps, and the change each needs

| # | Gap | Change (only when a client needs it, no big-bang rewrite) |
|---|---|---|
| 1 | Staff sign-in is session-only, tied to the Filament panels; Filament's 2FA lives in the panel login. | Token sign-in for native and desktop apps: one token per device with abilities, revocable per device. Recommended: `laravel/sanctum` (MIT, first-party), **needs owner approval as a new dependency**. API login checks the same password and the same TOTP secret/recovery codes Filament uses, through one shared service, and requires 2FA for the same roles. |
| 2 | Some access rules exist only as Filament `canAccess()` / `visible()` closures. | Move each into its policy before the operation gets an endpoint; Filament then calls the policy. |
| 3 | Writes that bypass Actions: 9 of 16 Create pages and 13 of 16 Edit pages use Filament's default save, 18 Manage pages, 11 files write models directly (Users create/edit with role sync, Mailboxes, Email Centre page, roster patterns, price lists, enquiries, channel exceptions, front-desk log, room counts), about 43 inline table actions. | When an operation is needed by a second client, move it into an Action first (the Filament page then calls it), with tests at the Action level. Plain reference-data CRUD that only admins edit on the web can stay as it is. |
| 4 | Validation lives in Filament form rules; Form Requests exist only for public/TV HTTP. | Shared rules go into the Action (or a small data object) and throw `ValidationException`; the Form Request for the API and the Filament form both rely on it, so a rule is written once. |
| 5 | No API Resources; TV payloads are arrays built in Services. | `JsonResource` classes per client and version (`App\Http\Resources\Staff\V1\…`). TV keeps its service payloads (already tested). |
| 6 | Device records: `tv_devices` (guest TVs, room-bound) and `push_subscriptions` (browser push only). | New `staff_devices` table (new table only): user, platform (android, ios, windows, web), name, app version, push token (encrypted), token id, last seen, revoked at. Admin page to see and revoke a person's devices. TV devices stay separate. |
| 7 | Push only through Web Push. | Add an FCM driver (Android and iOS) behind `PushNotifier`, **fake/log driver until approved** (no live integrations). `StaffAlerts`/`PushAlerts` stay the single decision point, so every platform gets the same alerts. |
| 8 | Only mailbox updates are broadcast; staff alerts poll every 15 s. | Allow token-authenticated `/broadcasting/auth` for app clients; add broadcast events per domain as features need them (task assigned, guest request, message). Polling stays as the fallback. |
| 9 | No offline/sync conventions. | For each syncable list: `GET …?since=<ISO time>` delta lists by `updated_at`, deletions as tombstones (soft deletes or a deletions log), client-generated UUIDs for records created offline, the TV idempotency-key pattern on every POST (generalised as middleware), and a version/`updated_at` check for records edited offline (server wins, conflict returned as 409 with the current copy). |
| 10 | No written API conventions. | `/api/{client}/v{n}`: `tv` (rooms), `staff` (mobile and desktop share it). JSON errors `{error, message}`; validation errors Laravel's 422 shape; cursor pagination; times ISO-8601 with offset (shown in Africa/Johannesburg); money as integer cents plus currency; breaking changes only in a new version. |

### Order of work (each a milestone with tests)

1. **Staff API foundations** (done 4 Dec 2026, MP-01): `/api/staff/v1` login with 2FA, device registration, `me` (user, roles, abilities), logout and revoke, admin list of staff devices, rate limits, tests.
2. **First staff endpoints** (done 4 Dec 2026, MP-02) for what a phone needs first: my tasks (list, start, done), staff messages, my day, alerts snapshot. Each reuses the Action the staff panel already uses.
3. **Real time for apps** (done 4 Dec 2026, MP-03): token broadcasting auth and the first broadcast events.
4. **Native push** (done 4 Dec 2026, MP-04): app channel behind `PushNotifier`, log driver until a live provider is approved.
5. **Sync conventions** (done 4 Dec 2026, MP-05): delta lists, tombstones, idempotency middleware, conflict responses, on the endpoints from step 2.
6. **Android staff app** (first version 5 Dec 2026, MP-06): separate repo `C:\Projects\lodge-nyala-staff`. `HttpStaffRepository` (Retrofit, kotlinx serialization with defaults sent) maps answers to `Call` results (Done, SignedOut, Refused, Conflict, Offline); `StaffController` holds the state with no Android code and reuses an unsent change's idempotency key on retry; `KeystoreTokenStore` keeps only the staff token, encrypted with an Android Keystore AES key.

Reception and admin stay on the web (Filament). A Windows desktop app would use the staff API; whether it is native or a wrapped web app is decided later.

### Rule for new features

Every new feature puts its rules in an Action or Service, its access in a policy and its validation where all clients share it. Filament, Livewire, controllers and API endpoints only call those. An API endpoint is added when a non-web client needs the feature, without copying logic.

## Panel look (WEB-01, 6 Dec 2026)

Both Filament panels load one theme, `resources/css/filament/admin/theme.css`. Its colours, lines, radii and shadows are `--lodge-*` custom properties with dark-mode values, so a change there restyles both panels. Reusable classes for custom widgets and pages are `lodge-card`, `lodge-hero` (with `-eyebrow`, `-title`, `-text`, `-figures`, `-figure-value`/`-figure-text`, `-action`), `lodge-tile` and `lodge-pill` (`-danger`, `-live`). `lodge-stat-warn`/`-danger`/`-good` tint a stats card through `->extraAttributes()`. New screens should use these and Phosphor duotone icons (`phosphor-<name>-duotone`). If a staff screen uses an icon the Android apps don't know yet, add it to `StaffAppFeatures::APP_ICON_NAMES`.

## Site set-up check (DASH-02, 6 Dec 2026)

Set-up lives in each site's database (mailboxes, AI settings, rooms, contact settings, staff logins), so two sites running the same code can still differ. `App\Services\Operations\SiteSetupCheck::missing()` lists what this site lacks for everyday features. The `SiteSetupGaps` dashboard widget shows that list to the Administrator, Owner and Manager. `ProductionReadiness` is separate: it is the go-live checklist for the server (debug mode, demo data, fake drivers, backups). When a new feature needs set-up on each site before it appears, add a check to `SiteSetupCheck` and a link to `SiteSetupGaps::fixAt()`.

## Memory and background work (OPS-MEM, 8 Dec 2026)

The production server is small, so memory is treated as a design limit.

- Every extra PHP process costs about 65 MB before it does any work. Scheduled tasks therefore run inside the scheduler (`$inProcess('command')` in `routes/console.php`), not through `Schedule::command()`. Use `Schedule::command()` only for rare, heavy work that is better kept apart (backups).
- A scheduled task must finish well inside a minute. `MemoryWatch` logs any that takes 45 seconds or pushes the scheduler past 96 MB.
- A never-ending process must call `MemoryWatch::longRunningShouldRecycle()` in its loop so it reports its size and restarts itself instead of growing.
- Clients fetch one thing at a time. A phone or TV that fires several requests at once makes the server start that many web workers.
- Read large files as streams. Do not load a whole upload, email or export into a PHP string.
