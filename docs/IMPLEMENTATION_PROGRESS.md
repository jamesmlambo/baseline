# Implementation progress

New session? Read `docs/MASTER_PROMPT.md`, `docs/FINAL_SPECIFICATION.md` and this file, then continue from **Next**.

## Current status

- **Milestone 1 — Foundation:** done.
- **Milestone 2 — Rooms & booking engine:** done (engine and admin screens). There is no booking UI yet: bookings are created through `PlaceBooking`, and the screens come in M4/M5.
- **Milestone 3 — Public website:** done (all 20 pages, CMS, SEO, redirects, enquiries).
- **Milestone 4 — Reservations & finance:** done (online booking + fake payment provider, guest profiles, extras, quotations/invoices/receipts/credit notes, EFT verification, dual-approval refunds, admin screens).
- **Milestone 5 — Reception:** done (check-in/out, guest register, extend stay, charges, front-desk log, document QR + scanner, room calendar, dashboard, offline arrivals sheet).
- **Milestone 6 — Messaging & WhatsApp bookings:** done (SMS/WhatsApp messaging with log drivers, templates, automations, consent, spend cap, WhatsApp price lists).
- **Milestone 7 — Guest portal:** done (room QR + SMS code sign-in, requests, room-service menu, reception inbox with chime, escalation, bill and self-checkout, reviews with moderation, extra phones).
- **Milestone 8 — Housekeeping & maintenance:** done (tasks, checkout turnover, Monday deep clean, inspections with rework, room readiness, maintenance and equipment, stock ledger, lost property).
- **Milestone 9 — Employees & attendance:** done (profiles with approval, departments, weekly rosters, leave, holidays, cover, raw punches + derived attendance, CSV import, manual entry, corrections, monthly export; Hikvision behind an interface).
- **Milestone 10 — Leisure & food:** done (service catalogue with hours, slots and capacity, spa therapist + room checks, reception and portal bookings, charge-to-room or walk-in payment with invoice/receipt, meal ordering hours, kitchen tickets, feature flags).
- **Milestone 11 — Reporting:** done (owner dashboard with documented metrics and date bases, 17:00 daily report with stored snapshot, email, push (log driver), delivery log and retries, report archive, day close, campaign tracking).
- **Milestone 12 — External channels:** done as far as possible without a provider (ChannelManager interface + null driver, idempotent OTA import with room assignment or exception queue, sync log and stale warnings, scheduled sync, iCal export/import fallback).
- **Milestone 13 — Final quality:** done in development (privacy tools and retention framework, access-denied logging, security headers, upload scanning interface, foreign-key indexes, accessibility fixes, encrypted backups with a passed restore test, production readiness check and checklist). Go-live still needs the client decisions and providers listed in docs/PRODUCTION_CHECKLIST.md.
- **Next:** client decisions (docs/PENDING_DECISIONS.md), provider choices, real content, then the go-live steps in docs/PRODUCTION_CHECKLIST.md.

## Environment

| Item | Value |
|---|---|
| Laravel | 13.43 |
| PHP | 8.5.12 (Herd) |
| PostgreSQL | 18.4, user `postgres`, local trust auth (no password); `btree_gist` extension used |
| App database | `baselineCL` |
| Test database | `baselineCL_testing` (used by `phpunit.xml`) |
| Not ours | `baseline_lodge`, `baseline_lodge_test`, `baseline_lodge_testing` belong to another Laravel project. **Do not touch them.** |
| Local URL | **http://127.0.0.1:8001** (`php artisan serve --port=8001`, or the VS Code task **Dev: all**). Port 8000 is used by the user's other Laravel project. |
| Git | `main`, author James. No remote. |

## Milestone 1 — Foundation (20 Nov 2026)

Done: PostgreSQL, Laravel Boost, Filament 5 panels `/admin` and `/staff` with TOTP 2FA (required on `/admin`), 8 staff roles, staff accounts screen, system settings with PENDING flags, audit log, local demo staff accounts, public layout and placeholder homepage, VS Code workspace, project rules (`.ai/guidelines`, merged into `CLAUDE.md`/`AGENTS.md`), README and docs.

## Milestone 2 — Rooms & booking engine (21 Nov 2026)

### Database
- `accommodation_types`, `rooms`, `seasonal_rates`. Seasons cannot overlap per type (GiST exclusion constraint).
- `bookings`, `booking_rooms`, `room_blocks`, `room_nights`, `booking_status_histories`.
- **Double-booking protection in PostgreSQL:**
  - `room_nights_one_active_claim`: unique (room, night) where not released (INV-03).
  - `booking_rooms_no_overlap`: exclusion constraint on overlapping active stays per room (INV-04).
  - CHECKs: departure after arrival, a hold must have an expiry, no negative money, valid occupancy.

### Code
- `App\Support\Money` + `MoneyCast` (integer cents, `R 1 234.50` formatting). `App\Support\StayDates`.
- Enums: `BookingStatus` (with allowed transitions), `PaymentStatus`, `BookingSource`, `RoomBlockReason`.
- `Services\Pricing\RateCalculator`: seasonal rate per night, else base rate, plus extra guests.
- `Services\Availability\AvailabilityService`: the single availability source (search, available rooms, room check).
- `Services\Inventory\RoomNightLedger`: claims and releases room nights; detects conflicts by SQLSTATE.
- `Actions\Bookings\PlaceBooking`: creates the booking and assigns a physical room per requested room in one transaction. Tries the next room if a concurrent request wins. Holds always get an expiry (setting `booking.hold_minutes_online`, PEND-01).
- `Services\Bookings\BookingStateMachine`: the only way to change status. Rejects invalid moves, writes history, and releases inventory on Cancelled, No-show and Expired.
- `Actions\Bookings\ReleaseExpiredHolds` + scheduled `bookings:release-expired-holds` every minute.
- `Actions\Bookings\ReassignRoom`: reason required, audited, old assignment kept as history.
- `Actions\Inventory\BlockRoom` / `ReleaseRoomBlock`: refuses to block booked nights.

### Admin (`/admin › Bookings`)
- **Rooms & rates:** room types with Rooms and Seasonal rates tabs. Rand inputs are stored as cents. Types and rooms are deactivated, never deleted.
- **Room blocks:** take a room out of service; release button.
- Access: Administrator, Owner and Manager manage; Receptionist views only.

### Demo data
`DemoAccommodationSeeder` (local only): "Demo Standard Room" ×4 and "Demo Family Room" ×2, rooms "Demo Room 01–06", flagged `is_demo`. Prices are placeholders.

### Tests
81 passing, including a **two-connection race test** (`tests/Concurrency`) proving a rival claim waits on, then is refused by, an uncommitted booking of the last room.

### Deferred (by design)
- Rate plans (e.g. B&B vs room-only) and enforcing a season's minimum nights: M4 booking flow.
- See M3 for what was added since.

## Milestone 3 — Public website (21 Nov 2026)

### Public pages (all 20 from FINAL_SPECIFICATION §5.1)
`/` home · `/about-us` · `/rooms` · `/rooms/{slug}` · `/features-and-amenities` · `/services` · `/swimming-pool-and-day-passes` · `/braai-facilities` · `/vip-areas` · `/spa-and-massage` · `/news` + `/news/{slug}` · `/faqs` · `/contact-us` · `/check-availability` · `/book` · `/guest-portal` · `/house-rules` · `/booking-and-cancellation-policies` · `/privacy-policy` · `/official-communication-policy`. Plus `/sitemap.xml` and a branded 404 page.

- **Homepage:** hero, availability search, featured rooms with live "from" prices, facilities, latest 3 news posts, call to action. Guest reviews arrive with M7. The tagline and intro come from settings (PENDING, empty).
- **Availability search:** live counts and prices from `AvailabilityService`. "Request this room" goes to `/book`.
- **`/book` is a booking *request* for now:** it shows the nightly price breakdown, requires accepting the policies, keeps marketing consent separate and optional, and saves an enquiry. It **holds no room** and tells the guest so. M4 replaces it with real online booking and payment.
- **Contact form** with honeypot, rate limit (5 a minute per IP), email-or-phone rule, and a hashed IP. Notifies `website.enquiry_email` if set; the email contains no personal data.
- **SEO:** meta description, canonical, Open Graph, `noindex` outside production, sitemap, JSON-LD (LodgingBusiness, HotelRoom, Event, FAQPage).
- **Grading stars** are shown only when `website.grading_verified` = yes (WEB-07).
- **Accessibility basics:** skip link, landmarks, labelled form fields with error descriptions, `aria-current`, focus outlines, a mobile menu that works without JavaScript (`<details>`). Checked at 375 px with no horizontal scroll. A full WCAG/Lighthouse audit is scheduled for M13.
- **Security:** CMS HTML is sanitised (`App\Support\SafeHtml`, Symfony HtmlSanitizer). Photo metadata (EXIF/GPS) is stripped on upload (`StripImageMetadata` listener).
- Contact details are read from settings only; empty until the client supplies them.

### Admin
- **Website › Pages:** built-in pages are editable but can't be deleted. Header photo, SEO fields, demo flag. Slugs can't clash with app routes.
- **Website › News & events:** the review workflow (`PostWorkflow`). Content editors draft and submit; Manager/Owner/Admin publish, schedule, send back or archive. The nav badge counts posts in review.
- **Website › FAQs, Amenities** (drag to reorder). **Website › Redirects** with hit counter.
- **Front desk › Website enquiries:** list, view, update status. The nav badge counts new enquiries.
- **Bookings › Rooms & rates:** added photo gallery (media library, responsive WebP conversions) and in-room amenities.

### Packages added
`spatie/laravel-medialibrary` 11.23 + `filament/spatie-laravel-media-library-plugin` 5.11. Image conversions are **queued**, so run the queue worker (part of **Dev: all**). Pages fall back to the original image until conversions finish.

### Seeders
- `WebsiteContentSeeder` (all environments, never overwrites): 13 system pages (DEMO placeholder text except the communication policy, guest portal and contact intro) and 5 website settings.
- `DemoWebsiteSeeder` (local only): demo amenities, FAQs and 3 news posts.

### Tests
144 passing.
- Taxes and fees: M4 finance.
- Room readiness status (Dirty/Ready…): M8 housekeeping.
- Booking list and calendar UI: M4/M5.

## Milestone 4 — Reservations & finance (21 Nov 2026)

### Online booking (website)
`/check-availability` → **Book this room** → `/book` (extras, guest details, payment method with Instant EFT first, terms, optional marketing consent) → held booking + invoice + "payment needed" email → `/booking/{token}` (pay or EFT instructions) → payment provider → confirmation page and email with receipt.
- Holds use `booking.hold_minutes_online` (30-minute dev default, PEND-01). The guest sees the exact deadline.
- EFT is only offered once banking details are set in **Settings** (never invented). Proof of EFT sets **Pending verification** and does **not** confirm.
- Guest pages, invoice and receipt PDFs use unguessable 48-character tokens; no personal data in URLs.

### Payments
- `PaymentGateway` interface + **fake** driver (`config/payments.php`, refuses to run in production). In development the guest goes to `/dev/fake-gateway` with **Approve / Decline / Cancel**, which sends an HMAC-signed webhook through the real webhook pipeline.
- `WebhookProcessor`: signature check (401), each event once (duplicates → 200 "duplicate"), a late failure never undoes a success, amount mismatch → "Needs attention".
- `PaymentLedger`: only **Succeeded** counts as money. Updates booking payment status, confirms the booking once verified payments reach the deposit (`payments.deposit_percent`, 100% dev default, PEND-05), issues receipts.
- **Late payments (PEND-02):** money for an expired/cancelled booking is flagged. **Reinstate** re-claims the same room (or another of the type) if free, otherwise staff refund.
- **EFT verification:** Owner/Manager/Admin only, with the bank statement reference and amount. Reception records cash (received immediately) or EFT (pending).
- **Refunds (DEC-06):** one person requests, a different authorised person approves (also enforced by a DB CHECK). Approval refunds via gateway or records an EFT refund, issues a credit note and updates the booking.

### Documents
Separate tables for quotations, invoices, receipts, credit notes. Gap-free numbers per type (`INV-000001`, `REC-…`, `QUO-…`, `CRN-…`). Issued documents and their lines cannot be edited or deleted (`ImmutableDocumentException`). Quotation → invoice conversion without retyping. VAT only added if `payments.vat_rate_percent` is set (VERIFY). PDFs via dompdf with the built-in Helvetica font (~2 KB each), DEMO watermark outside production.

### Guests
Profiles with encrypted email/phone and keyed lookup hashes; returning guests matched by email or phone (BOOK-06). SA phone numbers stored as +27…. Search by name or exact email/phone in admin.

### Admin
- **Bookings › Bookings:** list (default: active bookings), view (rooms, extras, money, history), **New booking** (front desk: specific room optional, staff-chosen hold expiry), buttons: Record payment, Reinstate, Issue quotation, Cancel (reason), Confirm without payment (**Owner only**, PEND-06).
- **Bookings › Extras** (breakfast, dinner…).
- **Front desk › Guests, Payments** (queue of EFTs to verify + exceptions), **Refunds** (approve/reject; approve hidden from the requester).

### Settings added (Admin › Settings)
`payments.deposit_percent`, bank name/account name/number/branch (empty), `payments.vat_number`, `payments.vat_rate_percent` (empty, VERIFY), `payments.invoice_due_days`.

### Demo data
`DemoAccommodationSeeder` now also adds "Demo breakfast" (R150) and "Demo dinner" (R250) per guest per night.

### Checked in the browser
Full flow on the local server: booking BL-U5KXFA (Demo Standard Room + breakfast, R2 400) → fake Instant EFT → confirmed, "Verified paid", invoice INV-000001 and receipt REC-000001 downloadable. Found and fixed: fake provider page buttons invisible until `npm run build`; PDFs ~880 KB (now ~2 KB); return page lost its flash message.

### Not yet (by design)
- Real payment provider (PEND-07); coupons/discounts; booking amendments (date changes, extensions — M5); guest folio and charge-to-room (M7/M10); WhatsApp/SMS messages (M6). Emails currently go to the `log` mailer.
- PDF layout not yet checked visually by a person.

### Tests
186 passing.

## Milestone 5 — Reception (21 Nov 2026)

### Built
- **Check in** (booking screen, green button on/after the arrival day, confirmed bookings only): guest register form (full name, ID type/number, nationality, address, vehicle, guests). Required fields come from the setting `register.required_fields` (default: full name only, **VERIFY** with a legal adviser). ID number and address are encrypted; the screen shows the ID masked (`•••••9087`). Optional key handover is logged. A document QR code is created.
- **Check out:** zero-balance gate (CHK-02). If money is owed only the **Owner** can override, with a reason recorded in the booking history (PEND-06). Warns about keys not returned. (Housekeeping turnover = M8, farewell message = M6.)
- **Front desk menu:** **Extend stay** (claims the extra nights in the same room, supplementary invoice; refuses if the room is taken), **Move room** (whole stay, before check-in; uses `ReassignRoom`, reason audited), **Add charge** (own invoice), **Log key / items / complaint**.
- **More menu:** **Replace document QR code** (old printed QRs stop working).
- **Front-desk log tab** on each booking; complaints and lost keys stay "Open" until resolved.
- **Money across invoices:** balance = all non-voided invoices − credit notes − verified payments (`Booking::balanceDue()`), used everywhere.
- **Document QR (REC-06/07):** invoices and receipts carry a QR with `/admin/scan?code=…` (opaque 32-character code, no personal data). **Front desk › Scan document** accepts a USB/Bluetooth scanner, typed code or the camera (jsQR, decoded in the browser). Every scan is in the audit log.
- **Front desk › Room calendar (REC-02):** 14-night grid from the room-night ledger, colour-coded (hold, confirmed, in house, checked out, blocked), click a stay to open it.
- **Dashboard (REC-01):** arrivals/departures today, in house, free rooms tonight, guests owing money, EFTs to verify + payment problems, holds expiring in 2 h, open complaints/lost keys, rooms out of service; tables of arrivals, departures and in-house guests. Refreshes every 60 s.
- **Front desk › Offline arrivals sheet (OFF-01..03):** printable sheet of today's and tomorrow's arrivals and in-house guests (no phone, email or ID). Chosen instead of a browser cache because reception devices are shared and unmanaged; OFF-03 allows this fallback. No bookings or payments offline (DEC-08).

### Packages added
`bacon/bacon-qr-code` 3.1 (QR images via GD), `jsqr` 1.4 (npm, camera decoding).

### Not yet / limits
- Moving a guest **partway** through a stay (after check-in) — later; today Move room is for the whole stay before arrival.
- Checking the new admin screens in a browser needs a staff sign-in with 2FA, so they were tested with Livewire tests only.

### Tests
215 passing (29 new for reception).

## Milestone 6 — Messaging & WhatsApp bookings (21 Nov 2026)

### Messaging (MSG-01..06)
- `MessageProvider` interface per channel (SMS, WhatsApp) with a **log driver** (`config/messaging.php`): messages are stored and written to the log, **never sent**, until providers are chosen (PEND-07).
- `Messenger` is the only way to send. Every attempt is a row in `messages` (recipient encrypted), including ones deliberately not sent, with the reason: missing value, guest opted out of the channel, no marketing consent, monthly cap reached, template switched off.
- **Idempotency:** every automated message has a key like `payment_confirmed:42`; the same key never sends twice.
- **Retries:** `SendMessage` job, 3 tries (1 min, 5 min), then **Failed** with the error. Staff can **Resend**, on the same or the other channel.
- **Spend cap (MSG-06):** per channel per month (`messaging.monthly_cap_*_cents`, empty = no cap). Owner emailed once a month at 80%. At 100% only **critical** messages (payment confirmation) go out.
- **Templates:** 9 messages × WhatsApp + SMS (`MessageTemplateSeeder`, all environments, never overwrites edits). Editing the wording bumps the version; unknown placeholders are rejected. Cost estimates start at R0.
- **Channel:** `messaging.preferred_channel` (WhatsApp, dev default). Guests can be opted out per channel on their profile.

### Automations (MSG-03)
| Message | When |
|---|---|
| Booking received / how to pay | When a held booking is created (website or front desk) |
| Unpaid hold reminder | Hold ends within 10 minutes (bookings at least 10 minutes old) |
| Payment confirmed | Booking confirmed (with the existing email + receipt) |
| Pre-arrival information | 2 days before arrival, from 08:00 |
| Departure day | Morning of departure, from 08:00 |
| Thank you / safe travels | At check-out |
| Feedback request | Day after check-out, **only if** `messaging.feedback_request_enabled` = yes (off) |
| Price-list follow-up | Unused price list after `price_lists.follow_up_hours` (4) |
Scheduled: `messages:run-automations` every 5 minutes (safe to repeat).
Not yet: arrival-day guest-portal link (M7), staff task notices (M8), owner escalation (M11).

### WhatsApp price lists (WA-01..06)
- **Bookings › WhatsApp price lists › New:** dates, guests, optional name and WhatsApp number. Creates a secure link `/p/{token}` valid for `price_lists.valid_hours` (24, dev default) and sends it through the messaging system. **Send from WhatsApp** opens WhatsApp (click-to-chat) with the text ready, so reception can send it from the lodge's own WhatsApp today, with no API.
- Guest page: live availability and prices for those dates, **Choose this room** → normal booking flow, recorded as source **WhatsApp** and linked to the price list. Opening the link never holds a room; expired or cancelled links show a friendly 410 page.

### Admin
Front desk › **Messages** (log, failures badge, monthly spend shown, Resend), booking **Messages** tab, Settings › **Message wording**, Bookings › **WhatsApp price lists**, guest profile **Do not message on**.

### Other
- `phpunit.xml` memory limit raised to 512 MB (suite outgrew 128 MB).
- `.claude/launch.json` starts the site on port 8001 from the Claude app.

### Not yet
- Real SMS/WhatsApp providers, delivery receipts from providers, inbound "STOP" handling (need a provider).
- "Reception notified" on payment (WA-05) is via the dashboard/Payments badge; push/in-app alerts come with M11.

### Tests
244 passing (29 new). Price-list page checked in the browser.

## Milestone 7 — Guest portal (21 Nov 2026)

### Signing in (GST-01..06)
- Each room has a printable QR (`/stay/r/{32 random chars}`) that identifies the **room only**. Admin › Accommodation › Rooms › **Room QR** shows it; **Replace QR** rotates it and signs out everyone who used the old one.
- The guest enters their mobile number; a 6-digit code is sent by SMS **only if** the number belongs to the stay in that room (the booking phone or a number the booker added). The reply is identical either way (no occupancy or number enumeration).
- Codes: 5 minutes, 5 tries, at most 3 sends per stay per 15 minutes, plus per-device rate limits; an alert is logged at 30 codes/hour (SMS pumping). The code is hashed; the message log stores it as `••••••`. (The **log** SMS driver writes the real text to the Laravel log, which is how you get the code in development.)
- Other ways in: the signed link in the new **portal welcome** message at check-in (valid until the day after departure), or a 30-minute link reception issues from the booking (**Front desk › Guest portal link (after ID check)**) with the identity check recorded in the audit log.
- A session ends at check-out, room move, QR replacement, removal of an added phone, or **End guest portal access** on the booking.

### For the guest (`/stay`)
Home (stay info from settings — Wi-Fi, hours, emergency contacts; empty settings are hidden), **Requests** (towels, toiletries, help, other), **Menu** (room service; charge to room or pay on delivery), **Reception** messages, **Bill** with self-checkout when nothing is owed (otherwise reception gets a checkout request), **Review** (one per stay, optional photos, publish only with consent), **Other guests in the room** (booker only).

### For staff (`/admin`)
- Front desk › **Guest requests** (On it / Done / Cancel; refreshes every 15 s, red badge) and **Guest messages** (reply in a conversation modal). A **chime and pop-up** play on every admin page when something new arrives. Dashboard stat **Guest portal waiting**.
- Room service is billed when reception marks the order **Done** — once, on a supplementary invoice.
- Escalation (`portal:escalate`, every minute): untouched requests/unanswered messages go to managers after `escalation.backup_minutes` (10) and to the owner after `escalation.owner_minutes` (30), by email.
- Front desk › **Guest menu** (switch items off instead of deleting). Website › **Reviews** (publish/unpublish/reject; publishers only). Published reviews show on the homepage.

### Settings / seeders
`portal.welcome`, `portal.wifi_name`, `portal.wifi_password`, `portal.facility_hours`, `portal.emergency_contacts` (PENDING, PEND-04). Template `portal_welcome`. `DemoMenuSeeder` (local only, 5 items marked DEMO).

### Not yet
Payment from the portal (pay links come with a real provider), push notifications (M11), photos on public reviews.

### Tests
289 passing (45 new in `tests/Feature/Portal`). Portal sign-in link, home, menu, requests and bill checked in the browser at phone width.

## Milestone 8 — Housekeeping & maintenance (21 Nov 2026)

### Tasks (HK-01..03)
- One `tasks` table for all 14 task types in HK-01, with room / equipment / place, assignee, priority, due time, checklist, notes, completion notes, photos, cost and supplier.
- **Who assigns (HK-03):** reception, managers and the owner create and assign housekeeping (daily clean, light refresh, checkout clean, deep clean); only managers and the owner do gardening and maintenance types. Housekeeping tasks can only go to housekeeping staff (or a manager/owner).
- **Finishing (HK-02):** only the assigned worker can start or finish. Every checklist item must be ticked, or a note written when there is no checklist. Up to 3 photos (private disk, EXIF stripped).
- Workers are emailed when a task is given to them. Anyone on the operations team can **Report a fault** (creates a Repairs task and emails managers/owner).
- Standard checklists per task type (**Settings › Task checklists**). Only the Monday deep-clean list is seeded — it is the one in SPEC v5.3 (HK-04); the others start empty until the lodge supplies them.
- **Cleaning times** per room type and task (HK-07) are shown on tasks; they will feed rosters in M9. None are seeded (not invented).

### Checkout turnover (CHK-03/04)
At checkout (reception or portal) a queued job sets each room to **Dirty** and creates one **checkout clean** (High priority if another guest arrives in that room today). The job uses an idempotency key, so re-runs never duplicate the task or set a room back. Locally the queue is `database`: run a queue worker (`php artisan queue:work`, or `composer run dev`) for checkout tasks to appear.

### Inspections and room readiness (HK-05/06)
- Rooms have a cleaning status: Dirty → Being cleaned → Awaiting inspection → Ready. Every change is in the audit log.
- Finishing a checkout or deep clean opens an inspection. Inspectors (or a manager/the owner) score each checklist item 0–5; any item below 4 fails (`inspections.scale_max` / `pass_mark`, PENDING PEND-15). Nobody can inspect their own clean.
- A failure sets the room back to Dirty and creates a **rework** task for the same worker with only the failed items (High priority, emailed). Finishing rework opens a re-inspection.
- **Owner only** can mark a room Ready without an inspection, with a reason (PEND-06, audited). Check-in shows a warning when the room isn't Ready (it does not block).
- **Operations › Room status** board.

### Schedules, maintenance and stock
- **Monday deep clean (HK-04):** `housekeeping:deep-cleans`, Mondays 06:00, one per active room, safe to repeat.
- **Recurring jobs (HK-08):** `maintenance:run-schedules` daily 06:05 creates the task on the due date and moves the schedule on (catch-up creates one task, not a backlog). **Equipment** register with warranty and job history.
- **Stock (HK-09):** ledger of movements (received / used / damaged / correction); on-hand is always the sum and can't go below zero. Corrections are manager/owner only, with a reason; movements can't be edited or deleted. Owner/managers are emailed once when an item hits its reorder level (again only after a restock).
- **Lost property (HK-10):** Front desk › Lost property; front desk, managers and owner only. Closing an entry records who and when.

### Screens
- `/admin` › **Operations:** Tasks, Room status, Inspections, Equipment, Recurring jobs, Stock. **Front desk:** Lost property. **Settings:** Task checklists, Cleaning times.
- `/staff`: **My tasks** (start, checklist, photos, done, report a fault), **Inspections** (inspectors, managers, owner), **Stock** (record used/received/damaged).

### Not yet
Rosters, shifts and fair task allocation from the cleaning times (M9); push notifications (M11); an antivirus scanner for uploads (interface still pending, SEC-08).

### Tests
322 passing (33 new in `tests/Feature/Housekeeping`). The `/staff` and new `/admin` screens are covered by Livewire tests; not yet clicked through in a browser (needs a staff sign-in).

## Milestone 9 — Employees & attendance (21 Nov 2026)

### Employees (EMP-01, EMP-03)
- **People › Employees:** profile linked to a login, department, job title, start/end dates, photo, phone and emergency contact (encrypted), and the person's ID on the clock terminal. New profiles start as *Waiting for approval*.
- Staff edit their own details in `/staff` › **My details** (name they go by, phone, emergency contact, photo). Changes wait until the owner or a manager approves them; managers can't approve their own.
- HR screens are for the **owner and managers only** (not reception or the administrator). Staff see only their own shifts, leave and attendance.

### Rosters (EMP-02)
- **Shifts** with clock-in/out windows (opens before start, late-after grace, closes after end). A shift ending before it starts runs past midnight.
- **Weekly roster** (pick several weekdays at once), **Roster changes & cover** (a different shift, a day off, or covering for someone), **Public holidays** (entered by the lodge, not seeded) and **Leave** (staff ask in `/staff` › My leave; owner/manager approve or decline with a reason).
- Precedence for a day: roster change → approved leave → public holiday (if that roster line doesn't work holidays) → weekly roster → off.
- **Roster (week view)** page; `/staff` › **My shifts** shows the next 14 days.

### Attendance (ATT-01..05)
- **Raw punches** are stored as received and can't be edited or deleted. Each has a composite dedup key (source + device + person + time + direction), so importing the same file twice adds nothing.
- Sources: **CSV import** (People › Attendance › Import clock CSV), **manual punch** (owner/manager, with a reason, audited) and a **Hikvision** adapter that deliberately refuses to run until the on-device test in `docs/HIKVISION_POC.md` passes. Punches for an unknown terminal ID are kept and linked when that ID is entered on an employee.
- **Derived days**, worked out hourly (`attendance:derive`) and after every import: Worked, Late, Absent, Incomplete, Off duty, Pending review. A rostered day is decided only after its clock-out window closes. **Off-duty staff are never marked absent**; punches on a day off become *Pending review*.
- **Corrections** (owner/manager, not your own): status and times with a reason; before/after go to the audit log and the day is locked against recalculation.
- **Export month (CSV)**: hours and statuses per employee per day, ready for payroll. No pay is calculated (DEC-09). Cells that look like spreadsheet formulas are escaped.

### Notifications (EMP-04)
Non-urgent staff emails (task assigned, low stock, leave decisions…) are not sent to someone who has an employee profile and is off duty at that moment. Urgent ones (urgent tasks and faults) always go.

### Demo data
`DemoStaffSeeder` (local only): employees for the demo receptionist, housekeeping, maintenance and inspector logins, with two **DEMO** shifts on weekdays.

### Not yet
Hikvision connection (needs the device), push notifications (M11), leave balances and pay (out of scope, DEC-09), retention/anonymisation of attendance records (PEND-11, M13).

### Tests
364 passing (42 new in `tests/Feature/Staff`). New screens covered by Livewire tests; not clicked through in a browser (needs a staff sign-in).

## Milestone 10 — Leisure & food (21 Nov 2026)

### Services (LSR-01/02)
- **Leisure › Services:** name, category (pool/day pass, braai, VIP area, spa, meal, other), price per person or per booking, duration, slot interval, minimum notice, opening hours per weekday, capacity (people, or bookings for e.g. one group per VIP area), largest group, guest cancellation cut-off, restrictions text, and switches for portal booking, charge-to-room and the safety acknowledgement.
- Times offered are only free slots inside opening hours. Capacity is checked under a row lock, so two receptionists can't overfill a slot.

### Spa (LSR-03)
**Leisure › Therapists & rooms.** A spa service needs one free therapist **and** one free treatment room; the hold is protected by a database exclusion constraint (like room inventory), so a therapist or room can never be double-booked. Cancelling or a no-show frees them.

### Bookings and payment (LSR-02, LSR-05)
- **Leisure › Leisure bookings:** reception books for in-house guests or walk-ins (only free times are listed).
- **In-house guests** can charge eligible services to the room; the charge is added once, when reception marks the booking **Done**.
- **Walk-ins** pay at reception first (**Take payment**): an invoice without a room booking is issued, and cash gets a receipt at once; EFT waits for verification on the Payments screen as usual.
- Guests may cancel in the portal until the service's cut-off; reception can cancel any time with a reason. Paid bookings must be refunded through the payment first. No-shows can be recorded after the start time; **no fees are charged** until the lodge sets a policy (PEND-05).
- **Guest portal › Book:** in-house guests choose a service, date and group size, pick a free time, and see/cancel their bookings.

### Meals and the kitchen (LSR-04)
- **Leisure › Meal ordering hours:** per menu category (e.g. Breakfast 18:00–07:30 overnight). Orders outside the window are refused with the window shown; the portal menu shows the hours.
- Every room-service order and every booked meal creates a **kitchen ticket** with the allergens copied from the menu. New `Kitchen staff` role; `/staff` › **Kitchen** refreshes every 15 s: Start → Ready (the guest then sees "On its way"). Room-service tickets close when reception marks the order Done (which is when it's billed); meal bookings are marked Served in the kitchen.

### Feature flags (LSR-06, PEND-14)
`features.indemnity`, `features.vouchers`, `features.packages`, `features.event_hire` — all **off**. Only the indemnity acknowledgement is built (records the acceptance time on the booking); vouchers, packages and event hire are not built.

### Demo data
`DemoLeisureSeeder` (local only): DEMO pool day pass, braai area, VIP 1, VIP 2, 60-min spa massage, dinner, one therapist and one treatment room. Names follow the spec; all prices, hours and capacities are placeholders.

### Not yet
Online self-booking and payment for day visitors on the public website (they book through reception or WhatsApp for now); no-show / late-cancellation fees (PEND-05); vouchers, packages, event hire (PEND-14).

### Tests
392 passing (28 new in `tests/Feature/Leisure`). Portal Book page checked in the browser at phone width.

## Milestone 11 — Reporting (21 Nov 2026)

### Owner dashboard (REP-01, REP-02, REP-06)
**Reports › Owner dashboard** (owner and managers): today, yesterday, last 7 days, this month, last month or a custom range (up to a year).
- **Rooms (stay date):** occupancy, room-nights sold/available, room revenue, ADR, RevPAR, nights blocked; stays split into confirmed / pending / cancelled / no-show / expired.
- **Money (transaction date):** payments received (and by method), refunds paid, invoiced, credit notes, leisure done, EFTs awaiting verification, money owed now.
- **Operations:** arrivals/departures, in house, rooms by cleaning status, housekeeping, inspection score, maintenance and faults, complaints, guest requests waiting, attendance, exceptions (payments needing attention, failed messages/jobs/report deliveries).
- **Bookings and marketing (created date):** booking sources, online conversion, WhatsApp price-list conversion, enquiries, campaigns.
- Every section says its date basis; formulas are in `docs/REPORT_METRICS.md`. No industry benchmarks.

### Daily report (REP-03, REP-05)
- `reports:daily` runs every minute; from `reports.daily_time` (17:00 SAST) it stores that day's snapshot **once** (plus month to date and tomorrow's arrivals) and sends it to every active owner.
- **Email:** headline totals only, no guest details, and a link to the report that needs a sign-in.
- **Web push:** behind a `PushNotifier` interface with a **log driver**; deliveries show as *skipped* (never "sent") until a push provider and keys are approved.
- Every send is a delivery row (status, tries, last error). Failures are retried after 5, 10, 20, 40 minutes (5 tries). A missed 17:00 run catches up the next minute.
- Guest escalations stay on their own every-minute schedule (REP-05).

### Archive and day close (REP-04)
**Reports › Daily reports:** every stored day, with deliveries and a manual retry. **Close the day** (owner/manager, from 17:00 that day, once, audited) records the reconciled money totals without changing the 17:00 snapshot.

### Campaign tracking (REP-06)
The website remembers, for the visit, the first `utm_source` / `utm_medium` / `utm_campaign` (or the referring site's host name) and stores it on website bookings and enquiries. No full URLs, IPs or extra cookies.

### Not yet
Real web push (needs approval: package + VAPID keys), push for urgent staff alerts, charts (figures only for now), PDF export of reports.

### Tests
410 passing (18 new in `tests/Feature/Reports`). Dashboard and archive covered by Livewire tests; not opened in a browser (needs the owner's 2FA sign-in).

## Milestone 12 — External channels (21 Nov 2026)

Built behind interfaces so either PEND-08 path (custom Laravel + channel manager, or a hybrid PMS) stays open. **Nothing is connected**: no provider has been chosen (PEND-07/08).

### Channel manager interface (CHN-01)
`ChannelManager`: fetch reservations, push availability, push rates, and an honest `isConnected()`. Only the **null driver** exists. **Bookings › Channels** lists Booking.com and LekkeSlaap (DEC-03), created switched off; each has room-code mappings, iCal rooms and a sync log.

### Importing OTA reservations (CHN-03, DEC-02)
`ImportChannelReservation` is what a real driver will call:
- New reservation → booked through the normal booking engine, confirmed, **with a physical room assigned**, source Booking.com/LekkeSlaap, external reference kept. Priced at the channel's total when given (invoice + room revenue use it).
- The same reservation sent again changes nothing (unique per channel + reference).
- **No room free, unknown room code, changed dates, or a cancellation for a guest already in house** → nothing is overbooked or moved automatically; it goes to **Bookings › Channel problems** and reception, managers and the owner get an urgent alert. "Try again" re-places it (e.g. after freeing a room); otherwise resolve it with a note.
- Cancellations from the channel cancel the booking and free the room.

### Monitoring (CHN-04)
- `channels:sync` every 15 minutes for enabled channels; every attempt is logged (OK / failed with the error / **not connected**).
- A channel counts as synced only after a successful run through a connected driver; otherwise it shows **Stale** once past its threshold. The screens say plainly that no channel manager is connected — no real-time claims. Channel problems and stale channels show on the owner dashboard.

### iCal fallback (CHN-02)
Per channel and physical room, clearly labelled as limited (dates only, not a channel manager):
- **Export:** a secret `/ical/{token}.ics` link the channel can read (taken dates only; no prices or guests; nights that came from that channel's own calendar are left out to avoid echoes). Off by default; the link can be replaced.
- **Import:** upload or paste the channel's calendar. Dates taken there block the room here (reason "Booked on another channel"); removed or moved dates are released; repeats change nothing. A clash with one of our bookings is **not** double-booked — it becomes a channel problem with an urgent alert.
- Automatic fetching from the channel's link is built but **off** (`channels.ical_fetch_enabled`, PENDING PEND-07).
- Reports count iCal-blocked nights separately ("taken on other channels"), not as rooms out of service.

### Not yet
A real channel-manager/OTA driver (PEND-07/08), pushing availability and rates (interface only), payment details from OTAs (virtual cards etc.).

### Tests
425 passing (15 new in `tests/Feature/Channels`, including a fake connected driver).

## Milestone 13 — Final quality (21 Nov 2026)

### Privacy (PRIV-01, PRIV-03, COMPLIANCE_TODO)
- Guest profile › **Privacy**: *Export their data* (POPIA access request, JSON download, logged), *Place / release legal hold*, *Anonymise* (owner only; refused on legal hold or with an unfinished booking). Anonymising replaces names and contact details in the profile, bookings, guest register (incl. ID numbers), messages, portal requests/messages, reviews, extra phones, leisure bookings and the matching audit entries. Issued invoices/receipts keep the printed name (tax records — VERIFY).
- **Retention framework:** `retention.guest_profile_months`, `retention.message_months`, `retention.portal_code_months` (all empty = keep) and `retention.enforcement_enabled` (no) — PEND-11. `php artisan privacy:retention` shows what would change; the nightly job changes nothing until the client approves and switches it on.

### Security
- Every refused access by a signed-in user is logged (who, method, path, route, hashed IP) — the spec's acceptance test: a housekeeping user opening the payments screen gets 403 and appears in the audit log.
- Security headers on every response (nosniff, frame options, referrer and permissions policy; HSTS over HTTPS). Content-Security-Policy deliberately left for go-live testing (Filament/Livewire need nonces).
- **SEC-08:** every upload passes a `FileScanner`; only a null scanner exists, so files are recorded as "not scanned" (never "clean"); an infected result deletes the file and logs it.
- `declare(strict_types=1)` added to the 30 generated files that lacked it.

### Backups (PRIV-05, acceptance 9)
`spatie/laravel-backup` v10 (approved): database every 4 h, database + uploads nightly, AES-256 encrypted zip, verified after creation, clean-up and daily health check. `php artisan backup:restore-test` restores the newest backup into a scratch `*_restore_test` database, compares all 90 tables and drops it — **passed** on 21 Nov 2026. See docs/BACKUP_RESTORE.md.

### Performance
Indexes added for the foreign keys used in joins and lookups (room-night ledger, booking rooms, payments, invoices, tasks, messages…). Public pages answer in 130–370 ms locally with debug on and no caches. Lazy-loading prevention stays on in development and tests.

### Accessibility
Automated browser check of the public site and guest portal: language, one h1, heading order, image alt text, form labels, button/link names, duplicate ids, and colour contrast (computed WCAG ratios). Fixed: heading order on the room and news lists, and faint grey text (news dates, portal footer and timestamps) raised to pass 4.5:1.

### Go-live readiness (acceptance 10)
`php artisan app:production-check` lists everything that blocks go-live (debug, HTTPS, secure cookies, DEMO records per table, demo accounts, fake/log drivers, backups off-site) and what needs a decision (pending settings, optional providers). docs/PRODUCTION_CHECKLIST.md is the full go-live list. Acceptance criteria are mapped to tests in docs/TESTING.md.

### Tests
433 passing (8 new in `tests/Feature/Quality`). Backup restore test passed; accessibility checked in the browser.

## Client inventory (22 Nov 2026)

The client supplied the real room types and rooms (PEND-04): Family Luxury Room (1: Family Luxury Room #1), Vista Room (1: Vista Room #1), Studio Apartment Room (2: Skyview, 18), Premium Room - Honeymoon Suite (1: Honeymoon Suite #1), Premium Room - Villa Suite (1: Villa Suite #1), Budget Room (2: rooms 5, 4), Twin Double Bed Room (2), Luxury Room (8: rooms 19, 2, 3, 17, 9, 22, 15, 20) and Standard Room (7: rooms 10, 11, 12, 6, 8, 16, 21), 25 rooms in all.

- `AccommodationSeeder` runs in every environment (part of `DatabaseSeeder`). It only adds what is missing, so re-running never overwrites the owner's edits.
- Prices and guest capacity were not supplied: every type starts at R0.00 with "Bookable" off. The Rooms & rates form refuses to make a type bookable at R0.00.
- Rooms without a supplied number have placeholder names and a PENDING note on the room.
- The DEMO room types and rooms were deactivated in `baselineCL` (kept so old test bookings stay valid). `DemoAccommodationSeeder` no longer switches them back on when re-run. They still need deleting before go-live (`app:production-check`).

### Tests
4 new in `tests/Feature/Bookings/AccommodationSeederTest.php`.

## Number of rooms per room type (22 Nov 2026)

Requested by the client: the Rooms & rates form has a **Number of rooms** field (create and edit), so a new Budget room is added by changing 2 to 3.

- `App\Actions\Inventory\SetRoomCount` does the work in one transaction with the rest of the form. Raising the number first switches back on rooms of that type that were switched off, then adds new rooms named "{Type} #N" (code `{SLUG}-N`) for staff to rename in the Rooms list.
- Lowering it switches off rooms without a booking or block on tonight or later, last in the list first. Rooms are never deleted. If too many rooms are still booked, the form shows why and saves nothing.
- The Rooms column in the room types list now counts bookable rooms only.

### Tests
5 new in `tests/Feature/Bookings/RoomCountTest.php`.

## Invoices section (22 Nov 2026)

Requested by the client.

- **Every invoice PDF** has a QR code that opens that invoice online (its private link), and a stamp: **PAID** in green when nothing is left to pay (on the invoice, or on the whole booking), **UNPAID** in red otherwise, VOID for voided invoices. Paid invoices no longer print the EFT payment box.
- **Online payment succeeds** → the booking is confirmed → the confirmation email now attaches the invoice (stamped PAID) as well as the receipt, and the "booking confirmed" message is sent by **SMS** whatever the preferred channel.
- **Walk-ins** booked at reception get the same invoice; once reception records the payment it shows PAID.
- **Bookings › Invoices** (admin): every invoice with search (number, customer, booking reference), PAID/UNPAID/VOID filter and a walk-in filter; an invoice page with lines and amounts; actions to open the PDF, **download** it, **email** it (PDF attached, any address, with an optional message from staff shown at the top of the email), and **WhatsApp** it (opens WhatsApp with the message and link ready, so it works before a WhatsApp provider is approved). Sending is recorded in the audit log.
- **New invoice** against a booking: the whole stay (only if the booking has no invoice yet, so nobody is billed twice) or an extra charge on its own invoice (same rules as reception's Add charge). It shows UNPAID with the amount to pay; optional email to the guest, with an optional message.
- `InvoicePolicy`: reception and the finance group (Owner, Manager, Administrator). Issued invoices are never edited or deleted.

### Tests
8 new in `tests/Feature/Finance/InvoicesTest.php`.

## Quotations section (22 Nov 2026)

Requested by the client: a section like Invoices for quotations.

- **Bookings › Quotations** (admin): every quotation with search (number, customer), Valid/Expired filter and status (Valid, Expired, Converted). Actions: open the PDF, **download**, **email** (PDF attached, optional staff message), **WhatsApp** (click-to-chat with the quotation link). An expired quotation cannot be sent.
- **New quotation** for a customer who has not booked: name, email and phone (stored encrypted), stay dates, then any mix of **room types** (priced by the rate engine, seasonal rates included; rooms × adults/children), **extras** (their own price and unit; the quantity is worked out from the nights and guests if left empty) and **services** such as spa treatments and pool/day passes (per person or per booking, × sessions). Staff never type prices. A live total is shown while filling in. Room types without a price are not offered. Validity in days (default 7), an optional note printed on the quotation, optional email on creation.
- Quotation PDFs have a QR code to the quotation's private link (`/documents/quotation/{token}`) and state that a quotation is not a booking.
- Migration `2026_12_03_100000`: `quotations.recipient_email`, `recipient_phone` (encrypted), `notes`, `public_token`.
- `QuotationPolicy`: reception and the finance group. Quotations are never edited or deleted.
- **Book** (PAY-04): turns an accepted quotation into one booking held for payment, like a front-desk booking. All quoted rooms (several types and rooms allowed) are checked for availability and assigned; extras are added; quoted services (spa, day passes) go on the booking's invoice marked "time to be arranged", for staff to schedule in Leisure. Staff confirm the guest's name and contact details, who booked it and how long to hold the rooms. Prices are today's: if they changed since the quote, the Book window says so before anything is created. A quotation can be booked once, only while valid, and only if it has rooms. Status then shows Booked with the booking linked.
- Migration `2026_12_03_110000`: `quotations.items` (jsonb), what the quote was made of. `CreateReservation` now accepts extra rooms and other priced lines for this.

### Tests
6 new in `tests/Feature/Finance/QuotationsTest.php`.

## Email history for invoices, quotations and receipts (22 Nov 2026)

Requested by the client: anything emailed must show that it was sent, to which address, and how many times.

- New table `document_deliveries` (migration `2026_12_03_120000`): one row per email of an invoice, quotation or receipt, with the address (encrypted), when, who sent it (empty = automatic) and how (sent by staff, or automatically with the booking confirmation).
- Recorded after a successful send: Email on an invoice or quotation, "Email it now" when creating one, and the booking-confirmation email (its attached invoices and receipts).
- Invoices and Quotations lists: an **Emailed** column ("Not sent", "Sent 2× to guest@…", or "Sent 3× to 2 addresses"; hover for each address). The invoice and quotation pages have an **Email history** section: each address with how many times and when last, then every email with time, address, how and by whom.
- Addresses are compared in lower case, so "Guest@Example.test" and "guest@example.test" count as one address.

### Tests
3 new (2 in `InvoicesTest`, 1 in `QuotationsTest`).

## Weekend roster (24 Nov 2026)

The client said some workers also come on Saturday and Sunday. The roster already supported every day of the week (Staff › Roster patterns, one shift per weekday per employee); only the DEMO staff were Monday to Friday.

- `DemoStaffSeeder`: the DEMO Receptionist and DEMO Housekeeping worker now also work Saturday and Sunday (keeping Monday to Friday); Maintenance and Inspector stay on weekdays. Re-running the seeder adds missing weekend days only and leaves other roster edits alone. Applied to `baselineCL`.
- Real staff, their days and shift times are still to be supplied (PEND-04); they are entered under Staff › Employees and Staff › Roster patterns.

### Tests
2 new in `tests/Feature/Staff/WeekendRosterTest.php`.

## Recurring tasks by day, week or month (24 Nov 2026)

Requested by the client: a task given to a worker can be for the day, the week or the month, so tasks must be able to repeat.

- **New task** (Operations › Tasks) has a **Repeat** option: does not repeat, or every N days, weeks or months, with an optional end date. The first task is created at once for its first due date; the rest come from a recurring schedule, each for the same worker, at the same time of day, with the same checklist, priority and notes.
- **Recurring jobs** (Operations) now repeats every N days, weeks or months (was days only), with an optional end date, a due time, priority and notes. Monthly jobs keep their day of the month (31 January → 28 February → 31 March). Changing the next due date or how often it repeats restarts the pattern from the new date.
- `maintenance:run-schedules` (daily 06:05) creates each task on its date, still one task when runs were missed, and switches a schedule off once its end date has passed.
- Migration `2026_12_04_100000`: `maintenance_schedules.interval_days` renamed `repeat_every`; new `repeat_unit`, `starts_on`, `ends_on`, `due_time`, `priority`, `notes`. Existing schedules carry on every N days. New enum `App\Enums\RepeatUnit`.

### Tests
5 new in `tests/Feature/Housekeeping/RecurringTasksTest.php`; the existing schedule test updated.

### Update: choose the days with tick boxes (24 Nov 2026)

At the client's request the New task form now asks **When**:
- **One day**: a calendar date and an optional time (empty = by the end of that day; the date defaults to today, so new tasks always have a due date).
- **On chosen days every week**: tick boxes Mon–Sun (with select all), a time, a start date from the calendar and an optional end date. The first task is on the first ticked day from the start date; then one task on each ticked day, e.g. "Every Mon, Wed, Fri" at 09:00. All seven ticked = daily; Mon–Fri = "Every weekday"; Sat & Sun = "Every weekend".
- **Every month**: on the start date's day of each month, at the chosen time, with an optional end date.

Recurring jobs has the same day tick boxes when it repeats weekly; if "Next due" is not a ticked day it moves to the next ticked day. Migration `2026_12_04_110000`: `maintenance_schedules.weekdays` (jsonb). 10 tests in `RecurringTasksTest`.

## WhatsApp bookings pay by bank transfer only (24 Nov 2026)

Client decision: guests who book through a WhatsApp price-list link may only pay by bank transfer (EFT).

- The booking form opened from a price list offers only "EFT (bank transfer)" and explains that banking details and the reference follow after booking. Choosing card or Instant EFT anyway is refused and nothing is booked.
- Bookings with source "WhatsApp" (price-list bookings, and staff bookings marked "WhatsApp") show no "Pay with Instant EFT / Card" buttons; the bank details open straight away. The online checkout refuses them. If bank details are not set yet, the guest is asked to reply on WhatsApp.
- Ordinary website bookings are unchanged (Instant EFT, card or EFT). `Booking::isBankTransferOnly()`.

### Tests
2 new in `tests/Feature/Messaging/PriceListTest.php`; the existing price-list booking test now pays by EFT.

## Room amenities with icons (24 Nov 2026)

The client supplied 45 room amenities (shower, bathtub, bed types, accessibility, Wi-Fi, kettle, safe, pet-friendly…).

- `AmenitySeeder` (part of `DatabaseSeeder`, every environment) adds them in the client's order as "In the room" amenities, each with an icon. Re-running leaves staff edits alone; a DEMO amenity with the same name becomes the real one and loses its placeholder text.
- Icons: **Phosphor Icons** (MIT licence, `codeat3/blade-phosphor-icons`, duotone style), chosen at the client's request for looks. Where Phosphor has no exact picture, a close one is used (kettle: steaming bowl; mini-fridge: cold thermometer; microwave: oven; iron: T-shirt; blackout curtains: moon and stars; hot tub: waves; bed linen: folded shirt; all bed sizes: bed).
- The icon appears before the name on the room page ("In the room"), on the Features & Amenities page, in the room type tick boxes (Bookings › Rooms & rates, now searchable with select-all) and in the Amenities list. Website › Amenities has an icon picker with previews. Unknown or missing icons fall back to a check mark.

### Tests
4 new in `tests/Feature/Website/AmenityIconsTest.php` (every icon exists, order, re-run safety, room page, tick boxes).

## Fix: website photos were saved privately (24 Nov 2026)

- Room photos, page header photos and news cover photos uploaded in the admin went to the default disk (private "local" on a laptop, the private bucket on Laravel Cloud), so the website could not show them. The upload fields and media collections now use the public media disk (`media-library.disk_name`: `public`, the public bucket on Cloud). The 5 photos already uploaded locally were moved to the public disk.
- The booking-confirmed email failed when a booking had more than one invoice or receipt (lazy loading in the PDFs). The documents are now loaded with their booking, invoice and payment.
- Local data: a duplicate "Standard Room" type created on 24 Nov was merged into the original (the client's 7 real rooms): price, description, amenities and photos moved; test booking BL-ENZ2M5 moved from a placeholder room to Room 10 with an audited room move; the duplicate and its placeholder rooms were switched off (not deleted).

### Tests
2 new: room photo upload lands on the public disk (`AmenityIconsTest`); confirmation email documents render for a booking with several invoices and receipts (`InvoicesTest`).

## Copy laptop content to Laravel Cloud (24 Nov 2026)

Pushing to GitHub deploys code only; each site has its own database and photo storage. To bring room content set up on the laptop to the Cloud site:

```
php artisan app:copy-content-to-cloud          # dry run: lists what would change
php artisan app:copy-content-to-cloud --apply  # copies it
```

- Copies amenities (by name), room types (by address/slug: name, description, guests, prices, bookable, order), their rooms (by code), ticked amenities, and room photos with their website sizes (to the public bucket). Only adds what is missing and updates what changed; photos are never copied twice. DEMO room types and amenities are skipped. Bookings, guests, payments and users are never copied.
- Laptop only (refuses in any other environment). Needs the Cloud CLI signed in (`php vendor/bin/cloud auth`) and `CLOUD_COPY_*` in `.env` (resource IDs, not secrets; see `.env.example`). The database password and bucket keys are read from the CLI on each run and never stored or printed.
- `App\Services\Website\CloudContentCopy`, `App\Console\Commands\CopyContentToCloud`, `config/cloud_copy.php`.

### Tests
3 new in `tests/Feature/Website/CloudContentCopyTest.php` (against an empty copy of all tables in a separate schema).

## Separate header photo for room types (25 Nov 2026)

Bookings › Rooms & rates › Photos and amenities now has a **Header photo** box (one wide banner, about 2400 × 1350, 16:9) above **Gallery photos** (cards, about 2400 × 1800, 4:3). Without a header photo the first gallery photo is the banner, as before. `app:copy-content-to-cloud` copies header photos too (a new one replaces the old on Cloud). 3 tests in `tests/Feature/Website/RoomHeaderPhotoTest.php`.

## Discounts on invoices and quotations (PAY-11, 28 Nov 2026)

- New invoice and New quotation have a **Discount (optional)** section: no discount, a **percentage** (0.01–100%) or an **amount** in rand, with an optional reason printed on the document. It comes off the subtotal before VAT; an amount larger than the subtotal is reduced to it.
- Stored on the document: `discount_cents`, `discount_percent` (null for an amount) and `discount_reason` (migration `2026_12_05_100000`, with a check constraint). The PDF shows "Discount 10% (Returning guest) − R…" between Subtotal and Total; the admin pages show it too; the quotation form's live total includes it.
- A discounted whole-stay invoice lowers the booking's total and deposit, so paying the invoice confirms the booking. Extra-charge invoices add the discounted amount to what the guest owes. Booking a discounted quotation applies the same discount to the booking and its invoice (a percentage on today's prices; the "prices changed" warning includes the discount). Converting a quotation to an invoice keeps its discount.
- `App\Support\Discount`, `App\Filament\Forms\DiscountFields`, `HasDiscount` on Invoice and Quotation, `DocumentIssuer::amounts()`.

### Tests
5 new in `tests/Feature/Finance/DiscountsTest.php`.

## Deleting room types (INV-08, 28 Nov 2026)

Client request: room types can be deleted from the list with tick boxes, and from a room type's edit page.

- **Bookings › Rooms & rates:** tick room types, then **Delete selected**. **Edit** a room type: **Delete room type** at the top. Both ask for confirmation. Owner, Manager and Administrator only (as for editing room types).
- A room type is deleted with its rooms, room blocks, seasonal rates, ticked amenities and photos. A room type that has **ever been booked** (any booking, even cancelled) is kept, so booking history and invoices stay intact: the edit page's button is greyed out with the reason, and the bulk delete reports which were kept ("switch off Bookable instead"). Single rooms are still never deleted on their own (lower Number of rooms instead).
- Booking or re-pricing a quotation whose room type was deleted now says so instead of failing.
- `App\Actions\Inventory\DeleteRoomTypes`; `AccommodationTypePolicy::delete` now allows never-booked types.

### Tests
3 new in `tests/Feature/Bookings/RoomTypeDeletionTest.php`; the old "never delete" test now checks booked types and single rooms.

## Website content from the client (28–29 Nov 2026)

- **Our rooms order** (client): Family Luxury Room, Vista, Studio Apartment, Standard, Family Room, Twin Double Bed, Honeymoon Suite, Villa Suite, Budget; Luxury Room (hidden) last. `AccommodationSeeder` uses the same order.
- **Room descriptions:** summary and description for each room type, written from its photos and guest numbers (no prices in the text: the page shows the live price).
- **Spa & Massage page:** short description, banner and gallery (page **Gallery photos**, new on every page), and a **Treatments & prices** list from Services (category Spa, active, not demo) with a photo per treatment (new Service **Photo** box). Five treatments from the client's price list; booked through reception (no opening hours yet, so not bookable online).
- **Leisure Facilities** (was Services, now `/leisure-facilities`, menu "Leisure"): Day Visit (R100 pp, pool and braai area), VIP 1 Area (R100 pp) and VIP 2 Area (R150 pp), minimum group 10, each with a photo gallery (new Service **Gallery photos** box). The placeholder Pool, Braai and VIP pages are unpublished; `/services`, `/swimming-pool-and-day-passes`, `/braai-facilities` and `/vip-areas` redirect to the new page. The client's flyer and text named another business: never used.
- **Public phone:** 057 353 1660 (reception, from the client's price list) in Settings › contact.phone.
- **`app:copy-content-to-cloud`** now also copies website pages (by key), services (by slug; demo ones only updated, never added), redirects and the contact settings, and keeps page, service and room type photo collections the same as the laptop (removed photos are removed on Cloud too).

### Tests
`SpaPageTest` (4), `LeisureFacilitiesPageTest` (2), 1 new in `CloudContentCopyTest`; `AccommodationSeederTest` and `PublicSiteTest` updated.

## "Book this Room" on room pages (WEB-09, 29 Nov 2026)

Each room page has a **Book this Room** button (and its date form) that opens Check Availability for that room type (`?room=<slug>`). After a date search:
- the room is free: **"Your Room is Available"** with its price and Book button, then **Other rooms available**;
- the room is taken: **"Sorry, the specific room you want (…) is unavailable, but please see the other available room types for these dates."** and the other free rooms;
- nothing is free: **"Sorry, we don't have any rooms available on those dates."**

4 new tests in `tests/Feature/Website/EnquiryTest.php`.

## Decorations on Leisure Facilities (LSR-01, 29 Nov 2026)

- New service category **Decorations** and optional **Prices by group size** on services (`price_tiers` jsonb, migration `2026_12_06_100000`; Services form repeater). The website shows "from" the lowest price and a Group size / Price table instead of the single price.
- **Decorations** (after VIP 2): the client's price list (10 people R2 500, 15 R3 000, 20 R3 500, 30 R4 500, 40 R5 500; per booking), what every package includes, "Entrance fees are paid separately. Own decor is not allowed.", and 5 photos. Booked through reception.
- `app:copy-content-to-cloud` copies `price_tiers`.

### Tests
1 new in `LeisureFacilitiesPageTest`, 1 new in `LeisureScreensTest`.

## "Book <service>" with WhatsApp, phone and email (29 Nov 2026)

"Contact reception to book" is replaced by **Book <service>** (e.g. "Book VIP 1 Area", "Book a Spa Treatment") with round icon links: WhatsApp (message prefilled "Hi. I would like to book <service>."), phone (tap to call, +27 form) and email (subject "Booking: <service>", same message). Each icon appears only once its contact setting is filled in (`x-site.book-service`, `SiteContent::phoneUrl`, `SiteContent::emailUrl`). WhatsApp number +27 65 590 0760 set in Settings › contact.whatsapp (client, 29 Nov 2026). 2 new tests in `LeisureFacilitiesPageTest`.

## News post: End Year Massage Package (CMS-02, 29 Nov 2026)

- Posts get a **More photos** gallery (shown as cards below the post). Promotion and event posts end with **Book the <title>** and the WhatsApp, phone and email links.
- Promotion "End Year Massage Package" from the client's flyer: what's included, R550 per person, every Friday and Saturday; cover and gallery photos. The flyer's street address is left out (it contains another business name).
- `app:copy-content-to-cloud` now also copies non-demo posts (by slug, without author or publisher) with their cover and gallery photos.

### Tests
1 new in `PublicSiteTest`, 1 new in `CloudContentCopyTest`.

## Room feature: Room 20 (CMS-02, 29 Nov 2026)

- Post photos can carry a caption (media custom property `caption`), shown under the photo; captioned galleries use two larger columns.
- News post "Room Feature: Room 20" with four captioned photos. The client lifted the "never use Nyala" rule on 29 Nov 2026; the post names "Nyala Lodge" as asked.

## Featured photo on posts; Foot Spa post (CMS-02, 29 Nov 2026)

- Every news and events post now shows its cover as a **featured photo on top of the article**, before the text (with its caption, if any); the page header is plain. Featured photos no longer repeat in the post galleries.
- Promotion "Treat Your Feet at Our Foot Spa": R280 per person, Monday to Saturday, featured photo plus two captioned photos and the Book links. 1 new test in `PublicSiteTest`.

## Photo viewer (WEB-03, 29 Nov 2026)

Clicking or tapping a photo on room pages, the Spa page (treatments and gallery), Leisure Facilities (each facility its own set) and news posts (featured photo and gallery) opens it large in a viewer with its caption. Close with the X, Esc or a click outside; previous/next arrows, arrow keys and swipe step through the photos of the same set ("2 / 7"). Uses the browser's `<dialog>` (focus returns to the photo; page scroll locked while open), `App\Support\Lightbox::attributes()` on each photo, `x-site.lightbox` in the site layout and `resources/js/lightbox.js`. No new packages. `RoomHeaderPhotoTest` checks the markers.

## Policies, house rules and About page (PEND-05, 29 Nov 2026)

- Client supplied the cancellation policy, house rules, liability, safety and acceptance terms. **Booking & Cancellation Policies**: payment (full payment 7 days before arrival, rates at time of booking), cancellation charges (7–14 days 25%, 1–7 days 50%, day of arrival or no-show 100%), R250 refund admin fee, early departure, acceptance of terms. **House Rules**: check-in 2:00 PM / check-out 10:00 AM, visitors, room rules, premises, safety and security, liability. Both no longer DEMO.
- Settings `booking.check_in_time` 14:00 and `booking.check_out_time` 10:00 (no longer pending): shown on room pages ("Check-in from 2:00 PM · Check-out by 10:00 AM", `SiteContent::stayTimes`) and in the guest portal.
- FAQs: check-in/out and day visits answered; new questions on payment, cancellations, visitors, smoking, children in occupancy, own speakers and decorations.
- **About** page unpublished (gone from the menu and footer); `/about-us` redirects to the homepage.
- `app:copy-content-to-cloud` also copies FAQs (by question; demo ones never added) and the check-in/out settings.
- The cancellation charges are shown on the website only; refunds are still worked out by staff (no automatic cancellation fees).

## Rebrand to Lodge@Nyala (29 Nov 2026)

- Client decision: the guesthouse is **Lodge@Nyala** (supersedes the "Baseline Lodge, never Nyala" project rule). Replaced in APP_NAME, website, guest portal, emails, PDFs, dashboards, iCal, WhatsApp/SMS text, seeders, tests and the database content (pages, posts, services, message templates, photo descriptions). Internal names (repo, `baselineCL` database, Cloud app) unchanged.
- Logo: `public/images/logo.webp` (full, footer), `logo-emblem.webp` (header), `favicon-32.png` and `icon-192.png` (browser tab, phones, dashboards).
- Contact: 11 Nyala Street, Doorn, Welkom, South Africa · booking@nyalalodge.co.za · new setting `contact.website` www.nyalalodge.co.za (footer, Contact page) · WhatsApp +27 65 590 0760.
- Homepage: the green section before the footer now carries the About Lodge@Nyala write-up (`website.intro`) with the Check availability button.
- `app:copy-content-to-cloud` also copies the site name, homepage tagline and intro, and message template wording. Cloud also needs `APP_NAME=Lodge@Nyala`.

## Price list photos; duplicate room type removed (30 Nov 2026)

- The WhatsApp price list page shows up to two photos of each room (header photo first), which open in the photo viewer. 1 new test in `PriceListTest`.
- The old duplicate Standard Room type (`standard-rooms`) and its 7 rooms were deleted on the laptop (client request), with the released "moved from" record of test booking BL-ENZ2M5 (that booking stays on Standard Room #10). New `php artisan app:delete-room-type {slug}` deletes a never-booked room type on any environment (for Cloud). 1 new test in `RoomTypeDeletionTest`.

## Emails section (PAY-02, 30 Nov 2026)

- Admin panel › **Emails**: every email the system sends (invoices, quotations, booking received/confirmed, daily reports, website enquiries, staff alerts, sign-in/password emails), newest first, with type, recipients, subject, the invoice or quotation it was about (linked) and who sent it. Filter by type and date, search by subject. **View** shows the email as sent, in a sandboxed frame, with its attachments listed.
- Recorded by `App\Listeners\RecordSentEmail` on Laravel's `MessageSent` event into `sent_emails` (migration `2026_12_07_100000`; recipients and contents encrypted). Sign-in and password emails are listed without their contents (one-time links are not stored). Earlier invoice/quotation emails were brought in from their email history (without contents).
- Read-only, for Owner, Manager and Administrator (`SentEmailPolicy`). 3 tests in `tests/Feature/Finance/SentEmailsTest.php`.

## Website theme from the logo (WEB-01, 30 Nov 2026)

- Colours from the Lodge@Nyala logo: forest green (`lodge-700/800/900` #3f5c43 / #31473a / #26352b), antique gold (new `gold-300…600`, #a88448 at 500) and warm cream (`sand-*`). Gold replaces the bright amber for labels, stars and the homepage call-to-action button; amber is kept for alerts (demo banner, warnings). Browser theme colour, PDFs and the reception sheet use the new green.
- Fonts (client choice, via the Vite Bunny fonts plugin): classic serif Cardo bold for headings (`.font-display` is always 700), for the luxury-hotel feel; rounded, sturdy Nunito for text. (Quicksand headings were tried first and replaced.)
- Homepage welcome band uses the client's pool-and-pergola photo (`public/images/home-hero*.webp`) with a green shade for legible text. Contrast checked: green links on cream 7:1, gold button text 5.5:1, gold on green 7.5:1.
- "Luxury hotel" feel (client chose the look of the ThemeForest "Luxurious" Tailwind template; its code and demo photos are not used): full-screen centred homepage welcome with uppercase heading and two buttons; search box overlapping the photo; centred section titles with a gold-lined label and the last word in gold (`x-site.section-heading`); white and cream bands that alternate; soft-shadow cards with photo zoom on hover, big gold prices and faint 01/02/03 numbers; an "About" block with photo and a dashed highlights box (tight security, secure parking, spa, leisure — from the client's own write-up); a green contact strip above the menu; inner pages get a shaded photo banner with a "Home / page" trail. Sections fade up on scroll (`resources/js/reveal.js`), switched off for reduced motion and never hiding content without JavaScript. Shared styles: `.eyebrow-lines`, `.btn-gold`, `.btn-outline`.
- Admin and staff panels share a Lodge@Nyala Filament theme (`resources/css/filament/admin/theme.css`, built by Vite, registered with `->viteTheme()` on both panels): hand-picked forest-green primary palette (`App\Support\PanelTheme`, as Filament's generated palette came out too bright), Stone greys, Nunito text and Cardo serif headings (`->font()` / `->serifFont()`, served by Bunny Fonts), cream page background, deep-green side menu with gold for the current page, a gold line under the top bar, rounder cards, and branded sign-in pages (cream with a gold glow, gold-edged card). Logo: emblem on a cream tile plus the name (`resources/views/filament/brand-logo.blade.php`), with a gold "Staff" tag on the staff panel. Dark mode keeps Filament's dark greys with the same accents. Test: `PanelAccessTest` (WEB-01).

## Booking confirmation emails to the guest and reception (MSG-03, PAY-02, 30 Nov 2026)

- Guest (already in place, checked): when an online payment confirms a booking, `SendBookingConfirmation` emails the guest "Booking confirmed" with the invoice stamped PAID and the receipt attached, plus the SMS. Online bookings are paid in full (`payments.deposit_percent` = 100), so the invoice is always PAID at that point.
- Reception (new): `NotifyReceptionOfConfirmedBooking` listens for `BookingConfirmed` and emails the address in the new setting `booking.reception_email` (client: booking@nyalalodge.co.za; empty switches it off). The email (`NewConfirmedBooking`) names the guest, reference, dates and nights, rooms, guests and amount paid with the payment method, and links to the booking in admin; contact details stay in admin. Sent for every confirmation (online payment or EFT verified by staff). A failed email never blocks the confirmation. Shown in the Emails section as "New booking (to reception)". The setting is copied to Cloud by `app:copy-content-to-cloud`.
- Emails only reach real inboxes once a mail service replaces the `log` mailer (docs/INTEGRATIONS.md).

## Reference numbers start with LN (PAY-02, client decision 30 Nov 2026)

- Every number starts with "LN" (Lodge@Nyala) and keeps its type: bookings `LN-XXXXXX` (was `BL-`), invoices `LN-INV-000001`, receipts `LN-REC-…`, quotations `LN-QUO-…`, credit notes `LN-CRN-…`, leisure bookings `LN-LS-XXXXXX` (was `LS-`).
- Migration `2026_12_08_100000_use_ln_prefix_for_reference_numbers` changes the document prefixes and renames existing numbers (bookings, documents, leisure bookings and the payment reference guests are asked to use); sequences carry on from the same number. Messages, emails and activity log entries already sent keep the number they went out with. Runs on Cloud with the next deploy.
- Tests: `ReferenceNumbersTest`, `LeisureTest` (LN-LS), updated `PlaceBookingTest`, `OnlineBookingTest`, `PaymentsTest`.

## Logo and terms and conditions on every document (PAY-02, client request 30 Nov 2026)

- Invoices, quotations, receipts and credit notes (all built from `components/pdf-layout`) now show the full Lodge@Nyala logo (`public/images/logo-document.png`, a 21 KB PNG made from `logo.webp`, embedded in the PDF) and the website address. The printed arrivals sheet shows the logo too.
- The client's terms and conditions (cancellation policy, house rules, liability, safety and security, acceptance of terms) are printed at the bottom of every document. Wording is in the setting `payments.document_terms` (seeded from `App\Support\DocumentTerms::CLIENT_WORDING`, editable in admin, copied to Cloud by `app:copy-content-to-cloud`); each paragraph's capitalised heading is printed in bold. Wording as supplied, with the lodge named "Lodge@Nyala" throughout (client correction).
- The safety note and terms are pinned to the bottom margin of the page (a fixed block, plus an invisible copy after the content that reserves the same space, so they never overlap the document).
- One page at all times: `DocumentPdf::renderFitted()` renders at size level 0 and, if the PDF runs past one A4 page, tries levels 1–4 (smaller terms first, then tighter margins, QR codes and table rows). Normal documents stay at full size; a 30–40-line invoice fits at the smallest level. Anything longer still would run onto a second page rather than become unreadable.
- Tests: `DocumentLayoutTest`.

## Document redesign (PAY-02, client request 30 Nov 2026)

- Ink-light modern look for invoices, quotations, receipts and credit notes (client: cheap to print): white page with no filled areas; logo, "Lodge@Nyala" in a serif heading, "Accommodation · Spa · Venue" and contact details on the left, the document title in spaced dark-green capitals on the right; a thin gold rule; billed-to / booking / due-date details as plain labelled text; item table and totals drawn with thin lines only; outlined PAID / UNPAID stamp; receipts show the amount between two thin rules. A first version with a green header band and shaded cards was replaced the same day. Built-in PDF fonts only (Helvetica, Times), so files stay ~58 KB.
- The terms block is pinned to the bottom of the page: its last line sits on the lowest printable line (14pt from the edge); an invisible copy after the content reserves the space, so nothing overlaps.
- Client decision: the "scan to check this document online" QR code is no longer printed on invoices and quotations; only the reception QR remains. The online document link still exists for emails.

## Guest identity, residence, VAT and company details (BOOK-06, client requirement 30 Nov 2026)

- Every booking now collects first name, surname, email, phone, **ID or passport number**, **country of residence** (all required) and **VAT number** (if any). A "booking for a company" option asks for the **company name, address, contact person and phone** (required when ticked); the VAT number is printed as the company's.
- Where: online booking form (company fields appear when the box is ticked, no JavaScript), reception "New booking", "Book" on a quotation (pre-filled from the quote), and editing a guest in the Guests section (guests are still created with their first booking, never on their own). Shared pieces: `GuestDetails` (data + validation), `GuestDetailsFields` (Filament fields), `Countries` (ISO list, South Africa first).
- Quotations (client choice): the company option, VAT number and country only, no ID number. Leisure bookings and WhatsApp price lists stay quick (name and phone).
- Storage: new guest columns (migration `2026_12_09_100000`); the ID number is encrypted, hidden, never in the audit log or on documents, included in the guest data export and cleared on anonymisation. Invoices and quotations keep a copy of who they are billed to (`bill_to`), so a company invoice shows the company name, "Attn" contact person, address, phone and VAT number; receipts show the company too. A returning guest's details are updated by their latest booking.
- Channel (OTA) bookings cannot collect these details; staff add them by editing the guest.

## Office QR on every document (REC-06/07, client requirement 30 Nov 2026)

- Every invoice, quotation (including quotes without a booking), receipt and credit note now prints an office QR: "For office use: scan at reception to open this … in our system." Each document has its own opaque random code (`office_code`, migration `2026_12_10_100000`), created the first time it is printed; the QR never contains personal data and only works for signed-in staff.
- Scanning (camera, USB scanner or typed code on Front desk › Scan document) opens: an invoice → its invoice page; a quotation → its quotation page; a receipt → the original receipt PDF (receipts have no admin page); a credit note → its invoice. Older printouts carrying the booking's code still open the booking. Every scan is written to the audit log.
- "Replace QR code" on a booking also cancels the office codes on that booking's documents; they get new codes the next time they are printed.

## Demo content and accounts removed (laptop, 30 Nov 2026, client request)

- Backup first: `storage/app/private/backups/baselineCL-before-demo-cleanup-20261130-1443.dump` (pg_dump custom format; not in git).
- Deleted on the laptop database, in one transaction: the 8 demo staff accounts (only `administrator@baseline-lodge.test` is left, renamed "Administrator"), 4 demo employees, 2 demo shifts and their roster patterns, "Demo Standard Room" and its 4 demo rooms, 2 demo extras, 6 old DEMO services and 2 DEMO therapists/rooms, 5 DEMO menu items, 4 demo amenities, 2 demo FAQs and 5 old hidden demo pages; and all test data: 3 bookings, 3 guests, 3 invoices, 5 receipts, 6 payments, 1 quotation, messages, price lists, the enquiry and sent-email copies. Document numbers restart at LN-…-000001. The audit log is kept.
- The Privacy Policy page now has real Lodge@Nyala wording (no longer demo).
- Code: the yellow "DEMO — placeholders" banner on the website and the "DEMO DOCUMENT" line on PDFs are gone. Demo badges remain in the code but only show for records marked demo, and none are left. The demo seeders still exist for automated tests.
- Cloud is unchanged; its database never had the demo accounts or bookings.
- Tax number vs VAT number (client requirement, 30 Nov 2026): a private guest may give a **tax number** (new `guests.tax_number`, migration `2026_12_11_100000`); a company gives its **VAT number** (`guests.vat_number`, now company-only). Forms show "Tax number (if any)" until "booking for a company" is ticked, then "Company VAT number (if any)" with the other company fields (online form, reception booking, book-a-quotation, guest edit, quotations). Documents print "Tax no." for a private guest and "VAT no." for a company. Existing private guests' VAT numbers moved to the tax number.
- What documents print (client requirement, 30 Nov 2026): everything collected **except the ID/passport number and the country of residence**. Private guest: name, email, phone, tax number. Company: company name, "Attn" contact person, address, company phone, VAT number, then "Booked by" the guest with their email and phone. Shared partial `pdf/partials/bill-to`; quotations fall back to their own recipient email and phone. Because the copy now holds email and phone, `bill_to` on invoices and quotations is stored encrypted (`encrypted:array`, migration `2026_12_12_100000` converts the column to text and encrypts existing copies).
- The office QR now stands alone on documents, without a caption (client request, 30 Nov 2026).

## Guest portal by email (GST-02, GST-05, client request 2 Dec 2026)

- Email is free and already working, so the portal no longer depends on an SMS provider:
  - At check-in the guest is emailed "Welcome to Lodge@Nyala: your guest portal" with their personal portal link (`PortalWelcomeMail`), as well as the SMS/WhatsApp message (`BookingMessages::portalWelcome`).
  - When a guest scans the room QR and enters the phone number on the booking (or one the booker authorised), the 6-digit code is sent by SMS **and** emailed to the booking's email address (`PortalCodeMail`). The sign-in and verify screens say so. Numbers not on the stay still get the same reply and nothing is sent.
- A failed email never stops the SMS/WhatsApp message or the check-in. Both emails appear in the Emails section as "Guest portal (code or link)" without their contents, so codes and sign-in links are never stored.
- Tests: `PortalAccessTest` (GST-05 welcome email, GST-02 emailed code signs in, nothing emailed for an unknown number), `SentEmailsTest` (GST-03 contents not kept).

## Workforce expansion (WFM-01..19, client specification 2 Dec 2026)

- Checklist and gap analysis: `docs/WORKFORCE_EXPANSION.md`. Instructions for management: `docs/WORKFORCE_MANAGEMENT_GUIDE.md`.
- Kept and extended, not replaced: employees, roster patterns (still the only scheduling engine), attendance punches and calculator, tasks, inspections.
- New: employee name parts, birthday, address and private photo; "Invite to sign in"; work schedules (draft → preview → publish, recurrence, temporary periods, breaks, copy); presence-only attendance and early leave; `AttendanceSummary` and the Attendance register (CSV); task catalogue; duties with hand-overs and the Sunday/Monday swap; room responsibilities; 19 maintenance checks filtered by room features with per-check results; paused / blocked / awaiting-materials statuses; "What I Am Doing" staff home; Workforce today board; activity report with CSV; scheduled commands `workforce:generate-duties` (05:00) and `workforce:flag-long-activities` (hourly).
- Data set up on the laptop: the seven employees (Lehlohonolo, Valencia, Keneuoe Salewe, Thato, Thabo, Isaac, Sandile) with departments and **draft** timetables, the catalogue, 8 activity buttons and 21 duties. Thabo's inspections and Isaac's pressure washing are switched off until frequencies and places are supplied. Room 7 (missing) and Room 1 (ambiguous) are not assigned.
- Migrations `2026_12_13_100000` to `2026_12_13_130000`. Tests: `WorkforceScheduleTest`, `AttendanceSummaryTest`, `WorkforceDutiesTest`.
- Timetables published on the laptop on 2 Dec 2026, from Mon 7 Dec 2026, until changed (client choice). Not done: Hikvision device untested on site; staff accounts not invited (no emails supplied).

## My details and employee Work page (client request, 2 Dec 2026)

- My details (staff panel) now asks for the ID or passport number, physical address, email address, phone number and next of kin (name, relationship, phone; the old emergency contact fields are the next of kin). All are required for a complete profile and stored encrypted (migration `2026_12_14_100000`). Changes waiting for approval are now encrypted too (they used to be plain JSON).
- Employees › **Work** (also linked from each name on Workforce today): today's shift and rooms, what the person recorded they are doing, their recurring duties for the next 14 days, and their tasks under Now and overdue / Coming up / Done and cancelled. Open tasks can be edited (name, priority, due time, checklist, notes), reassigned or cancelled; finished tasks keep what was recorded and can get a manager's note. Latest 20 recorded activities.
- Fixed: "Invite to sign in" crashed on its email check.
- Tests: `EmployeeWorkTest`, plus an invite test through the Employees screen.
- Duties can be deleted by management (tick several, or one row): `DutyAssignmentPolicy`; tasks already made are kept, hand-overs removed (client request, 2 Dec 2026). Test: `WorkforceDutiesTest`.
- Duties can be for **This day only** (frequency `once`, migration `2026_12_15_100000`); adding or changing a duty makes today's task at once (`DutyScheduler::generateForDuty`). Client request, 2 Dec 2026.
- One-day duties go to the named person even on an unscheduled day (with a note) and their task is made when the duty is saved, due that day (fix after Valencia's duty for 3 Dec did not show). The 05:00 duty run needs the scheduler (`php artisan schedule:work` on the laptop; the scheduler on Cloud).

## Standard list features and attendance periods (client request, 3 Dec 2026)

- **Attendance register**: Day, Week (Monday to Sunday) and Month buttons, Previous/Next, Today and a date picker; the day view adds each person's status and first/last clocking. CSV downloads for whichever period is shown. `AttendanceSummary::forPeriod` (the month view uses it too).
- **Sorting and search everywhere**: every list column showing a real, unencrypted database field (names, dates, numbers, statuses, and fields through a single "belongs to" link such as department) can be sorted, and text fields are searched from the list's search box (`App\Support\TableColumnDefaults`, registered in `AppServiceProvider`). Encrypted fields (phones, ID numbers, addresses, email recipients) are never sorted or searched.
- **Tick-box delete** ("Delete ticked", `App\Filament\Actions\BulkDelete`) on: sent emails, enquiries, guest requests and messages, lost property, reviews, price lists, room blocks (released ones), posts and pages (not published/system ones), maintenance schedules, checklist templates, cleaning estimates, departments, shifts, task types and activity types (only when not in use), leave requests (not approved), roster changes, public holidays, draft timetables, tasks (cancelled or never started), duties, amenities, FAQs, redirects, room types (existing). Management only; each ticked record is checked again and records that must be kept are skipped with a message.
- **Never deletable** (financial, legal or history records): invoices, receipts, payments, refunds, quotations, bookings, guests, users, employees, attendance, finished tasks, inspections, daily reports, stock, settings, channels. Switch off, cancel or anonymise instead.
- Tests: `ListScreensTest` (every admin list sorted by each column and searched; delete rules), `AttendanceSummaryTest` (day and week).

## Recurring duties and status in My tasks (WFM-21, client request 3 Dec 2026)

- **My tasks** (staff) now has **Today** (open tasks due today or overdue, or with no due time), **Coming up** and **Done** tabs, each with a count.
- A **My recurring duties** panel above the list shows each duty the worker holds (their own or handed over to them), how often it runs and the next days it falls on their working days. Tasks made from a duty are marked "Recurring duty".
- Opening My tasks or What I Am Doing makes today's tasks for that worker's duties at once (`DutyScheduler::generateForEmployee`), so the work is there even if the 05:00 run has not happened. It never makes a task twice or touches anyone else's duties.
- **Update status** (replaces "Can't continue"): Working on it, Paused, Blocked, Waiting for materials. A note is required for blocked or waiting, and management is alerted as before. Start and Done are unchanged.
- Tests: `WorkforceDutiesTest` (WFM-21).
- **Timetables start 2 Dec 2026** (client request 3 Dec; laptop): the seven published timetables and their roster lines were moved from 7 Dec to 2 Dec (logged). Attendance for 2 and 3 Dec was worked out again; today's Laundry task, wrongly left for management as "Valencia is off", was given back to her.
- **Fixed**: the daily duty run (and the on-opening run) crashed on the laptop when several duties had rooms (room types were loaded one at a time; Laravel refuses that outside production). Room types are now loaded with the duties. Test: "WFM-11 makes the day's tasks for several room duties at once".
- **Fixed**: a day worked out as "off duty" in the morning stayed off duty after a timetable or roster change made it a working day. The stale record is now dropped and the day is decided after the shift, as for any working day. Test: "ATT-03 drops a morning off duty once a timetable makes the day a working day".

## Editable timetables (WFM-22, client request 3 Dec 2026)

- Published timetables are no longer read-only. **Edit** changes working days, times, lunch, name, notes, how long it repeats or its end, and can move the start earlier. A **Changes apply from** date decides where the change starts: earlier days keep their roster lines; from that date new lines replace them (`WorkSchedules::revise`, shared pattern writing with `publish`). Past dates are allowed and attendance for those days is worked out again (corrected days kept). The employee is notified and the change is logged with before/after.
- Not allowed: changing the person or the type, starting later than before, editing a permanent timetable a later one replaced.
- Tests: `WorkforceScheduleTest` (WFM-22).

## Prices & room closures page (INV-09, client request 3 Dec 2026)

- Bookings › **Prices & room closures**: one plain page with two buttons, **Change a price** and **Close a room**, and two lists (each room type's standard price with its period prices, and the rooms closed now or later).
- **Price**: for a period (first to last night), or from today until changed (the standard price). A period price wins over any other price on those nights; other periods are shortened, split or removed around it. **Stop** removes a period price that has not started, or ends a running one last night. Bookings already made keep their price. `ChangeRoomTypePrice`.
- **Close**: a room from a first to a last night, with a reason (refused while bookings exist on those nights, as before). **Reopen** from a chosen night: earlier nights stay closed. `BlockRoom`, `ReopenRoom`. Closures from channels (iCal) are not shown here.
- Owner, manager and administrator only. Tests: `PricesAndClosuresTest`.

## One-tap status on recurring duties (WFM-23, client request 3 Dec 2026)

- In **My tasks › My recurring duties**, each duty shows today's task and its status with buttons: **Start**, **Finished** (the usual checklist/notes), **Already done** (**Room already clean** for room cleaning) and **Update status** (working on it, paused, blocked, waiting for materials). For a room the worker looks after, today's cleaning task for that room is used.
- **Already done** (`TaskManager::markAlreadyDone`, new `tasks.already_done` column, migration `2026_12_17_100000`): finishes the task without the checklist, with an optional note, logged; a room still goes to inspection.
- Managers: **Workforce today** has a "Today's tasks" column (each task and its status, "Found already done"); the employee Work page and the Tasks list mark tasks found already done.
- Tests: `WorkforceDutiesTest` (WFM-23).
- **Fix (3 Dec, client report)**: a room the worker looks after had no buttons until a checkout or stay-over made a cleaning task, so workers like Thato saw nothing to tap. Such rooms now show **Start cleaning** and **Room already clean** on days the duty falls on; either makes today's cleaning task for that room once (`DutyScheduler::roomTaskNow`, holder only) and records the status.

## Staff messages and staff dashboard (MSG-07, DASH-01, client request 3 Dec 2026)

- **Messages** (staff panel, and People › Staff messages in the admin panel): anyone with an active staff login can send a private message to anyone else with one — workers among themselves, with managers or reception. Conversations list with unread counts, "New message to" picker, conversation view refreshed every 5 seconds, Sent/Read marks. Text encrypted at rest (`staff_messages`, migration `2026_12_18_100000`); only the sender and recipient can read it — no role, management included, can read others' messages; nothing is edited or deleted from the app. The recipient gets an email "New message from …" without the text, once until they read (off-duty rule of StaffAlert applies). Sending is logged without the text. `StaffMessages`, `StaffMessagePolicy`.
- **Staff dashboard**: the default welcome / Sign out card is replaced by **My day** (`App\Filament\Staff\Widgets\MyDay`): today's shift, clock-in, what they are doing, tasks today, unread messages, and big links to the screens they can open. Sign out stays in the menu under the person's name.
- Tests: `StaffMessagesTest`.
- **Fix (3 Dec)**: the admin copy of Messages used the address `/admin/messages`, which the guest message log already uses, so `/admin` failed to open ("Route [filament.admin.pages.messages] not defined"). It is now **People › Staff messages** at `/admin/staff-messages`. New test in `PanelAccessTest` opens both dashboards with their menus and checks every page has an address.
- **Attachments (3 Dec, client request)**: a message can carry up to 5 attachments, **PDF files and pictures only** (JPG, PNG, WebP, GIF), 10 MB each, with or without text. The type is checked from the file's content, in the screen and again in `StaffMessages::send`; anything else (Word, Excel, programs) is refused. Files are kept in private storage (media library, collection `attachments`) and opened only through `/messages/{message}/attachments/{media}` (`StaffMessageAttachmentController`): the sender and the recipient only, management included in "nobody else"; PDFs open sandboxed. Pictures show in the conversation, PDFs as a link with name and size.

## International phone numbers and WhatsApp links (PHONE-01, client request 3 Dec 2026)

- Library: **giggsey/libphonenumber-for-php-lite** (PHP port of Google's libphonenumber), added at the client's request. `App\Support\PhoneNumbers` reads, checks and formats numbers: E.164 (`+27821234567`) for storage, `wa.me/27821234567` for links, flags and calling codes for the country list.
- Reusable field `App\Filament\Forms\PhoneInput::make('phone', …)`: a searchable country list (🇿🇦 South Africa (+27) first; search by name or "+263") fused with the number box. It drops the leading 0, strips spaces, brackets and hyphens, never repeats the country code, switches the country when a number is typed with its code ("+263…", "00263…", "263…"), checks the number for the chosen country ("This is not a valid Zimbabwe (+263) number. Example: 071 234 5678."), and shows the WhatsApp link with **Copy link** and **Open WhatsApp** as the number is typed. Optional ready-to-send message.
- Used in: WhatsApp price lists, invoice and quotation WhatsApp windows (their messages unchanged), guests, bookings, quotations (customer and "Book this quotation"), service bookings, company phone, employees (phone, next of kin), My profile, user accounts.
- Stored data: new and changed numbers are saved in E.164. A number already on file is left exactly as stored until someone changes it (also when it does not check out), so nothing is rewritten and no staff profile change is flagged for approval. `Guest::normalisePhone` (used by lookups, bookings and the portal) uses libphonenumber for valid numbers and keeps the earlier digits-only form for anything else, so lookup hashes of numbers already on file still match.
- `CreatePriceList::clickToChatUrl`, `InvoiceDelivery`/`QuotationDelivery::whatsAppUrl` and the website WhatsApp button build links through `PhoneNumbers::whatsAppUrl`.
- Tests: `WhatsAppLinksTest` (PHONE-01): the five example numbers, cleaning, duplicate codes, detection, invalid numbers, country list, the price-list form (country choice, detection, error message, link shown) and guest edits (number kept / changed number stored in E.164).
- **Clickable links (PHONE-02, client request 3 Dec)**: the link in a WhatsApp price-list, quotation or invoice message now sits on its own line, so WhatsApp always shows it as one tappable link. An https site writes every link with https (`URL::forceScheme` in `AppServiceProvider`, also behind Cloud's proxy). Links made on the laptop copy (`baseline-lodge.test`) cannot be tapped or opened by guests, because WhatsApp only links real internet addresses; staff now see a red warning there in the WhatsApp windows and on WhatsApp price lists (`GuestLinks`). Send guest links from the online site. Tests: `WhatsAppLinksTest` (PHONE-02).
- **Fix (3 Dec, client report): "Please choose how you would like to pay" on a price-list booking.** With no bank details saved (PEND-04), the only choice, bank transfer, showed ticked but greyed out, and a browser never sends a greyed-out choice. The booking form now ticks only a choice that can be used. When none can (price-list booking without bank details) it says so above the choices and turns off the button, instead of failing after the guest fills everything in. Bank details are entered in Settings (`payments.bank_*`). Tests: `PriceListTest` (WA-02).

## Email Centre step 1: receive and read (MAIL-01, client specification 3 Dec 2026)

- **Package:** `directorytree/imapengine` (approved; pure PHP IMAP, brings `zbateson/mail-mime-parser`). HTML is cleaned with `symfony/html-sanitizer`, already installed through Filament.
- **Tables** (`2026_12_19_100000_create_email_centre_tables`, new tables only): `mailboxes`, `mailbox_user`, `mail_folders`, `mail_conversations` (with a `channel` column for WhatsApp later), `mail_messages`, `mail_attachments`, `mail_sync_runs`.
- **Sync** (`MailboxSync`, `mail:sync`, every 2 minutes, `withoutOverlapping`, `onOneServer`): folders found by special-use flags or usual names (`FolderDiscovery`), first check imports `import_days` (30), then only new UIDs; UIDVALIDITY reset, Message-ID de-duplication (and a stable id for mail without one), per-folder locks, backoff 2^n minutes up to 60, each run in `mail_sync_runs`. The raw message is downloaded once and stored encrypted; attachment files are extracted and scanned only when first opened (`AttachmentFiles`).
- **Threading and guests** (`MessageStore`): In-Reply-To and References, also out of order; a conversation is linked to a guest only when exactly one guest has the sender's email hash.
- **Reading** (`EmailCentre` page, Front desk menu, unread badge): folders, conversations (unread bold, 25 a page), the open conversation, one panel at a time on a phone, refreshes every 30 s, Check now, search. HTML through `MailCentreController::body` (cleaned, CSP sandbox, no scripts, internet pictures only after Show images, cid pictures embedded); attachments through `MailCentreController::attachment` (scanned, PDFs/pictures inline, everything else downloads, opening logged).
- **Mailbox settings** (`MailboxResource`, Settings menu, Administrator only): address, display name, IMAP/SMTP host, port and security, username, password (encrypted, never shown, empty keeps it, never in the activity log), on/off, import days, save-sent-copy, who may open it, Test connection (IMAP and SMTP sign-in, nothing sent, password masked in errors), Choose folders, Recent checks.
- **Permissions** (`MailboxAccess` and policies): Owner and Manager all mailboxes; Receptionist or Administrator only mailboxes they are given; housekeeping, maintenance, inspectors, kitchen and content editors never.
- **Laptop:** the Gmail test mailbox (emaildethings@gmail.com) is set up from the SMTP details in `.env` and switched on; Test connection works for IMAP and SMTP; the first check imported 50 Inbox and 10 Sent messages. Cloud has no mailbox yet (needs its own settings entry and the scheduler, see the final report).
- **Tests:** `MailSyncTest` (15) and `EmailCentrePageTest` (21) on an in-memory fake mail server (`MAIL_CENTRE_FAKE_SERVERS=true` in `phpunit.xml`).

## Email Centre step 2: write and reply (MAIL-02, client specification 3 Dec 2026)

- **Writing** (`EmailCentre` page, "New email" and Reply / Reply all / Forward on every message): To, Cc, Bcc, subject, editor with simple formatting, email templates, attachments (10 MB a file, 20 MB together), forwarding the original's attachments, Save draft. Replies quote the original and are threaded with In-Reply-To and References. The mailbox signature (Mailbox settings) is added at the start.
- **Sending** (`SendEmail`): only from a mailbox the user may open and that is switched on; addresses checked (at most 50); HTML cleaned; sent through the mailbox's own SMTP (`MailTransports`); kept in the conversation in Sent at once (with who sent it and the Bcc list); logged in Emails (`SentEmail`, kind "Email Centre") and the activity log; the uploaded files and the draft are removed. Gmail keeps its own copy; other servers get one through IMAP APPEND when "save a copy" is on. When Gmail's copy arrives it is matched by Message-ID, not saved twice.
- **Test safety:** `MAIL_CENTRE_ALLOWED_RECIPIENTS` (laptop: emaildethings@gmail.com) refuses any other address and says so; leave it empty on the live site.
- **Drafts** (`mail_drafts`, encrypted): kept in the app for the person who wrote them, listed at the top of Drafts, opened again to finish or deleted.
- **Email templates:** `MessageChannel::Email`; managers add them with "New email template" in Message wording (placeholders guest_first_name, guest_name, staff_name, booking_reference) and may delete them; automation wordings stay fixed. The SMS/WhatsApp spend summary ignores email.
- **Archive, Delete, Move to Inbox / Not spam, Mark unread, Star** (`MailboxChanges`): shown at once; the server is updated at the start of the next check (every 2 minutes or Check now) and a failed change waits for the next one. Delete moves to Trash, Archive takes mail out of the Inbox (Gmail: All Mail). Nothing is deleted for good.
- **Laptop:** the Administrator account has been given the test mailbox. One real email was sent from emaildethings@gmail.com to itself and matched to Gmail's Sent copy.
- **Tests:** `EmailWritingTest` (11).

## Email Centre step 3: guest panel and actions (MAIL-03, client specification 3 Dec 2026)

- **Guest panel** above an open conversation (`ConversationLinks`): the linked guest (link to their page) or the sender's name and address; the linked booking; the guest's bookings, quotations and invoices with links (each shown only to roles that may see them).
- **Actions:** Link to a guest (name, or the full email address because addresses are encrypted), New guest from this email (if exactly one guest already has the address, that guest is linked instead), Link to a booking (the guest's bookings, or search by reference), remove links. New booking and New quotation open the usual forms with the guest's name and address from the email (`StartsFromEmail`, `?email_conversation=`) and link the new booking or quotation to the conversation. Only for conversations the user may open.
- **Sending documents:** Reply / Forward offer "Attach documents (PDF)" with the guest's invoices and quotations (`DocumentPdf`), each checked against the user's permission. Not kept in drafts.
- **Table change:** nullable `mail_conversations.quotation_id`.
- **Tests:** `GuestPanelTest` (6).

## Email Centre step 4: teamwork (MAIL-04, client specification 3 Dec 2026)

- **Who handles it:** Give to… (only people who may open the mailbox), Take it; shown in the list; search "Handled by: Me / Nobody yet".
- **Status:** Open (no status), Waiting for guest, Done; search by status. A new email from the guest opens a conversation again.
- **Internal notes** (`mail_notes`, encrypted): for staff only, never emailed; shown with the conversation's history (activity log: links, moves, status, sent emails, tasks).
- **Tasks from an email:** Make a task (type, title, due, notes) through `TaskManager::create` with source `email` and `tasks.mail_conversation_id`; the usual task permissions apply; listed under the conversation.
- **"Someone else is writing a reply":** opening Reply marks the user as writing for 90 seconds, kept alive by the page's 30-second refresh while the window is open, cleared on sending (`Teamwork`, cache). Other users see a warning on the conversation.
- **No notifications** to the person given a conversation yet: the admin panel has no in-app notifications switched on.
- **Table changes:** nullable `mail_conversations.assigned_to`, `status`, `status_changed_at`; new `mail_notes`; nullable `tasks.mail_conversation_id`.
- **Tests:** `TeamworkTest` (5).

## Email Centre step 5: instant delivery (MAIL-05, client specification 3 Dec 2026)

- **Package:** `laravel/reverb` (approved). No npm packages were needed: Filament's panels already include an Echo client, switched on through `config/filament.php` only when `BROADCAST_CONNECTION=reverb`. The broadcasting installer's `resources/js/echo.js` and its import in the public site's `app.js` were removed again.
- **`php artisan mail:listen [--mailbox=ID] [--max-time=SECONDS]`** (`MailListener`): one long process per mailbox. Checks the Inbox once on start, then waits with IMAP IDLE (renewed every 60 s, connection renewed every 25 min) and checks the Inbox the moment the server announces mail. Lost connections are retried after 10, 20, 40 … seconds, at most 5 minutes. A server without IDLE is left to the 2-minute scheduled check, which always stays on as the safety net. Per-folder locks stop it and the scheduler saving the same mail twice.
- **Live refresh:** after a check saves new mail, `AnnounceNewMail` broadcasts `MailboxUpdated` (mailbox ID and count only) on `private-mail-centre.mailbox.{id}`; only people who may open the mailbox can join (`routes/channels.php`). The Email Centre page refreshes on it. If Reverb is off or down, nothing breaks: pages still refresh every 30 seconds.
- **Laptop:** Reverb keys added to `.env`; `BROADCAST_CONNECTION` stays `log` until Reverb runs. To try it: set `BROADCAST_CONNECTION=reverb`, then run `php artisan reverb:start` and `php artisan mail:listen` in two terminals. A 30-second real run of `mail:listen` against the Gmail test mailbox connected, checked the Inbox and waited with IDLE.
- **Cloud (client approved, 3 Dec 2026):** task scheduler switched on for the App instance (Flex 512 MiB), Reverb cluster `lodge-reverb` (100 connections) with WebSocket app `baseline-production` attached, `BROADCAST_CONNECTION=reverb` set, and background process `php artisan mail:listen` added. They take effect on the next deploy. `mail:listen` now waits (checking every minute) when no mailbox is switched on, instead of exiting, so the Cloud process does not restart over and over before a mailbox is set up.
- **Tests:** `InstantDeliveryTest` (9).

## Email Centre step 6: AI assistant, off by default (MAIL-06, client specification 3 Dec 2026)

- **No package added.** `AnthropicAssistant` calls Claude's Messages API with Laravel's HTTP client (key in the `x-api-key` header, never logged; no tools, so the model can only return text). `FakeAssistant` gives canned replies in tests (`AI_DRIVER=fake`); `NullAssistant` when off.
- **Settings → AI assistant** (Administrator only): on/off switch, API key (stored encrypted, never shown, kept out of the settings history; "Remove API key"), model for summaries/sorting/details (default Claude Haiku 5.5) and for drafts/wording (default Claude Sonnet 5.5), monthly spending limit in US cents, "sort new emails as they arrive". Shows this month's spend and the POPIA note. The `ai` settings are hidden from System settings. The assistant only works with the switch on, a key and a limit.
- **Email Centre buttons** (`MailAssistant`): Summarise; Sort (enquiry / booking change / payment / complaint / other, urgent, suggested template; staff can change the label and urgency; badges in the list); Pick out details (dates, guests, room wishes, booking reference, invoice number; "New booking/quotation with these details" pre-fills the form for staff to check); Draft a reply (opens in the normal reply editor above the signature and quoted email; staff edit and press Send); Improve wording (button above the editor; formatting is not kept).
- **Facts from the app:** a draft gets the guesthouse details from Settings ("not set" where empty), the guest's bookings, and availability and prices from `AvailabilityService` for the dates picked out; never bank details. The AI is told to write [please check: …] for anything missing.
- **Safety:** email text goes in a marked `<email_data>` section that the AI is told never to obey; the last 10 messages, quoted text and attachments left out, numbers of 9+ digits removed (ID, card, bank, also phone numbers). Replies are checked (JSON validated, unknown labels/templates dropped, draft text escaped) before use. Only people who may open the mailbox can use it.
- **Cost:** every call is recorded in `ai_calls` (feature, model, tokens, cost in millionths of a US dollar, no email text). `SpendGuard` refuses a call that could pass the monthly limit (worst case worked out first) and emails the owner once a month at 80%.
- **Not done:** suggesting a template is part of Sort rather than its own button; Improve wording returns plain paragraphs.
- **Tests:** `AiAssistantTest` (14).
- **Later the same day (client request):** "Draft a reply" now picks out the dates and booking reference itself first (one cheap extra call), so one click is enough. The draft gets the rooms free for those dates with prices and a link to the website's availability page for those dates (made clickable; other addresses stay plain text), or is told nothing is free. A booking reference the guest mentions is used only if it is the sender's own booking. Tests: `AiAssistantTest` now 16; full suite 765.

## Email Centre: less clutter (owner request, 3 Dec 2026)

- On wide screens the main menu on the left is hidden on the Email Centre only (body class `lodge-focus-page`, rule in the panel theme); a menu button in the page's title bar shows it over the page (Esc hides it). The page uses the full screen width and a compact title bar instead of Filament's large heading.
- Title bar: mailbox, last-checked time, Check now and Search as icon buttons, New email. Folders, list and conversation keep their places; on a phone it is still one panel at a time.
- List items: sender, subject, snippet, and only Urgent, status and the handler's initials (guest and label badges removed from the list; the label shows in the conversation).
- Conversation: subject with Archive, Delete, Mark unread as icons and the rest (Give to, Add note, Make a task, link guest/booking, new guest) under "More"; handler and status on one line; guest on one line with bookings, quotations and invoices folded away and New booking/quotation under "New…"; AI shows "Draft a reply" and "AI tools", results only once there are some; older messages fold to one line (click to open), the latest is open with Reply, Reply all, Forward; tasks and history folded at the end.
- **Tick boxes (owner request, 3 Dec 2026):** each conversation in the list has a tick box, and a box at the top ticks the whole page. With anything ticked, a bar offers Archive (Inbox, Starred), Move to Inbox / Not spam (Archive, Trash, Spam), Delete to Trash (not in Trash), Mark read, Mark unread and Untick all. Only conversations in the open mailbox that the user may change are touched (`EmailCentre::moveSelected`, `markSelected`); changes reach the mail server at the next check, as for one conversation.

## Smart TV, Step 0: audit and plan (TV-xx, owner brief 3 Dec 2026)

- **Done:** audit of rooms/bookings, requests, tasks, meals, money, messages, checkout, reviews, portal QR, leisure, settings and real-time; "TV integration map" in `ARCHITECTURE.md`; requirements TV-01 … TV-22 in `FINAL_SPECIFICATION.md` §19B; traceability row; PEND-17 (later items) and PEND-18 (open decisions).
- **Toolchain on this laptop:** no Java, Android SDK, ADB or Android Studio yet (owner installing). 359 GB free, 16 GB RAM.
- **Main findings:** the stay for a room is already resolved live (`PortalAccess::activeStayForRoom`), so greetings follow check-in, room moves and checkout without hooks; guest requests and meal orders take the room from the booking's first room and have no source, device or idempotency key; menu items are not linked to stock; guests have no title field; guest chat is per booking; guest checkout has no row lock or open-order rule; there is no API routing or Sanctum.
- **Decisions:** the owner accepted all recommendations on 3 Dec 2026 (FINAL_SPECIFICATION §19B, "Decisions"). No code, migrations or dependencies were added in Step 0.
- **Next:** Step 1 (devices, pairing, welcome screen).

## Smart TV, Step 1: devices, pairing and welcome data, Laravel side (TV-01 … TV-06, 3 Dec 2026)

- **Database** (`2026_12_20_100000_create_smart_tv_tables`, new tables and one nullable column only): `guests.title`; `tv_devices` (room, make/model/Android/API/app version/firmware, install type, HDMI input, serial and asset numbers, operating mode, reported capabilities, notes, hashed token, issued/revoked/disabled/last-seen times); `tv_pairing_codes` (hashed code and secret, device info, attempts, expiry, encrypted one-time token hand-over).
- **Pairing (TV-02):** the TV asks for a 6-character code (no 0/O/1/I/L, valid 10 minutes); staff type it in Smart TV → Devices → Pair a TV and choose the room; the TV collects its token once with a secret only it holds. Codes and tokens are stored hashed; 5 wrong tries spend a code; staff get 5 wrong codes a minute.
- **Device API (TV-03)** at `/api/tv/v1`: `POST /pairing`, `POST /pairing/status`, `GET /home`, `POST /heartbeat`. Bearer device token; revoked → 401 `unpaired`, disabled → 403, plain http refused in production. Rate limits per address and per token. A TV only ever sees its own room's stay.
- **Welcome data (TV-05):** lodge name and logo, room, greeting by the chosen style (title and surname, first name, or no name), tiles in the chosen order (stay-only tiles hidden in an empty room), background photos, server time in Africa/Johannesburg, and a `stay_key` that changes when the stay changes. Worked out live each call, so check-in, room moves and checkout show at the next poll.
- **Admin:** Smart TV group with Devices (status Online/Offline/Disabled/Unpaired, details the TV reports, disable/enable, revoke token, unpair) and TV settings (greeting, tiles, background photos, poll interval 15–60 s). Guests have an optional title. Every pairing and change is in the activity log; tokens never are.
- **Heartbeat (TV-06):** the TV reports versions and capability flags (home app, device owner, lock task, overlay, Play services, installed video apps); only known technical values are kept.
- **Tests:** `tests/Feature/SmartTv/TvDevicesTest.php`, 13 tests; full suite 780 passed. Devices and TV settings pages checked in the browser.
- **Not done / limits:** the Android app is not started (no Java, Android SDK or Android Studio on this laptop yet), so nothing has run on a real TV. Background photos go to the local public disk, which Laravel Cloud does not keep between deploys: they need object storage before use on Cloud. Wi-Fi details, reception number and maintenance PIN are still PENDING (PEND-18).

## Smart TV, Step 1: Android app, first version (TV-01 … TV-04, TV-06, TV-22, 4 Dec 2026)

- **Repo:** `C:\Projects\lodge-nyala-tv` (local git only, commits c26ac41, 5fe6141, 001804d). Kotlin 2.5, Compose for TV (tv-material 1.1), AGP 9.5, Gradle 9.9 wrapper, compile SDK 37.2, target 36. Owner-approved extra libraries: kotlinx.serialization + Retrofit converter; test-only JUnit 4, coroutines-test, OkHttp MockWebServer.
- **Real box (TV-01), read over ADB:** MECOOL KM7 Plus reports itself as SkyworthDigital "4K Google TV Box", **Android 14 / API 34**, **32-bit only (armeabi-v7a)**, 2 GB RAM, 1920×1080, Google Play Services, YouTube for Android TV (`com.google.android.youtube.tv`) and Google TV launcher installed. minSdk kept at 26 (Android 8) so older boxes and built-in TVs can run it; one universal APK (arm64-v8a + armeabi-v7a).
- **App:** pairing screen with the code (asks every 5 s, new code when expired); token encrypted with an Android Keystore AES key, stored in DataStore; welcome screen (lodge name, clock in Africa/Johannesburg, greeting, room, tiles; first tile focused for the remote); refresh at the server poll interval; heartbeat every 5 minutes (versions, Play services, YouTube installed); revoked → back to pairing; disabled → "contact reception"; network trouble keeps the screen with "Reconnecting…". Talks to the Cloud site (https); the server is a build setting. Tiles do not open anything yet (later steps).
- **Tested on the real KM7 Plus (4 Dec):** install over network ADB, pairing through the Cloud admin, welcome screen for "Family Luxury Room #1", token kept after the app restarts, D-pad focus. **Not tested yet:** revoke/disable from the admin on the TV, network loss, Back/Home behaviour, Xiaomi TV Box S, built-in TVs. **No emulator used.**
- **Tests:** 14 unit tests (repository with a fake server, controller with virtual time), all passing.

## Smart TV, Step 2: launcher modes, entertainment and maintenance (TV-07, TV-08, TV-09, 4 Dec 2026)

- **Laravel:** TV settings gain the Entertainment apps (YouTube for Android TV until an admin changes it, in order), rooms without Entertainment, and a maintenance PIN (4–8 digits) that only the Administrator or Owner can set; it is stored hashed and kept out of the settings history. The home payload carries `apps` and `maintenance_pin_set`; the Entertainment tile is hidden in switched-off rooms. `POST /api/tv/v1/maintenance` checks a PIN: 5 wrong per TV lock it for 15 minutes; openings and wrong PINs are in the activity log. The device page lists the approved apps a TV has installed.
- **Android:** the TV reports what it allows (Home role available, is Home, Device Owner, lock task, overlay, Play services, approved apps installed). Modes from the admin: Compatibility (Home entry off), Launcher (Home entry on), Managed (plus lock task and persistent Home when Device Owner). Entertainment opens the one installed app directly or lists several; hidden when none is installed. Hold OK on the lodge name → PIN pad → maintenance screen (mode, capabilities, Android settings, release Managed mode). Back on the home screen leaves the app only in Compatibility mode.
- **Install guide:** `docs/smart-tv/INSTALL.md` (ADB, pairing, modes with recovery, maintenance, entertainment, HDMI-CEC); each step marked tried or untested.
- **Tried on the real KM7 Plus:** new build installs and runs; Back from YouTube returns to our screen; tile focus no longer clipped. After the Cloud deploy (4 Dec): the Entertainment tile shows and opens YouTube; holding OK on the lodge name opens the PIN pad and a wrong PIN is refused ("4 tries left"). From YouTube's signed-out *Get started* screen Back takes three presses, and in Compatibility mode a further Back reaches the Google TV home with all apps, so guest rooms need Launcher or Managed mode. Correct PIN opened the maintenance screen. **Launcher mode tried (4 Dec):** Back now stays in our app; Google TV keeps its own home for the Home button, and switching it off made a hidden Google recovery screen take over (stuck from YouTube), so the Google TV home was switched back on. Full hold needs Managed mode (reset box, no Google account). **Untested:** Launcher and Managed mode (need ADB changes to the box, Managed needs a reset box with no Google account), HDMI-CEC, the Xiaomi box.
- **Limit:** entertainment apps are in one order for all rooms (per room only on/off), not a separate order per room.
- **Tests:** Laravel `tests/Feature/SmartTv/TvLauncherTest.php` (6), full suite 817 passed. Android 16 unit tests passed.

## Multi-platform: audit and staff API foundations (MP-01, owner brief 4 Dec 2026)

- **Audit:** `ARCHITECTURE.md` › Multi-platform audit and plan (what fits, ten gaps, order of work). New project rule: rules in Actions/Services and policies, versioned APIs when a non-web client needs a feature.
- **Done (step 1):** `laravel/sanctum` 4.5 (MIT, owner approved). `/api/staff/v1`: `POST /sign-in` (email, password, `code` or `recovery_code`, `device{platform, name, app_version, os_version, push_token}`), `GET /me`, `POST /sign-out`, `GET /devices`, `PATCH /devices/current`, `DELETE /devices/{id}` (own devices only). New tables `personal_access_tokens`, `staff_devices`. Admin: People → **Staff devices** (Administrator, Owner) with Sign out.
- **Tests:** `tests/Feature/StaffApi/StaffSignInTest.php` (8); full suite 849 passed.
- **Step 2 done (MP-02):** `/api/staff/v1` `GET /tasks?list=today|upcoming|done`, `GET /tasks/{id}`, `POST /tasks/{id}/start|progress|already-done|complete` (complete takes `ticked[]`, `problems[]`, `notes`, up to 3 `photos[]`, `cost_cents`, `supplier`); `GET /messages`, `GET /messages/people`, `GET|POST /messages/{person}` (text and attachments, 30 sends a minute); `GET /my-day`; `GET /alerts`. The staff My tasks page, home card and Messages page now use the same services (`MyTasks`, `MyDay`, `StaffMessages::roleLabel`). Tests: `tests/Feature/StaffApi/StaffWorkTest.php` (5); full suite 854 passed.
- **Step 3 done (MP-03):** apps sign in to their private Reverb channel at `/api/staff/v1/broadcasting/auth` and get `staff.updated` `{kind, id}` signals for their tasks (old and new assignee) and staff messages, from any change (web, API, jobs). Tests: `tests/Feature/StaffApi/StaffRealtimeTest.php` (4); full suite 858 passed. On Cloud this needs the Reverb cluster and `BROADCAST_CONNECTION=reverb` (already planned for the Email Centre).
- **Step 4 done (MP-04):** staff alerts and the daily report now also go to the person's signed-in apps that registered a push token (at sign-in or `PATCH /devices/current`), through one combined `PushNotifier`; rejected tokens are forgotten. Phone push is on a log driver: nothing is sent until a live provider (FCM) is approved (PEND-19). Tests: `tests/Feature/StaffApi/StaffAppPushTest.php` (3); full suite 861 passed.
- **Step 5 done (MP-05):** `Idempotency-Key` on any staff write (done once, replayed on retry); `?since=` delta lists for tasks and conversations with `next_since`, removals for tasks that left a person's list, 410 `full_sync_needed` past 30 days; `If-Match` with the task `version` gives 409 `conflict` and the current copy. New tables `api_idempotency_keys`, `staff_sync_removals` (pruned daily). Also fixed: the task list now loads assets with rooms, so a list with several tasks no longer fails. Tests: `tests/Feature/StaffApi/StaffSyncTest.php` (10); full suite 871 passed.
- **Plan complete:** all five multi-platform steps are done. The phone and desktop apps themselves are not built yet.
- **PEND-19 approved (5 Dec 2026):** Firebase Cloud Messaging driver built (`FcmAppPushSender`, no new package), used once a service-account key is set; `app:production-check` shows web and app push separately. Firebase key files are git-ignored. Tests: `tests/Feature/StaffApi/StaffAppFcmTest.php` (6); full suite 877 passed. Owner still to create the Firebase project and key.
- **Step 6 done (MP-06, 5 Dec 2026):** first version of the **Android staff app** in `C:\Projects\lodge-nyala-staff` (native Kotlin, Compose with Material 3 — owner approved the library, Apache 2.0). Sign-in with the web login and two-step code, Today card and alerts while open (refreshed every 30 s), own tasks with start, pause and finish (checklist, problems, notes), staff messages. Talks to Cloud (`staffServerUrl` in `gradle.properties`). Install from `app/build/outputs/apk/debug/app-debug.apk` (allow installs from unknown sources). Not yet: task photos (on the website for now), push while closed (needs the Firebase project and key, PEND-19), working offline. Tests: Android 10 unit tests passed. Not yet tried on a real phone with a real staff login.
- **MP-07 (6 Dec 2026):** the app now follows each person's access. `/my-day` lists the `/staff` panel screens the person may open (each screen's own check, `StaffAppFeatures`); the app shows Tasks and Chats only when allowed and puts the rest under **More**, which opens the staff site for now. A new role shows in the app within 30 s. Read messages show two ticks. Next (owner request 6 Dec 2026): native app screens for What I Am Doing, My shifts, My attendance, My leave, My details and Stock, so the app matches the staff site. Tests: `StaffWorkTest` MP-07; Android 24 unit tests passed.
- **MP-08 (6 Dec 2026):** staff screens can now be drawn by the app from a description sent by the server (figures, lists, notices, buttons with forms), so new staff features appear natively with no app update. Every staff screen is now native in the app: What I Am Doing, My shifts, My attendance, My leave, My details, Stock, Inspections and Kitchen, each through the same services as the web (start-from-task moved into `WorkActivities`, the task and room lists into `WorkdayOverview`). Only the profile photo is still changed on the website.
- **Note:** `composer require` reported 28 security advisories in 14 already-installed packages (not from Sanctum); `composer audit` lists them. Not changed.

## Smart TV: holding the screen on the KM7 Plus, verified modes, offline screen (TV-07, TV-20, owner brief 4 Dec 2026)

- **Survey (read-only, ADB):** Google TV, Android 14. Two users (the Google sign-in added a TV profile user) and one Google account, so Device Owner is refused; nothing was changed. Our app already holds the Home role, but Android opens the Google TV home anyway: built-in Home entries declare a higher priority (Google TV home 2, Google recovery screen 1) and an installed app is capped at 0. No vendor auto-start tool. Network ADB returns after restarts. Details and the priority table: `docs/smart-tv/INSTALL.md` › *Why Android picks another Home app*.
- **Start-up:** the app asks to open after start-up and after an update (`StartUpReceiver`), but Android 14 blocks it unless the app is Home, Device Owner or may draw over other apps, and this firmware resets the overlay permission at every start. Overlay route ruled out.
- **Fixed on the KM7 Plus (owner approved, 4 Dec 2026):** switching off single Home entries was refused by the box (release build). With the owner's approval both Google apps were switched off for user 0 (`pm disable-user --user 0` on `launcherx` and `setupwraith`; rollback `pm enable --user 0`; nothing uninstalled). Home now resolves to our app. Owner checked: the Home button stays on our screen, a restart and a full power cycle (plug pulled) both open Lodge@Nyala, and the Wi-Fi rejoins by itself (it asked once, straight after the change). More apps: the maintenance screen (PIN) now has **Open the Play Store** (shown only when the box has it; in Managed mode it leaves lock task like the settings button), or ADB `market://details?id=…`, see INSTALL.md. An app update brought our screen straight back.
- **Admin:** device page and list show the selected mode with **Working** only when the TV's heartbeat proves it (Launcher: Home resolves to our app; Managed: Device Owner with lock task), otherwise **Selected, not active on the TV** or *Not reported by the TV yet*; *Running as* shows the proven mode (`TvDevice::verifiedMode`, `modeCheckLabel`).
- **Offline (TV-20):** if the TV cannot reach the lodge and has no home screen yet (e.g. after a restart without internet), it shows "Guest services are offline just now" with the lodge name, the approved apps it has and a Network settings button, and keeps retrying. Only the lodge name, app list and mode are kept on the TV (`OfflineCopy`, DataStore); nothing about the guest. The reception number is still PENDING (PEND-18), so the screen says "contact reception" without one.
- **Privacy at checkout:** Android does not let a normal app sign guests out of other apps; only a Device Owner can clear another app's data. Until Managed mode, staff do the manual check (TV-17). Written in the install guide.
- **Not built (conflicts with TV-07):** no accessibility-service launcher, no root. Netflix and DStv stay off the approved list (no commercial licence) unless the owner decides otherwise.
- **Tests:** TvDevicesTest +1 (TV-07 mode check through heartbeats); Android `TvControllerTest` +1 (TV-20 offline copy after a restart, no guest data). Full suite 841 passed; Android 29 unit tests passed. New APK installed on the KM7 Plus.

## Smart TV: News & Events tile, Entertainment chooser (TV-19, TV-08, owner requests 4 Dec 2026)

- **News & Events:** new tile (`TvTile::News`) showing the posts from the website's News & Events page: published, not scheduled for later, not DEMO (the TV has no DEMO label), newest first, up to 20. `GET /api/tv/v1/news` (device token, no stay needed) gives each post's type, title, summary, date (or the event's time and place, Africa/Johannesburg), cover photo URL and the text, turned from the website's rich text into headings, paragraphs and bullets (cleaned with the website's own sanitiser; links, images, scripts and tables are left out). The tile hides itself while there are no posts. Editors keep using Website → News & events; nothing extra to do for the TV.
- **If the tile does not appear on Cloud:** a home-screen tile list saved before 4 Dec does not include News. Add it under Smart TV → TV settings → Home screen tiles.
- **Android:** News & Events screen with cards (cover photo or the tile colour and a newspaper icon, type, date, title); choosing one opens the article (title, date and place, summary, text, photo); every part of the article can take focus so the remote scrolls through it; Back returns to the card it came from. Refreshes every 5 minutes.
- **Entertainment** now always opens the app chooser, even with one app installed, so guests see every app the lodge offers. Spotify shows only when it is in Cloud's Entertainment list (a list saved before 4 Dec has only YouTube).
- **Tests:** `tests/Feature/SmartTv/TvNewsTest.php` (4); full suite 840 passed. Android 28 unit tests passed. APK installed on the KM7 Plus; News not yet seen on the TV.

## Smart TV: My Stay (TV-13, owner request 4 Dec 2026)

- **Owner request:** after Wi-Fi (working on the TV), build My Stay next.
- **API** (`/api/tv/v1`, device token, checked-in stay only, 409 otherwise): `GET /stay` gives arrival, departure, check-out time, nights and nights left (Africa/Johannesburg), the bill line by line from the booking's invoices (not voided; VAT and credits shown), succeeded payments, total, still to pay, whether a payment is still being checked, and a QR code. `POST /stay` (idempotency key + stay key) takes `email_statement`, `extend` (1 to 7 nights) or `late_checkout`.
- **Paying:** the TV never takes money and holds no payment link. "Pay on your phone" shows the room's existing portal QR code (it names the room only); the guest signs in with the code sent to their phone and pays from Bill → Pay now, as on the portal. The code disappears once nothing is owed.
- **Email my statement:** sends the current invoice (PDF) to the email on the booking through the existing invoice email, with a line saying it was asked for on the TV; the TV never shows or takes an email address. The same press repeated is answered as sent; a new press within 10 minutes is refused, so the guest cannot flood the mailbox.
- **More nights / late checkout:** become guest requests from the TV ("Would like to stay 2 more nights (please confirm with the guest)"), shown on the reception screens; the booking is not changed. Nothing is extended automatically.
- **Android** (`lodge-nyala-tv`): My Stay tile → three figures at the top (nights left, check-out, still to pay), the bill (each line reachable with the remote, so a long bill scrolls), the pay code, and buttons: Email my statement, Stay longer (choose 1 to 7 nights, then Ask reception), Ask for a late checkout. The answer appears only after the server has it; a retry after a network problem reuses its key.
- **Tests:** `tests/Feature/SmartTv/TvStayTest.php` (5); full suite 836 passed. Android 27 unit tests passed (1 new). Deployed 4 Dec 2026 and **seen on the KM7 Plus** with a real checked-in booking (paid in full, so no pay code). First look cut off the three figures; they now run across the full width. Email my statement, Stay longer and late checkout not yet pressed on the TV.

## Smart TV: Wi-Fi and Lodge Info screens (TV-19, owner request 4 Dec 2026)

- **Owner request:** build Wi-Fi and Lodge Info before Order Food. The lodge has several guest networks, all starting "Nyala", with one shared password (not in git).
- **Admin:** Smart TV → TV settings → **Guest Wi-Fi**: network names (one tag each) and a new password (leave empty to keep the current one). They are the same settings the guest portal shows (`portal.wifi_name`, now a comma-separated list, and `portal.wifi_password`), so the TV and the phone agree. The password is saved without a settings-history entry; the activity log only records who changed it. The Wi-Fi tile stays hidden until a network is listed.
- **API:** `GET /api/tv/v1/info` (device token; no stay needed): each network with its QR code as rows of 1/0 (standard `WIFI:` join code, made with the BaconQrCode library already installed), the password, and the lodge information: welcome text, check-in and check-out times, facility hours, emergency contacts, phone, email, website and published amenities. Anything not set is left out; DEMO amenities are never sent.
- **Android** (`lodge-nyala-tv`): Wi-Fi screen lists the networks, shows the password large, and draws the QR code of the network the remote is on (phones join by pointing the camera at it). Lodge Info shows the welcome line and coloured panels (arrival and departure, facility hours, at the lodge, reach us, in an emergency), only for what is set. Both refresh every minute and keep the last copy if the network drops.
- **Tests:** `tests/Feature/SmartTv/TvInfoTest.php` (5); two existing tile tests now set a network first. Full suite 831 passed; Android 26 unit tests passed. Deployed 4 Dec 2026; the owner entered the networks and password on Cloud and **Wi-Fi works on the KM7 Plus**.

## Smart TV: new look and Spotify (TV-04, TV-08, TV-10, TV-11, owner request 4 Dec 2026)

- **Owner request:** the TV screens looked plain and cards were cut off at the edge; make them colourful and add Spotify to Entertainment.
- **Spotify:** `com.spotify.tv.android` is now in the default approved apps after YouTube (`TvSettings::SPOTIFY_PACKAGE`). If the Cloud site already has a saved Entertainment list, add Spotify there (Smart TV → TV settings → Entertainment). Guests sign in with their own accounts; the lodge never signs in for them. Already installed on the KM7 Plus (as are YouTube Music, Netflix and Disney+, which are not offered).
- **TV app look** (`lodge-nyala-tv`): deep green background with a warm glow; the lodge logo on a cream disc; serif titles; a large clock and date; each home tile has its own colour, a line icon and a short hint ("Towels, cleaning, help"); focus lifts the card with a gold edge and glow instead of a white fill; names wrap instead of being cut; rows run to the screen edge so the next card peeks in; focus returns to the tile the guest came from; pages fade in. Background photos chosen in the admin show behind the home screen, darkened, changing every 20 s (none are set yet). Entertainment shows each app's own TV banner from the box. Requests: a wrapping grid by category with icons, then a panel with Send at the top, quantity and note chips; statuses as coloured pills. Messages: chat bubbles, quick messages, a framed text box. Icons are drawn in code; no new library.
- **Tried on the KM7 Plus (4 Dec):** home, Requests menu and request form shown and checked by screenshots; Messages and the two-app Entertainment chooser not yet checked on the TV.
- **Known issue:** in Launcher mode the app closes itself once right after an update is installed (it switches its Home entry back on); opening it again works. To look at before rolling out updates. **4 Dec:** the app now asks to reopen after an update and after a restart (`StartUpReceiver`); Android allows that only with the overlay permission (which Google TV on the KM7 Plus resets at every restart) or in Managed mode. See INSTALL.md › Opening by itself after a restart.
## Smart TV, Step 3: requests and messages (TV-10, TV-11, 4 Dec 2026)

- **Owner decisions (3 Dec):** TV request items map to the existing guest request types; room cleaning and maintenance also make a Task; the TV shows Sent / On its way / Being done (linked task in progress) / Done; TV messages join the stay's normal conversation (a booking with several rooms shares one).
- **Request menu:** new table `tv_request_items` (Smart TV → Request menu, Administrator/Owner/Manager; no delete, switch off instead). 9 **DEMO** items seeded by the migration: Towels, Extra blankets, Toilet paper, Room cleaning (+ daily clean task), Maintenance (+ maintenance task), Wi-Fi help, Wake-up call, Late checkout, Other. Quantity capped per item (at most 10).
- **API** (`/api/tv/v1`, device token): `GET/POST /requests`, `GET/POST /messages`. Every POST needs a UUID `idempotency_key` (a repeat returns the first result, 200 instead of 201) and the `stay_key` from the home payload, so a TV never posts into a stay that has ended or changed (409 `no_stay`). Items off the menu or switched off: 422. Messages up to 300 characters; preset notes and messages come from TV settings (DEMO defaults). 10 POSTs per minute per TV.
- **Data:** `guest_requests` gain `source` (tv), `tv_device_id`, `task_id`, `idempotency_key`; `guest_messages` gain `channel` (tv), `tv_device_id`, `idempotency_key`, `guest_seen_at`. All new columns nullable. The home payload carries `unread_messages`; opening the conversation on the TV marks reception's replies as seen.
- **Reception:** requests and messages from the TV appear in the existing lists ("from the TV", "From the room TV") and sound/push alerts as before.
- **Android** (`lodge-nyala-tv` e3656ab): Requests tile → menu by category, quantity (up to the item's limit), optional preset note, then *Send request*; the confirmation appears only after the server has it; "Your requests" lists status and time and refreshes every 30 s. Messages tile → conversation, quick messages, a typed message up to 300 characters (the box's on-screen keyboard), new replies within 15 s; the tile shows "N new" for unread replies, cleared as soon as the guest leaves the Messages screen. A retry after a network problem reuses the same idempotency key, so reception never gets it twice; every send carries the stay key.
- **Tests:** `tests/Feature/SmartTv/TvRequestsTest.php` (9); full suite 826 passed. Android 25 unit tests passed (`GuestServicesTest` 6, 3 new repository tests). New APK installed on the KM7 Plus; **not yet tried on the TV**: needs the Cloud deploy (migration seeds the DEMO menu) and a guest checked in to the TV's room.
## Breakfast ordered ahead (LSR-04, TV-12, owner rule 5 Dec 2026)

- **Rule:** breakfast can be ordered in advance for any morning of the stay (the day after arrival up to the departure day); orders for a morning close at **06:00 that morning**. Breakfast is **R150** (owner, 5 Dec 2026).
- **How:** Meal ordering hours now has "Order ahead: orders for a day close at". When set (Breakfast: 06:00) the daily window is not used. `MenuCategoryRule::serveDays` gives the mornings still open; `GuestRequests::orderMeal` takes the chosen day (`served_on` on the order) or the first open one, refuses a morning that has closed or is outside the stay, and asks for breakfast to be ordered on its own.
- **Where it shows:** guest portal menu ("Which morning?"), the TV order panel (morning buttons), the guest's and reception's order lists and the kitchen screen ("for Sat 12 Jun").
- **Not set in code:** the R150 price and the 06:00 rule are menu settings, so they are entered in the admin (Menu → Breakfast; Meal ordering hours → Breakfast). No serving time is shown, because none has been given.
- **Migration:** `2026_12_23_100004_add_order_ahead_to_menu_rules_and_meal_orders` (nullable `order_ahead_until`, `served_on`; ordering window columns may now be empty), run on baselineCL.
- **Tests:** LeisureTest +2, PortalStayTest +1, TvFoodCheckoutTest +1, Android RoomServicesTest +2. Full suite 891 passed; Android 38 unit tests passed.
## Smart TV: Order Food and Check Out tiles, feedback (TV-12, TV-14, TV-15, owner request 5 Dec 2026)

- **Order Food (TV-12):** `GET/POST /api/tv/v1/food`. The menu is the same `MenuItem` list the guest portal uses, with kitchen hours (`MenuCategoryRule`): items outside their hours show why and cannot be added. The order goes through the same `GuestRequests::orderMeal` path as the portal (source tv, room, device), so it reaches the kitchen screen and charges the room only the way the portal does. The guest picks "Add to my bill" or "Pay on delivery", can add a note, and sees each order's status (Sent to the kitchen, Being prepared, On its way, Delivered). A repeat press with the same key returns the same order; at most 20 items per order. Menu items have no photo yet, so the TV shows none.
- **Check Out (TV-14):** `GET/POST /api/tv/v1/checkout`. The server decides: in **reception mode** (default) the press creates one checkout request for reception; in **automatic mode** the stay is checked out through the same `CheckOut::byGuest` path as the portal, but only when nothing is owed, no payment is waiting for checking and no food order is open; otherwise it goes to reception with the reasons shown. The mode is in Smart TV → TV settings → Check out, and can be changed per booking (booking page → Front desk → TV checkout). The booking row is locked and the answer kept for a day, so a double press never checks out twice. The TV says "checked out" only when Laravel has; when reception finishes a request, the TV notices and shows the goodbye.
- **Farewell:** text and how long it shows (5–120 s, default 20) in TV settings; then the welcome screen with nothing of the stay kept. No farewell photo yet.
- **Feedback (TV-15):** optional stars and comment, saved as a pending `Review` that is never published without the guest's consent; it never stops the checkout.
- **Migration:** `2026_12_23_100003_add_tv_checkout_mode_to_bookings` (one nullable column), run on baselineCL.
- **Tests:** `tests/Feature/SmartTv/TvFoodCheckoutTest.php` (10); Android `RoomServicesTest` (7). Full suite 887 passed; Android 36 unit tests passed.
## Staff sound alerts (NOTIF-01, owner request 3 Dec 2026)

- **Done:** `StaffAlertCentre` (on every admin and staff page, checks every 15 s, also in a background tab) replaces the old guest-portal chime. `StaffAlerts` decides who hears what: reception roles get guest requests, messages and checkout requests (repeating every minute until opened), escalations and channel problems (urgent), bookings confirmed by someone else, new inbox email and payments to verify; kitchen staff get new kitchen orders; everyone gets tasks given to them (urgent sound for high or urgent priority), tasks moved off their list, colleagues' messages and changes to their duties, shifts or leave. Own actions never alert.
- **Sounds:** nine different sounds made in the browser with Web Audio (no sound files, no new dependency). Speaker button in the top bar: on/off, volume, repeat, and a list to hear each sound; settings per device. With several tabs open a sound plays once.
- **Limits:** the browser needs one click on the page before it plays sounds (the speaker shows an amber dot until then). Sounds only play while the app is open; a phone with the screen off needs web push (REP-03), which is waiting for approval.
- **Tests:** `tests/Feature/Notifications/StaffAlertsTest.php` (8 tests) and the updated GST-08 chime test; full suite 788 passed.

## Installable staff app (APP-01, owner request 3 Dec 2026)

- **Done:** web app manifest (`public/app.webmanifest`, "Lodge@Nyala Staff", standalone), icons made from the existing logo (`icon-512`, maskable 192/512, `apple-touch-icon`), a service worker (`public/sw.js`, no page caching; push handlers come with push alerts), and `/app` (`AppStartController`): sign in if needed, then the admin or staff dashboard by role. Both sign-in pages show an "Install the Lodge@Nyala app" card; signed-in pages show it until installed or dismissed ("Not now", per device).
- **Limits:** installing and service workers need https: works on Cloud, not on the laptop's http site (`herd secure baseline-lodge` would allow it). iPhones need Share → Add to Home Screen (Apple offers no install button).
- **Next:** push alerts (done below).

## Push alerts to staff devices (NOTIF-02, approved 3 Dec 2026)

- **Done:** `minishlink/web-push` 11 (MIT) added. Table `push_subscriptions` (endpoint and keys encrypted). Speaker panel: "Alerts when the app is closed" switch per device (`POST`/`DELETE /push-subscriptions`). `alerts:push` runs every minute: for each person with a device switched on, the NOTIF-01 rules find what is new; people with an open page get no push (the sound plays there). At most 3 pushes per person per minute. The service worker shows them with the Lodge@Nyala icon and a white badge, urgent ones stay on screen, and tapping opens the page. `WebPushNotifier` forgets devices that switched off. The daily report push (REP-03) now really sends once keys are set.
- **Keys:** `php artisan push:keys` writes the VAPID pair to `.env` (laptop done). Cloud needs its own keys as environment variables, then a deploy.
- **Limits:** needs https (Cloud); iPhones need the app on the Home Screen first (iOS 16.4+). The phone uses its own notification sound. On Windows, PHP needs `OPENSSL_CONF` set to Herd's `openssl.cnf` to make keys or send pushes.
- **Tests:** `tests/Feature/Notifications/PushAlertsTest.php` (8 tests, fake push driver); full suite 804 passed.
- **Fix (3 Dec 2026, first Cloud test):** pushes did not arrive after closing the app, because a phone keeps a closed app running in the background for a while and the server took that as "open". Now only a page that is on screen counts: it reports its visibility every 15 s and marks what it alerted as seen; everything not seen on screen is pushed, including alerts that arrive just after closing. Each sent push is logged ("Push alert sent to user #…").
- **Fix 2 (3 Dec 2026, Cloud test):** no push had been sent at all: the Cloud site sleeps after 5 minutes without visitors, so the every-minute job did not run. Pushes now leave right after anything an alert could be about is saved (task, guest request or message, staff message, booking confirmation, payment, kitchen order, email, duty/roster/leave), after the response has gone out; the minute job stays as a backup, with a lock so nobody gets a push twice. Switching a device on starts from what is already waiting. New "Send me a test alert" button in the speaker panel. Sound on the phone depends on the phone's notification settings for Lodge@Nyala/Chrome.
- **Fix 3 (3 Dec 2026):** the Cloud log shows none of the app's own log lines, so push results could not be checked there. Each device now keeps its last alert sent and last problem (`push_subscriptions.last_alert`, `last_error`, `last_error_at`, new nullable columns), and each person's last alert check is remembered ("Sent: …", "Not delivered: …", or "Not sent to the phone: the app was open on a screen"). The speaker panel shows these under "Alerts when the app is closed" (`GET /push-subscriptions/status`). Test with a message sent after the 20:08 deploy: earlier tests may have hit the old version during the switch.


## Web panels new look (WEB-01, owner request 6 Dec 2026)

- **Done:** the admin (/admin) and staff (/staff) panels share a rewritten theme in `resources/css/filament/admin/theme.css`, still forest green and gold. It has a warm canvas, hairline cards, a dark green side menu where the open screen gets a gold edge, and a frosted top bar. Tables have quiet uppercase headers, inputs a gold focus ring, and the sign-in page is dark green. Fonts are Manrope (text) and Newsreader (headings, figures). Motion is subtle and switched off for people who ask for reduced motion. Dark mode is a deep forest.
- **Icons:** every menu entry uses Phosphor duotone icons (`codeat3/blade-phosphor-icons`, already installed). `StaffAppFeatures` turns them back into the Heroicon names the Android apps already know, so no app update is needed.
- **Dashboard:** the new `LodgeToday` widget opens the dashboard with a greeting, the day in one sentence, quick links (New booking, Room calendar, Email Centre, each shown only to people who may open it) and four figures: arrivals, departures, in house and free rooms tonight. The figures are shown to front-desk roles only. `ReceptionStats` now has five "needs attention" cards that are tinted only when something is waiting. The Filament account card was removed (sign out stays in the user menu).
- **Staff panel:** the home card (`MyDay`) uses the same hero and tiles, and each link shows the icon of its menu entry. What I Am Doing uses the same cards, with the running activity shown on the dark hero with a live dot and a large timer.
- **Tests:** `ReceptionScreensTest` (LodgeToday figures for reception, none for a content editor), `StaffMessagesTest` (DASH-01), `StaffWorkTest` (MP-07 app icon names). Checked in the browser at 1440 px (light and dark) and 375 px.

## Cloud gets the laptop's set-up (owner request 6 Dec 2026)

- **Why features were missing on Cloud:** Cloud runs the same code, but set-up lives in each site's database. Email Centre needs a mailbox assigned to the person; the staff screens need an employee record; and the staff, timetables, duties, task list and settings were seeded on the laptop only.
- **Done:** `SiteSetupSeeder` runs the seeders that only add what is missing: roles, settings, website pages, message templates, checklists, channels, workforce and catalogue. Rooms, amenities and photos are left out. Cloud's deploy command runs it after the migrations, so set-up added later reaches Cloud with the code. Mailboxes (password) and staff logins are still entered in each site's admin.
- **Tests:** `tests/Feature/SiteSetupSeederTest.php`.

## Email Centre: Inbox stuck after a stopped check (MAIL-01, Cloud test 6 Dec 2026)

- **Problem:** on Cloud a new email was in Gmail but not in the Email Centre, while "Check now" said "1 new email" (that was a Sent message). The Cloud site goes to sleep and restarts the `mail:listen` process. A check stopped in the middle of the first 30-day import never released its folder lock, which lasted 5 minutes, so every check in that time skipped the Inbox.
- **Fix:** one folder is read for at most `mail_centre.folder_seconds` (40 s) per run; the rest follows on the next run. The folder lock now lasts that long plus 20 s, so a stopped check blocks a folder for about a minute at most.
- **Tests:** `MailSyncTest` (time limit, carries on next run).

## Email Centre AI: length of stay (MAIL-06, Cloud test 6 Dec 2026)

- **Problem:** "I want to book for two days from December 29" gave the draft no rooms: only the arrival date was picked out, and availability needs a departure date.
- **Fix:** picking out details now also asks for the number of nights when the guest gives a length of stay; the app adds it to the arrival date (the AI does no date sums). A Cloud site also needs its own AI settings (switched on, API key, monthly limit).
- **Tests:** `AiAssistantTest` (departure from a length of stay; none from 0 nights).

## Safety nets: guest dates and site set-up (MAIL-06, DASH-02, owner request 6 Dec 2026)

- **Why:** two problems found on Cloud on 6 Dec came from situations that will happen again: a guest wrote dates in a way the AI could not turn into a stay, and Cloud lacked set-up that only existed on the laptop.
- **Dates (MAIL-06):** picking out details now gives the AI today's weekday, and tells it that a date with no year is its next occurrence, to work out "this Friday" or "next weekend" from today, and to use the guest's latest dates and numbers. The app also checks the AI's dates. An arrival more than 14 days in the past moves to next year, together with its departure. A departure that falls on or before the arrival moves to the next year, which handles a stay over New Year. A stay longer than 60 nights is dropped. When the guest gave no number of people, the draft prices for 2 adults and asks the guest how many will stay.
- **Set-up check (DASH-02):** `SiteSetupCheck` lists what a site is missing: no active mailbox, a mailbox that failed 3 checks in a row, AI assistant off, no active room types, reception phone or email not set, active employees without a login. The `SiteSetupGaps` dashboard widget shows the list under the opening panel to the Administrator, Owner and Manager, with a link to the screen that fixes each item. It is hidden when nothing is missing.
- **Tests:** `AiAssistantTest` (dates with no year, New Year, a date just gone, departure before arrival, prompt has today's weekday, draft asks how many people), `SiteSetupCheckTest`.

## Staff messages: delete, and the staff app sends files and photos (MSG-07, EMP-01, MP-08, owner request 6 Dec 2026)

- **Delete a message.** The sender can delete their own message for both people, at any time (owner decision 6 Dec 2026). The text is emptied and the files removed; the chat shows "Message deleted". The activity log records only that a message was deleted (`staff_message_deleted`), never what it said. New column `staff_messages.removed_at`; `StaffMessages::delete`, `StaffMessagePolicy::delete` (sender only); a deleted message no longer counts as unread. Web: a "Delete" link under your own messages (asks first). API: `DELETE /api/staff/v1/messages/{message}` (403 for the recipient, 404 for anyone else); messages now carry `deleted` and `can_delete`, and the thread's changes-since sync picks up a deletion.
- **Staff app attachments.** The app (repo `lodge-nyala-staff`) now sends photos and PDFs in messages: a paperclip beside the message box, Android's photo picker (no permission needed) or the file picker, previews you can remove, up to 5 files of 10 MB. Large photos and HEIC are made into JPEG first. Sent as a form (`attachments[]`), as the website does. Long-press your own message to delete it.
- **Own photo from the app.** My details in the app has "Add my photo" / "Change my photo". The photo goes through `EmployeeProfiles` and waits for a manager's approval, as on the website (same rules: JPG, PNG or WebP, 4 MB). New screen field type `photo`; the feature action takes the file as `values[photo]` in a form upload.

## Profile photos shown, and approvals that show the changes (EMP-01, owner request 6 Dec 2026)

- **Photo everywhere it belongs.** The approved staff photo replaces the initials in the web panels' top-right menu (`User` implements Filament `HasAvatar`), sits beside the greeting on the staff dashboard (`MyDay`) and the admin dashboard (`LodgeToday`), and replaces the initials in the staff app's header and account sheet (`photo_url` on the app's user, served by `GET /api/staff/v1/me/photo` with the phone's token).
- **Approve what you can see.** The Employees "Review" box now lists every change as Now / Asked for, and a new photo is shown next to the current one (tap for full size) before anyone approves. `EmployeeProfiles::pendingComparison`; the waiting photo is served privately by `staff.photo` with `?waiting=1` to the employee and to people who manage staff.
- **Photos kept on Cloud.** Staff photos sent for approval were stored on the server's own disk, which Laravel Cloud wipes on every deploy. They now go to the site's main storage (`config('filesystems.default')`), and photos are streamed from whichever disk they are on.

## Memory audit after out-of-memory restarts on Cloud (OPS-MEM, 8 Dec 2026)

Laravel Cloud restarted the production server four times on 7 Dec 2026 (11:18, 13:03, 13:33 and 20:45 UTC) for running out of memory. None followed a deploy, an upload or a busy moment.

- **What the server is.** One `flex-512mb` machine runs everything: the web workers, the every-minute scheduler and the never-ending `mail:listen`.
- **Measured.** Memory sat at 28–30% before the scheduler and mail listener were switched on (3 Dec), and at 45–55% afterwards, jumping to 78–92% for part of every minute (peak 97% on 6 Dec). Starting the application for a command takes 63 MB before it does any work (20 MB of that is the admin panel registering itself). `Schedule::command()` starts a second copy for every task, so each minute had two copies at once, and four when a slow minute ran into the next one.
- **Changed.** Scheduled tasks now run inside the scheduler's own process (`$inProcess` in `routes/console.php`); backups and pruning keep their own process. The staff app loads its five things one after another instead of all at once, so one phone uses one web worker instead of five.
- **Monitoring.** `App\Services\Operations\MemoryWatch` writes a log line only when something is heavy or slow: `Memory: scheduled task` (task name), `Memory: heavy request` (route pattern only, via `RecordHeavyRequests`), and `Memory: long-running process` once an hour for `mail:listen`, which now stops itself to be started fresh if it passes `MEMORY_RECYCLE_MB` (160). Limits are in `config/operations.php`.
- **Still suspected, not changed.** Opening or saving a very large email holds the whole message in memory several times over (`MessageStore`); a full-size phone photo is opened whole to strip its metadata (`StripImageMetadata`). Neither happened before any of the four restarts. The new log lines will name them if they do.
- **Not verified.** The effect on Cloud can only be measured after a deploy (`cloud environment:metrics production --period=24h`).

## Second independent verification answered (8 Dec 2026)

Report: `docs/CODE_REVIEW_VERIFICATION_2.md`. Answer, with the status of every item: `docs/CODE_REVIEW_RESPONSE_3.md`. All on branch `review/code-review-fixes`; nothing merged into `main`.

- **Pictures (SEC-08).** Cleaning moved from after storage to before it. `App\Support\CleaningFilesystem` replaces the media library's file step; `App\Support\PictureCleaner` re-encodes with GD (ImageMagick only to shrink a picture over the pixel budget) and `App\Support\PictureInspector` reads the saved file back to confirm no EXIF, XMP or IPTC block is left. The `StripImageMetadata` listener is gone; older notes that name it describe the earlier design.
- **Staff phones (MP-01, MP-04).** A push address is written only by `ClaimPushAddress`, in its lock. An earlier session on the same phone is signed out for good. A phone whose owner is no longer staff, or that has not been used for `STAFF_DEVICE_IDLE_DAYS` (60), is signed out.
- **Email Centre (MAIL-01).** New table `mail_held_messages`: emails that were too large or not handed over, kept by folder, numbering and number, asked for again on later runs and counted on the Mailboxes list.
- **Not verified.** ImageMagick on Cloud, a real IMAP server, real phones and a real TV. These are for the staging environment.

## Automated quality checks (8 Dec 2026)

Larastan (level 5, existing findings baselined), Pint check, Composer and npm audits, Gitleaks, a test-database safety guard and a GitHub Actions workflow were added on `review/code-review-fixes`; the staff and TV apps got lint, warning, manifest, source-rule, dependency and secret checks on `review/quality-checks`. Both apps pass on GitHub. The website’s dependency audit fails on 40 real advisories and three jobs cannot install packages because of a dead lock-file address; both wait for the owner’s approval of dependency updates. Full detail, results and costs: `docs/QUALITY_ASSURANCE.md`.

## PHP packages updated, checks green on GitHub (8 Dec 2026)

With the owner’s approval, `composer update` within the existing version limits (commit `bb2e640`): 0 advisories left of 40, and the dead lock-file address is gone. All 7 website jobs pass on GitHub’s Linux runner at `d0fa7c8`: 996 tests, with ImageMagick. Staging runs the updated branch and was checked by script; the admin panel screens were not, because no staging admin account has two-step sign-in set up. Later the same day, at the owner's request, the package update alone was released: `main` moved from `08e2cc1` to `8c45ef4` and production deployed it successfully. Nothing else from the review branch was merged. The PHPStan, Android Lint and Kotlin baselines are technical debt, not resolved findings. Detail: `docs/DEPENDENCY_UPGRADE_REPORT.md` and `docs/QUALITY_ASSURANCE.md`.

## Third independent verification answered (8 Dec 2026)

`docs/CODE_REVIEW_VERIFICATION_3.md` kept as received; answered in `docs/CODE_REVIEW_RESPONSE_4.md`. Production stays on `8c45ef4`; nothing merged into `main`.

- Fixed in source: R3-01 (checks test the merge, release gate), R3-02 and R3-03 (photo storage read-back, pixel budget, allow-list check), R3-04 (one time limit and lock for a mail sync), R3-06 (staff sign-out and TV sleep clock, in the two app repositories), R3-07 (test isolation, D-03), R3-08 in part (accepted exceptions pinned).
- `main` merged into the review branch; runtime packages identical on both.
- Verified on GitHub's Linux runner with ImageMagick: all jobs and the release gate pass (1036 tests). The production commit run there fails two photo-data tests (finding N-1 in the response).
- Verified on staging: two-step sign-in with a real authenticator code for the made-up administrator, 87 admin pages, staff panel, staff and TV APIs.
- Still open: phones, TV, real IMAP, Cloud's ImageMagick, restore drill, branch protection, database history of one day.

## Fourth independent verification answered (8 Dec 2026)

`docs/CODE_REVIEW_VERIFICATION_4.md` kept as received; answered in `docs/CODE_REVIEW_RESPONSE_5.md`. Production stays on `8c45ef4`; nothing merged into `main`; the photo hotfix is not released.

- Photo-privacy hotfix (N-1) prepared from `8c45ef4` on local branch `hotfix/photo-privacy` (`bf2801f`): 10 files, no package or migration change. Not on GitHub yet, so not checked there.
- Fixed in source: R4-01 (checks describe the commit they checked out, no skipping), R4-02 (one bounded upload copy, verified cleanup), R4-03 (exact block shapes, GIF limits), R4-04 (Email Centre forward-only clock, turns, writes only while holding the folder), R4-07 (staging seeder refuses any other database), R4-08 (exceptions pinned by content, test guard for read/write servers), R4-05 and R4-06 in the app repositories.
- Read on production with permission: ImageMagick, GD and EXIF installed, 256 MB PHP limit, `pg_dump` present; 35 backup archives, newest 8 Dec 16:00; one day of point-in-time recovery. No archive restored.
- Staging cannot reach production: different clusters, servers, passwords, buckets and keys; staging's credentials refused by production's server.
- Verified on staging with made-up records: bookings, invoices, credit note, payment, check-in and check-out, attendance and corrections, staff tasks, staff messages, photographs (small, broken, 12-megapixel), TV pairing, guest requests and messages.
- Verified on GitHub: website `a0a72d1` all jobs green (1,098 tests with ImageMagick); staff app `75d60d4` and TV app `b216869` green.
- Written: `docs/DEVICE_TEST_PROCEDURES.md`, `docs/RELEASE_CHECKLIST.md`.
- Found: task, review and work-activity photos are stored on the instance's own disk on Cloud and would be lost at a deployment; production reports its environment name as `staging`.
- Still open: hotfix on GitHub and owner's approval, phones, TV, real IMAP, restore drill, branch protection, inventory of stored pictures.

## Photo-privacy hotfix released (13 Dec 2026)

On the owner's approval, `main` was fast-forwarded from `8c45ef4` to `bf2801f` (`hotfix/photo-privacy`; the dependency security updates are kept). Laravel Cloud deployment 46 succeeded at 06:56 UTC. Read-only checks afterwards: `/up` answers 200, the new picture cleaner is loaded, ImageMagick is present, the 12-megapixel budget is in force. Not yet done: a signed-in upload on the live site, a memory reading, and the inventory of pictures stored before the release. The review branch still has to merge `main` back in before its own release.

## Payments, photo and dependency fix released (16 Dec 2026)

On the owner's approval, `main` was fast-forwarded from `bf2801f` to `d0d9551` (`hotfix/payments-and-photos`). The Laravel Cloud deployment succeeded at 17:20 UTC.

- N5-06: the fake payment provider runs only with `PAYMENT_FAKE_ALLOWED=true` and never in an environment named `production`. Without a provider guests are offered EFT only; without bank details either, the booking form asks them to contact the lodge.
- N5-02 and N5-03: an upload is refused if its cleaned copy cannot be stored, and removal of the original is confirmed.
- laravel/framework 13.46.0 and Symfony 8.2.2 (advisories published 16 Dec). No migrations.
- Tested before release: 1,003 tests locally, all six GitHub jobs (run 49796240757). Not run on staging.
- Read-only checks afterwards: `/up` 200, fake provider refused, no dev payment routes, methods `eft` only, debug off.
- Still open: bank details are not set on production, so website booking is closed until they are; the environment is still named `staging`; three fake-paid bookings (R 9 200) need the owner's decision; the 30-minute hold is short for EFT; the fix is not yet merged into the review branch, and staging will need `PAYMENT_FAKE_ALLOWED=true` once it is.

## Hikvision clock terminal: push receiver (21 Dec 2026)

Pre-launch work paused at the owner's request; development continues on the review line.

- Device settings read on site (read-only, owner signed in): firmware V4.39.180, HTTP Listening available, clock on SAST, attendance mode Auto, employee IDs are plain numbers. Recorded in `docs/HIKVISION_POC.md`.
- Built: `POST /webhooks/attendance/hikvision/{token}`. The device pushes each event; only access events naming a person become punches; heartbeats and failed attempts are ignored; pictures and names are never stored (DEC-07); duplicates are ignored (ATT-02); unknown IDs are kept unmatched. Off unless `HIKVISION_PUSH_ENABLED=true` with a token of at least 32 characters and the device serial.
- Tests: `HikvisionPushTest` (8). Staff and Quality groups: 258 passed, 4 skipped. Full suite not run.
- Not done: the test with the real device (needs the owner's go-ahead to save the HTTP Listening address on the device), certificate behaviour over HTTPS, outage recovery. Not on staging or production.

## PayFast online payments (21 Dec 2026)

- Owner chose PayFast. Built on branch `feature/payfast` from the live code (`b04ed79`), not on the review line.
- `PayfastGateway` follows PayFast's developer docs (read 21 Dec 2026): signed checkout form (documented field order, `urlencode`, passphrase, MD5), ITN accepted only after the four checks PayFast lists (signature, PayFast address, amount, server `VALID`), plus our merchant ID. Duplicate ITNs and wrong amounts are handled by the existing webhook pipeline.
- Guest goes to `/payments/payfast/{reference}` (signed link, open payments only), which posts the form to PayFast. No guest personal details are sent.
- Refunds: PayFast Refunds API when PayFast pays back to the original method; otherwise staff are told to refund in the PayFast dashboard.
- Off unless `PAYMENT_GATEWAY=payfast` and merchant ID, key and passphrase are set. Sandbox refused on the live site.
- Tests: `PayfastGatewayTest` (17). Finance and Website groups: 193 passed. Full suite not run yet.
- Not done: a real sandbox payment (PayFast's sandbox returned errors for its own example form on 21 Dec 2026), the lodge's live merchant account, deployment.

### PayFast released switched off; R5 test mode (21 Dec 2026)

- Released to production as deployment 50 (`a0d1680`): PayFast reads the lodge's live merchant details (sandbox off, source-address check on), but `PAYMENT_GATEWAY` is not set, so guests see bank transfer only.
- PayFast's sandbox kept failing (Error 500, even for PayFast's own example) while status.payfast.io called it Operational, so the owner chose one real R5 payment instead.
- Test mode (`PAYFAST_TEST_EMAIL`): while PayFast is not on for guests, only bookings whose guest e-mail equals that address are offered PayFast on their booking page, and they are charged R5 (`PayfastGateway::TEST_AMOUNT_CENTS`). Such a payment does not confirm the booking. Everyone else still sees bank transfer only. Remove the setting after the test.
- The live site has no bank details yet, so the public booking form takes no bookings; the test booking is made by staff in the admin area.
- Tests: `PayfastGatewayTest` 20.

### R5 live test and sender-address check (21 Dec 2026)

- Owner paid R5 on test booking LN-999Y4Z. PayFast accepted the checkout (merchant details and signature correct), and its ITN reached the site at 15:44 SAST with a valid signature.
- The ITN was refused (401) only by the sender-address check: it came from 13.245.74.88 (Amazon EC2, af-south-1), outside PayFast's published ranges and not behind www/w1w/w2w/sandbox.payfast.co.za.
- Owner approved dropping that check. ITNs must still match the merchant ID, carry PayFast's passphrase-salted signature and be confirmed `VALID` by PayFast's server; addresses outside the published list are logged. `PAYFAST_CHECK_SOURCE_IP` removed.

### Payment return page (21 Dec 2026)

- A guest coming back from the payment provider now sees what has been recorded: "payment received" (with the amount), "we're confirming your payment" (the page checks again every 5 seconds, 12 times), "still being confirmed", "did not go through", or "we are checking it" (amount mismatch). Cancelling on PayFast's page returns to the booking with "Payment cancelled".
- The webhook still decides whether money arrived; the page only reports it.
- Tests: `OnlineBookingTest` 2 new. Full suite 1033 passed.

## Documents: VAT number, "includes VAT", Add Banking Details; staff changes (22 Dec 2026)

- Client instructions of 22 Dec 2026. The VAT number (setting `payments.vat_number`) is printed in the header of every invoice, quotation, receipt and credit note; when it is set, "includes VAT" is printed beside the total (and the receipt's amount). The VAT rate setting stays empty: prices already include VAT, so no VAT is added on top.
- "Add Banking Details" tick box on the new-invoice and new-quotation forms (`include_bank_details` on both tables, allowed to change after issue because it is presentation only). When ticked, the lodge's banking details are printed as the last block, just above the terms and conditions. Documents the system issues by itself (website bookings, channel imports, quotation conversions) keep printing them as before. Paid invoices never show them.
- New setting `payments.bank_swift_code`, printed with the banking details (documents and the guest booking page).
- Banking details themselves are entered by the owner under Settings › Payments; saving them also switches on bank transfer for website bookings.
- Staff: Valencia and Sandile removed from `WorkforceSeeder` (and Valencia's catalogue duties), Simon and Tumi added with no department or timetable until supplied. On the live site the two records are set to inactive with an end date, and their duties stopped, rather than deleted, so attendance history is kept.
- Tests: `DocumentLayoutTest` 3 new (4 cases); `WorkforceScheduleTest` and `WorkforceDutiesTest` updated for the new staff list.

### Night shift for Simon and Tumi (22 Dec 2026)

- Client: Simon and Tumi work nights, 17:00–08:00, alternating three nights each; the timetable is flexible. Valid clock-in 16:00–18:00, valid clock-out 07:30–09:00.
- New shift setting `early_leave_grace_minutes` ("Clock-out counts from, minutes before end"): a clock-out that early is not an early departure. 0 for every existing shift.
- Late minutes are now only counted past the shift's "late after" grace (before, any arrival after the start counted in the summary even when the status was not Late). No existing shift has a grace, so nothing changes for them.
- Live set-up: a "Night shift" 17:00–08:00 (clock-in opens 60 min before, late after 60, clock-out counts from 30 min before the end, closes 60 min after). Because the rota alternates every three nights rather than by weekday, their nights are entered as roster changes (per date), not as a weekly timetable.
- Tests: `AttendanceTest` night-shift windows (4 cases).
- Update the same day: the owner said Simon and Tumi's days change, so there is no rota. New employee setting `flexible_shift_id` ("Works changing days on this shift"): on a day off the rota, clockings inside that shift's window are worked out like a rostered day (late, early, hours); a day without clockings stays Off duty, never Absent, and the next morning's clock-out is not mistaken for a new day. Simon and Tumi are set to the Night shift. Tests: `AttendanceTest` 2 more.

## Custom breakfast ordering (22 Dec 2026)

- Client: guests make their own breakfast from the lodge's menu (one choice from each of sections 1–4: Starter/Cereal, Bread, Eggs, Fruits; two Meats), plus "Any exclusions or special requests", and send it to reception. Orders close at **22:00 the evening before** the breakfast. The link can be sent by WhatsApp, and guests can also order from the TV or the portal.
- Owner answers (22 Dec): each guest chooses their own plate; the TV shows a QR code that opens the same form on the guest's phone; anyone staying may order and reception checks what was paid for.
- Built: `BreakfastMenu` (the menu and its rules), `BreakfastOrders` service (open mornings, 22:00 cut-off from the new setting `breakfast.order_cutoff`, save/replace an order, signed link valid to noon the day after departure, WhatsApp text), `breakfast_orders` table (one order per booking per morning; changeable until the cut-off), the guest form at `/breakfast/{booking}` (signed link, no sign-in), portal home tile "Breakfast", booking page › Front desk › "Send breakfast link (WhatsApp)", and Front desk › "Breakfast orders" for reception (tomorrow by default, with room, plates, requests, company/agency and the breakfast on the booking). The TV food payload carries a `breakfast` QR; the TV app shows it on Order Food (TV app commit on its own repo; needs the new APK on the TV).
- Tests: `BreakfastOrderTest` (13).
- Same day: reception can also email the link. "Send breakfast link" (booking page › Front desk, and a button on Front desk › Breakfast orders where the stay is chosen) offers WhatsApp or Email; the email (`BreakfastLinkMail`) is listed in Emails without its contents, like other sign-in links. Tests: 3 more.
- Same day: own page Front desk › "Send breakfast link", above Breakfast orders (choose the guest, WhatsApp or email). The button on the booking page is now in the top row and shows a warning when no morning can be ordered any more. A guest still checked in after the booked departure can order for the next morning. Tests: 4 more (BRK-09, BRK-10).
- The older "Breakfast" item on the room-service menu (ordered until 06:00 on the day) is still there; whether to take it off is for the owner.

## Custom domain new.nyalalodge.co.za (22 Dec 2026)

- Owner request: the live site on the subdomain new.nyalalodge.co.za (DNS at Afrihost, hosting package nyalalodge.co.za).
- Laravel Cloud: domain added to the production environment; hostname, SSL and origin verified the same morning.
- Afrihost DNS: three records added and nothing else changed (www, mail and the root domain stay on Afrihost): TXT `_cf-custom-hostname.new` (Cloud verification), CNAME `_acme-challenge.new` (SSL), A `new` → 103.133.1.1 (overrides the `*` wildcard for this name only).
- Same morning (10:50, once Google and Cloudflare DNS showed the new address): APP_URL set to https://new.nyalalodge.co.za on production and redeployed; new links (emails, breakfast, portal, invoices, PayFast return and notify URLs, which are built per payment) use the new address. Still to check: any address typed into the PayFast dashboard itself. The laravel.cloud address keeps working (clock terminal, TV app and links already sent use it).

## Room Inspection Checklist (22 Dec 2026)

- Client: the paper "Housekeeping: Room Inspection Checklist" on the system, so no paper is used: choose a room, answer the checklist, keep every inspection with its date, show the rooms that need attention and warn when something found is not fixed.
- Built (RIC-01 to RIC-09): `RoomInspectionChecklist` (the form's 39 items in its five sections, client's wording), `RoomInspections` service, tables `room_inspections` (kept whole, never edited or deleted) and `room_problems` (one open problem per room and item). Operations › Room Inspection Checklist, Rooms needing attention, Past room inspections; the same three screens are on the staff site, because an inspector has no admin access.
- Each item is OK, Needs attention (note, urgent) or N/A; N/A is there because the form has lines for 2, 4 and 6 guests. "Mark the rest OK" answers what is left of a section.
- A problem closes when operations staff mark it fixed (name, time, what was done) or when a later inspection finds the item OK. Found again while open, it keeps its first date.
- Warnings: the owner and managers get an email and an on-screen/phone alert once a problem is open longer than the setting `inspections.unfixed_days` (3, our default, not yet confirmed by the client), repeated after the same number of days; urgent problems warn at once and then daily. `rooms:warn-unfixed` runs daily at 08:00.
- Separate from the scored inspections after a clean (HK-05): this checklist does not change a room's Ready/Dirty status.
- Before use on the live site: someone needs the Inspector role (nobody has it on 22 Dec).
- Tests: `RoomInspectionChecklistTest` (9).

### Live content changes (22 Dec 2026, owner request)

- Day Visit R100 → R85, VIP 1 Area R100 → R150, VIP 2 Area R150 → R100, Foot massage R180 → R280 (all per person). Twin Double Bed Room sleeps at most 4 (was 2); its rate stays R1 400 with no extra-guest charge. The FAQ answer with the Day Visit price and the room's summary ("for two") were corrected to match.

## Card only at the website checkout (22 Dec 2026)

- Client: remove EFT when people check out; people must only use a card. Also one more e-mail address for the PayFast test.
- Built: the booking form, booking page and "payment needed" e-mail no longer offer Instant EFT or bank transfer, for WhatsApp price-list bookings too (replaces the decision of 24 Nov 2026). PayFast opens for one method only and treats credit and debit cards separately, so the guest chooses "credit card" or "debit card" (`CardType`).
- While no provider is on for guests, the website takes no bookings and asks them to contact the lodge; in PayFast test mode only the test e-mails can book. `PAYFAST_TEST_EMAIL` takes several addresses separated by commas.
- Unchanged: guests who already booked by EFT still see the banking details; staff still record cash and EFT; invoices and quotations still print the banking details.
- Not yet tested against the real PayFast: the `cc` and `dc` pages.
