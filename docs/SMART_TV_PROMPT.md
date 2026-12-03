Lodge@Nyala Smart TV – guest TV app connected to the Lodge@Nyala Laravel app

EQUIPMENT AND DECISIONS (from the owner)
- Most rooms: ordinary TVs with an external box on HDMI. Boxes in use: MECOOL KM7 Plus and Xiaomi TV Box S (3rd generation). Both are Google TV devices with Google Play Services. A few TVs may have built-in Google/Android TV; treat those as "untested" until one is tried.
- First test device: MECOOL KM7 Plus. Build and verify everything on it first; the Xiaomi TV Box S (3rd gen) comes second.
- Check the real Android version, API level and CPU ABI on the KM7 Plus over ADB in Step 0 (expected Android 11 / API 30; the Xiaomi 3rd gen is newer). Set minSdk from what you find, not from guesses. Still build one universal APK (arm64-v8a + armeabi-v7a).
- Because both boxes run Google TV, the Home app usually cannot be changed in Settings: plan Launcher and Managed mode around the ADB procedures, and test them on the KM7 Plus.
- Entertainment for guests: YouTube only. Netflix and DStv Stream are not offered (no commercial licence); don't build or show them, but keep the app list admin-configurable so other apps can be added later.
- Android Studio and JDK 17 are not installed yet; the owner will install them. In Step 0, tell me exactly which versions to download (Android Studio, JDK 17, SDK platforms, build tools) and how to turn on Developer options and ADB debugging on the KM7 Plus, then check the toolchain once I say it's installed.

GOAL
Turn each room TV into a Lodge@Nyala guest screen. When the TV switches on, the guest sees a branded home screen that greets them by name (from their checked-in booking), and from there can open YouTube, ask reception for things, order meals, message reception, see their bill and check out. Reception sends messages and scrolling announcements to rooms from the existing staff app.
Some rooms have Google TV / Android TV sets; others have ordinary TVs with a MECOOL or Xiaomi Android TV box on HDMI. One app (one APK) must work on all of them.
This is an add-on to the existing Laravel app, not a second system. Laravel stays the only source of truth for bookings, guests, money, orders, requests, tasks, messages and device settings. The TV app is a remote control for it, nothing more.

READ FIRST
- CLAUDE.md, docs/MASTER_PROMPT.md, docs/FINAL_SPECIFICATION.md, docs/IMPLEMENTATION_PROGRESS.md, docs/INTEGRATIONS.md, docs/PENDING_DECISIONS.md. Follow every project rule: PostgreSQL only (tests on baselineCL_testing), strict types, enums in app/Enums, logic in app/Actions and app/Services, thin Filament pages and controllers, a policy per model, Form Requests, integer cents (ZAR), timestampTz shown in Africa/Johannesburg, no destructive commands, no invented business facts (anything unknown is a DEMO value or a setting marked PENDING CLIENT DECISION).
- The guesthouse is Lodge@Nyala. The "Baseline Lodge, never Nyala" rule in CLAUDE.md is outdated (rebranded 29 Nov 2026): use Lodge@Nyala in everything guests and staff see. Internal names (repo folder baseline-lodge, database baselineCL, Laravel Cloud app "baseline") stay as they are.
- Give the work requirement IDs TV-01, TV-02 … in a new section of FINAL_SPECIFICATION.md, in test names and in REQUIREMENTS_TRACEABILITY.md.

WHERE THE CODE GOES
- Laravel side: in this repo, like every other module.
- Android app: a separate git repo in a sibling folder, C:\Projects\lodge-nyala-tv, so the Laravel Cloud push-to-deploy is not affected. Never commit signing keys, keystore passwords, Firebase service-account files or any server secret to either repo. The APK must contain no admin, database or payment credentials: it only ever holds its own revocable device token.
- Ask me before adding any Composer, npm or Gradle dependency that isn't listed in this prompt: say which, why, and its licence. Laravel Sanctum is not installed: either propose it for device tokens or use hashed per-device tokens of our own, and ask me which.

REUSE, DON'T REBUILD
Audit these first and extend them; do not create parallel tables or flows:
- Rooms, bookings, guests: Room, Booking, BookingRoom (a booking can hold several rooms, so each TV greets the guest on the BookingRoom for its own room), Guest, BookingStatus (checked_in / checked_out), BookingStatusHistory, the existing check-in/check-out Actions.
- Guest requests: GuestRequest, GuestRequestType, GuestRequestStatus. TV requests are GuestRequests with a new source (tv) and the device and room attached. If finer request items or extra statuses are needed (e.g. assigned / in progress), extend the existing enums and show me the mapping first.
- Staff work: Task, TaskCategory, TaskDefinition, TaskChecklistTemplate, DutyAssignment and the existing allocation rules. Requests and post-checkout cleaning become normal Tasks.
- Room status: RoomCleaningStatus (dirty, cleaning, awaiting_inspection, ready) and Inspection. Add a TV privacy check to the turnover checklist rather than new room states.
- Meals: MenuItem, MenuCategoryRule, KitchenTicket, KitchenTicketStatus, StockItem, and the existing portal ordering (PortalController@order). TV orders go through the same Action as portal orders so they reach the same kitchen screen.
- Money: Invoice, Payment, Receipt, CreditNote, the payments config and its fake driver. The TV never writes money rows and never marks anything paid. Payments happen on the guest's phone through the existing flow.
- Messaging: GuestMessage, Message, MessageTemplate, MessageChannel. Add a TV channel rather than a new chat system.
- Guest portal: routes/portal.php, PortalCode and the room token links (/portal/r/{token}). The TV shows a QR code into this existing portal for anything needing typing or payment.
- Checkout and feedback: the existing portal checkout (PortalController@checkout) and Review. One checkout Action used by reception, portal and TV alike.
- Leisure: Service, ServiceBooking (pool day passes, braai, VIP areas, decorations): link to them, don't copy them.
- Settings, roles, audit: Setting, spatie/laravel-permission roles (RoleSeeder), activitylog. Admin UI: Filament 5, same look as the rest.
- Real-time: Laravel Reverb is installed (used by the Email Centre) but BROADCAST_CONNECTION=log by default, and on Laravel Cloud the queue runs sync and the scheduler is off. So the TV must work fully with polling alone; Reverb is an upgrade on top. Ask me before switching anything on in Cloud (it costs money).
Write what you find in a short "TV integration map" section in docs/ARCHITECTURE.md before writing code.

ANDROID APP – TECHNICAL BASE
- Kotlin, Jetpack Compose for TV, MVVM, Coroutines/Flow, Retrofit + OkHttp, Room (cache), DataStore + Android Keystore for the device token, Coil for images, WorkManager for retries. Stable, mutually compatible versions.
- Choose minSdk from the real devices listed above (older Xiaomi Mi Box / MECOOL boxes may be Android 8–9). Build one universal APK with arm64-v8a and armeabi-v7a (many boxes run 32-bit).
- Real-time: poll the Laravel API (every 15–30 s while on screen, slower in the background) as the baseline; add a Reverb WebSocket when enabled; Firebase Cloud Messaging only behind an interface with a log driver until I approve a Firebase project (not every box has Google Play Services).
- 10-foot UI: everything reachable by D-pad, OK and Back; big text, strong focus rings, safe screen margins, focus remembered when coming back; works at 720p, 1080p and 4K; a low-performance / reduced-motion mode for old boxes. No touch, as little typing as possible (offer preset choices, and a QR code to the phone for anything longer).

WHAT TO BUILD – in this order. Finish, test and commit each step before the next.

Step 0 – Audit and plan (then STOP and show me)
- Do the audit above, check the Android toolchain on this laptop, and write the TV section of FINAL_SPECIFICATION.md (TV-xx IDs), the integration map, and the list of decisions you need from me. Wait for my answers before Step 1.

Step 1 – Devices, pairing and the welcome screen (the first thing I want to see working on a real TV)
- Laravel: TvDevice model (room, name, Android device make/model, Android version/API, app version, firmware, install type: built-in / box / stick, HDMI input, serial and asset number, last seen, operating mode, capabilities, notes). Several devices per room allowed. Replacing a device never touches bookings, requests or money history.
- Pairing: on first start the TV shows a short code (expires in 10 minutes). In Filament, "Smart TV → Devices → Pair" takes the code and a room and issues a device token (hashed in the DB, revocable). Rename, move room, disable, revoke, unpair. Rate-limited, audit-logged.
- Device API (versioned, /api/tv/v1, HTTPS only in production): every call is scoped to the device's room. A device can never read another room's guest, bill, orders, requests or messages: test this.
- Home screen: Lodge@Nyala logo, background photos (set in admin), room name, date and time, greeting, and tiles for Entertainment, Reception & Requests, Order Food, Messages, My Stay, Check Out, Lodge Info, Wi-Fi. Tiles and their order are set in admin.
- Greeting: from the checked-in booking for that room, e.g. "Welcome, Mr Smith". Admin setting to show title + surname, first name, or no name. No other personal details on the TV. Empty room → generic Lodge@Nyala welcome. Updates by itself on check-in, room move, extension and checkout.
- Heartbeat: devices report online status, app version and capabilities; Devices list shows online/offline.

Step 2 – Launcher and entertainment
- Detect what the device allows and report it: can be the default Home app, Device Owner / lock-task possible, overlay permission, Play Services present, which approved apps are installed. Decide by detected capability, not by brand name.
- Three modes, chosen per device: Managed (Device Owner + lock task, provisioned by ADB on a reset box with no accounts), Launcher (our app is the default Home app), Compatibility (normal app; returns to our screen as far as the device allows). Many Google TV builds do not let you change the Home app in Settings: document the ADB procedure and its recovery steps, never use root or accessibility-service tricks.
- PIN-protected maintenance mode (PIN set in admin, attempt limit) to get back to the normal Android settings.
- Entertainment tile: launches the official installed YouTube app for Android TV by package name (plus any package the admin adds later); hidden if not installed; per-room on/off and order in admin. No Netflix or DStv. Never touch app logins, DRM or subscriptions. Pressing Back/Home from YouTube must return to our screen as far as the device mode allows: test this on the KM7 Plus.
- Write docs/smart-tv/INSTALL.md for the MECOOL KM7 Plus and Xiaomi TV Box S (3rd gen): install by ADB, pair, set as Home app, provision Managed mode, HDMI-CEC settings on the box and on a typical TV (so the box wakes the TV and picks the right input), recovery. Mark anything not yet tried on the real box as untested.

Step 3 – Requests and messages
- Request menu set in admin (category, item, quantity allowed, enabled), seeded with DEMO items (towels, toilet paper, extra blankets, room cleaning, maintenance, Wi-Fi help, wake-up call, late checkout, other). Optional note from preset phrases.
- Each request becomes a GuestRequest (source tv, room, device, booking) and a Task where the existing rules say so; shows on the reception dashboard straight away; status changes show on the TV.
- Messages: guest picks a preset message or types a short one; reception replies from the existing messages screen; unread badge on the TV. Only the current stay's conversation is shown.
- Every guest action carries an idempotency key and the booking it belongs to; the server rejects repeats and actions for a stay that has ended. The TV only says "sent" after the server confirms.

Step 4 – Order food
- Menu from MenuItem with photos, prices in rand, availability, stock and kitchen hours (unavailable items can't be ordered). Cart, notes, review, confirm. Goes through the existing portal order Action to the kitchen screen; KitchenTicket status shown on the TV.
- Charge to room only through the existing invoicing logic, only if the booking allows it, with a clear confirm screen. No duplicate orders or invoice lines.

Step 5 – My Stay, checkout and feedback
- My Stay: dates, nights left, charges, payments, balance (from existing invoices). "Pay on your phone" and "Email my statement" via QR code / existing delivery. Extension and late-checkout requests go to reception; nothing is extended automatically.
- Check Out: the server decides eligibility (checked in, this device's room, balance settled or approved, no open orders). Two modes in settings: reception-approved (default) or automatic, overridable per booking. Confirm screen (return keys, take belongings). The TV shows "checked out" only after Laravel confirms; never offline; a double press can't check out twice.
- Optional star ratings and comment stored as a Review; never blocks checkout.
- Farewell screen (text, photo and duration set in admin), then back to the generic welcome.
- After checkout from any route (TV, portal or reception): room goes dirty, the existing cleaning tasks are created, every TV in the room drops the guest's data (cache, messages, cart, orders), portal access and QR codes for that stay are revoked.

Step 6 – Announcements and scrolling messages
- From Filament: send to one device, a room, several rooms, all occupied, all vacant or all TVs. Types: scrolling ticker (bottom, right-to-left by default; text, colours, speed, repeats, duration, start and end time, priority), banner, pop-up with OK, full-screen. Live preview in admin.
- Scheduled and repeating announcements (one-off, daily, weekly) with times in settings, not hard-coded. Note: needs the scheduler, which is off on Cloud: tell me.
- Delivery states per device: queued, sent, received, displayed, acknowledged, expired, failed. "Displayed" only when the TV actually showed it. Devices fetch anything missed when they reconnect.
- Over other apps (e.g. while watching YouTube): only where the overlay permission is granted (on most TVs only by ADB), off by default over streaming apps, never takes focus. Otherwise queue it for when the guest comes back to our screen.

Step 7 – Privacy reset, diagnostics, polish
- Turnover checklist item "TV checked: no guest signed in to YouTube (and no guest Google account added to the box)", done by staff and recorded (who, when). In Managed mode, clear approved apps' data automatically at checkout where Android allows it (Device Owner can); otherwise the manual task stays. A device is not "privacy-ready" until one of the two is done.
- Smart TV dashboard in Filament: devices online/offline, outdated app version, pending requests/orders/checkouts, failed messages, devices awaiting privacy check. Compatibility table per device model and firmware: supported / needs setup / untested / unsupported, with manual test results I can enter.
- Lodge info and Wi-Fi screens (Wi-Fi name, password and QR code from settings, PENDING until I give them). Promotions with images, dates and target rooms (DEMO until I give real ones).
- Offline: cache only non-personal things (branding, info, app list). Show "guest services are offline, please call reception" with the reception number from settings. If the stay can't be confirmed for a while, fall back to the generic welcome.

LATER, NOT NOW (list them in PENDING_DECISIONS.md)
Firebase push, Reverb on Cloud, Netflix/DStv (not offered for now), room-group and per-device config overrides beyond room level, silent remote app updates, automatic staff assignment rules beyond what exists, management feedback trend reports.

SECURITY AND PRIVACY (POPIA)
Hashed revocable device tokens, expiring pairing codes, room-level data isolation tested, rate limits, audit log of admin and device actions, idempotency keys, database transactions with row locks for checkout and orders, WebView (if used at all) limited to our own domain. No screenshots, microphone, camera, viewing history or streaming passwords collected. Diagnostics are technical only.

TESTING AND REPORTING
- Pest for every Laravel step (pairing, expired code, revoked token, room isolation, greeting changes on check-in/out/room move, duplicate request/order/checkout, checkout eligibility both modes, housekeeping tasks after checkout, message delivery states, schedule). Run Pest, Pint, migrations and npm run build before calling a step done.
- Android: unit tests for ViewModels and the repository, and a build of the debug APK. Say clearly what ran on the emulator, what ran on a real TV, and what nobody tested yet. Never call a device "compatible" until it was tested on that device.
- Keep docs/IMPLEMENTATION_PROGRESS.md updated after each step (done, next, DB changes, API endpoints, test results, known limits), and commit each step.

WHEN TO STOP AND ASK ME
After Step 0; before adding any dependency; before switching anything on in Laravel Cloud or creating any Firebase/Google account; when a step needs me to do something on a real TV (I'll tell you the result); before any destructive command. Otherwise carry on to the next step without asking.
