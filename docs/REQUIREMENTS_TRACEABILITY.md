# Requirements traceability

IDs come from `FINAL_SPECIFICATION.md`. Status values: Approved · Pending client decision · Recommended · Requires external verification · Implemented · Tested · Blocked.

Only requirements that have been worked on are listed. Everything else is still Approved/Pending and not started.

| ID | Requirement (short) | Status | Where | Tests |
|---|---|---|---|---|
| DEC-01 | Name is Baseline Lodge | Tested | `.env`, layout, panels | `ExampleTest` |
| SEC-01 | Individual accounts | Implemented | Staff accounts screen | — |
| SEC-02 | Server-side policies | Tested | `UserPolicy`, `SettingPolicy` | `StaffManagementTest` |
| SEC-03 | 2FA for privileged roles | Tested (stricter: all `/admin` users) | `AdminPanelProvider` | `PanelAccessTest` |
| SEC-04 | Login throttling, reset, sessions | Implemented (Filament) | Panels | `PanelAccessTest` (login pages) |
| SEC-05 | Audit log | Tested (users, roles, settings) | `User`, `Setting`, `AppServiceProvider` | `StaffManagementTest` |
| SEC-06 | Multiple roles, audited changes | Tested | `StaffRole`, `syncRoles` | `StaffManagementTest` |
| SEC-07 | Encrypt sensitive fields | Tested (2FA secret, recovery codes) | `User` casts | `PanelAccessTest` |
| CMS-06 | Site settings for Admin/Owner only | Tested | `SettingPolicy` | `StaffManagementTest` |
| WEB-08 | No invented facts / DEMO badge | Tested | Layout, `SettingSeeder` | `ExampleTest`, `StaffManagementTest` |
| PEND-01–14 | Pending decisions visible in admin | Implemented | `SettingSeeder`, Settings screen | `StaffManagementTest` |
| DEC-02 / INV-02 | Physical room assigned at booking | Tested | `PlaceBooking` | `PlaceBookingTest` |
| INV-01 | Types, rooms, seasonal rates, blocks | Tested (rate plans, coupons, taxes deferred to M4) | Models, admin screens, `AccommodationSeeder` (client inventory), `SetRoomCount` ("Number of rooms") | `InventoryTest`, `InventoryAdminTest`, `AccommodationSeederTest`, `RoomCountTest` |
| INV-03 | One active claim per room night | Tested | `room_nights_one_active_claim` | `InventoryTest`, `LastRoomRaceTest` |
| INV-04 | Exclusion constraint on assignments | Tested | `booking_rooms_no_overlap` | `InventoryTest` |
| INV-05 | Maintenance / owner blocks | Tested | `BlockRoom`, Room blocks screen | `InventoryTest`, `InventoryAdminTest` |
| INV-06 | Re-check inside the transaction | Tested | `PlaceBooking` savepoint retry | `LastRoomRaceTest` |
| INV-07 | Audited reassignment with reason | Tested (portal/housekeeping hooks in M7/M8) | `ReassignRoom` | `InventoryTest` |
| INV-08 | Delete room types that were never booked (tick boxes in the list, or from the edit page); booked types are kept — client request 28 Nov 2026 | Tested | `DeleteRoomTypes`, `AccommodationTypePolicy` | `RoomTypeDeletionTest`, `InventoryAdminTest` |
| INV-09 | One page (Bookings › Prices & room closures) to change a room type's price for a period or from today until changed, and to close a room for a period or reopen it from a night — client request 3 Dec 2026 | Tested | `PricesAndRoomClosures`, `ChangeRoomTypePrice`, `ReopenRoom`, `BlockRoom` | `PricesAndClosuresTest` |
| BOOK-01 | One engine for all sources | Implemented (callers arrive in M4–M6, M12) | `PlaceBooking`, `BookingSource` | `PlaceBookingTest` |
| BOOK-02 | Multi-room bookings | Partly: engine supports several rooms per booking (tested); no screen books more than one room, and discounts/coupons are NOT built (final verification) | `BookingRequest` | `PlaceBookingTest` |
| BOOK-03 | Valid transitions + history | Tested | `BookingStateMachine` | `BookingStateMachineTest` |
| BOOK-04 | Every hold expires; released every minute | Tested | `ReleaseExpiredHolds`, scheduler, DB CHECK | `BookingStateMachineTest` |
| BOOK-05 | Source + external reference recorded | Implemented | `bookings` columns | — |
| WEB-06 | Prices from the rate engine | Tested | `RateCalculator`, public room pages | `InventoryTest`, `PublicSiteTest` |
| §5.1 | All 20 public pages | Tested | `routes/web.php`, `resources/views/site` | `PublicSiteTest` |
| WEB-01 | Mobile-first, configurable branding | Implemented (brand tokens in `app.css`; Lodge@Nyala theme for the admin and staff panels in `resources/css/filament/admin/theme.css` + `App\Support\PanelTheme`) | Layout, panel providers | Manual 375 px check; `PanelAccessTest` (WEB-01 panel branding) |
| WEB-02 | WCAG 2.1 AA, Lighthouse ≥ 90 | Partly: automated heading/label/alt/contrast checks pass (M13); Lighthouse not run, no screen-reader test | Layout, forms | — |
| WEB-03 | Responsive images; page and service photo galleries | Tested | `HasWebImages` conversions + srcset | `SpaPageTest`, `RoomHeaderPhotoTest` |
| WEB-04 | SEO, OG, sitemap, structured data | Tested | Layout, `SitemapController` | `PublicSiteTest` |
| WEB-05 | Old-URL redirects | Tested | `RedirectController`, Redirects screen | `RedirectAndMediaTest` |
| WEB-07 | Grading only with evidence | Tested | `SiteContent::gradingStars` | `PublicSiteTest` |
| WEB-08 | No invented facts, DEMO badges | Tested | Seeders, badges | `PublicSiteTest` |
| WEB-09 | Clear result screens; "Book this Room" on room pages searches that room first ("Your Room is Available" + other rooms, or "unavailable" + other rooms, or no rooms) — client request 29 Nov 2026 | Partly (payment results in M4) | Views, `AvailabilitySearchRequest::wantedRoomType` | `EnquiryTest` |
| WEB-10 | Enquiry fallback form + WhatsApp | Tested | `ContactController`, `BookingEnquiryController` | `EnquiryTest` |
| CMS-01–05 | Pages, news workflow, preview, homepage posts | Tested (preview = "View" link on published pages; draft preview in M13) | Website screens, `PostWorkflow` | `WebsiteAdminTest`, `PublicSiteTest` |
| OBK-03 | Terms required, marketing consent separate | Tested | `/book`, contact form | `EnquiryTest` |
| BOOK-06 | Returning guests reuse their profile; every booking collects ID/passport, country of residence, tax number (private) or company details with VAT number (client requirement) | Tested | `CreateReservation`, `Guest` hashes, `GuestDetails`, `GuestDetailsFields`, `BillTo` | `OnlineBookingTest`, `GuestDetailsTest`, `QuotationsTest` |
| SEC-07 | Encrypted guest contact details | Tested | `Guest` casts + lookup hashes | `OnlineBookingTest`, `FinanceAdminTest` |
| OBK-01/02 | Price summary; Instant EFT first | Tested | `/book`, `PaymentMethod::onlineOrder` | `OnlineBookingTest` |
| OBK-04 | Proof of EFT never "paid" | Tested | `PaymentLedger` | `PaymentsTest` |
| PAY-01 | Separate document types; Quotations section (quotes priced from room types, extras and services such as spa and day passes; view, download, email, WhatsApp; book a quotation, PAY-04) | Tested | Finance models, `QuoteBuilder`, `QuotationDelivery`, `QuotationResource`, `BookQuotation` | `PaymentsTest`, `QuotationsTest` |
| PAY-02 | Sequential numbering (LN-), branded one-page PDFs with logo and terms; reception QR and PAID/UNPAID stamp (verify-online QR removed, client decision); Invoices section (view, search, issue against bookings, email, WhatsApp); invoice emailed and SMS sent on payment | Tested | `DocumentNumberer`, `DocumentPdf`, `InvoiceDelivery`, `IssueBookingInvoice`, `InvoiceResource` | `PaymentsTest`, `OnlineBookingTest`, `InvoicesTest`, `DocumentLayoutTest`, `ReferenceNumbersTest` |
| PAY-03 | Issued documents immutable | Tested | `IsIssuedDocument` | `PaymentsTest` |
| PAY-04 | Quotation → invoice | Tested | `DocumentIssuer::convertQuotation` | `PaymentsTest` |
| PAY-05 | Gateway interface + fake driver | Tested (real provider pending PEND-07) | `PaymentGateway`, `FakeGateway` | `OnlineBookingTest` |
| PAY-06 | Signatures, duplicates, out-of-order | Tested | `WebhookProcessor` | `PaymentsTest` |
| PAY-07 | Manual EFT verified by authorised staff | Tested | `VerifyEftPayment` | `PaymentsTest`, `FinanceAdminTest` |
| PAY-08 / DEC-06 | Dual-approval refunds | Tested (code + DB) | `RefundWorkflow`, CHECK | `PaymentsTest`, `FinanceAdminTest` |
| PAY-09 | No card data stored | Implemented (hosted page only) | Gateway design | — |
| PAY-10 | Exceptions queue, reconciliation | Partly: exceptions queue built; reconciliation CSV export NOT built (final verification) | Payments screen | `PaymentsTest` |
| PAY-11 | Discounts on invoices and quotations (percentage or amount, before VAT; carried into bookings from quotes) — client request 28 Nov 2026 | Tested | `Discount`, `DiscountFields`, `DocumentIssuer::amounts`, `IssueBookingInvoice`, `CreateReservation` | `DiscountsTest` |
| PEND-02 | Late EFT path | Tested | `ReinstateBooking`, exception flag | `PaymentsTest` |
| PEND-06 | Owner-only overrides | Tested | `BookingPolicy::confirmWithoutPayment` | `FinanceAdminTest` |
| WA-04/05 | Unpaid invoice, confirm on verified payment | Tested (WhatsApp sending in M6) | Mails, `PaymentLedger` | `OnlineBookingTest` |
| REC-01 | Reception dashboard | Tested | `ReceptionStats`, arrivals/departures/in-house widgets | `ReceptionScreensTest` |
| REC-02 | Room-by-date calendar | Tested | `RoomCalendar`, Room calendar page | `ReceptionTest`, `ReceptionScreensTest` |
| REC-03 | Bookings, check-in/out, extend, move, charges, payments | Tested (mid-stay room move later) | `CheckIn`, `CheckOut`, `ExtendStay`, `AddCharge`, `ReassignRoom` | `ReceptionTest`, `ReceptionScreensTest`, `FinanceAdminTest` |
| REC-04 | Guest register, configurable fields | Tested (required fields VERIFY) | `GuestRegisterEntry`, `register.required_fields` | `ReceptionTest` |
| REC-05 | Key, items, complaints log | Tested | `FrontDeskLog`, front-desk log tab | `ReceptionTest`, `ReceptionScreensTest` |
| REC-06/07 | Document QR scanner, opaque revocable codes; every invoice, quotation, receipt and credit note has its own office QR that opens that document | Tested | `ResolveReceptionCode`, Scan document page, PDF QR, `office_code` columns | `ReceptionTest`, `ReceptionScreensTest` |
| OFF-01..03 | Offline read-only contingency | Implemented as printed sheet (OFF-03) | Arrivals sheet page | `ReceptionScreensTest` |
| MSG-01 | Provider interfaces, log drivers | Tested | `MessageProvider`, `LogProvider` | `MessengerTest` |
| MSG-02 | Templates, versions, idempotency | Tested | `MessageTemplate`, `Messenger` | `MessengerTest`, `PriceListTest` |
| MSG-03 | Automations | Tested (staff/owner notices M8/M11; reception email on every confirmed booking) | `BookingMessages`, `RunMessageAutomations`, `NotifyReceptionOfConfirmedBooking` | `AutomationsTest`, `PriceListTest`, `InvoicesTest` (MSG-03) |
| MSG-04 | Consent and opt-outs | Tested (inbound STOP needs a provider) | `Messenger::decide`, guest opt-outs | `MessengerTest` |
| MSG-05 | Status, retries, resend | Tested | `SendMessage` job, Resend action | `MessengerTest` |
| MSG-06 | Monthly cap, 80% alert, critical bypass | Tested | `SpendGuard` | `MessengerTest` |
| MSG-07 | Private one-to-one messages between anyone with a staff login (staff and admin panels), with PDF and picture attachments only (5 × 10 MB); text encrypted; attachments private to the two people; only the two people can read; unread badges; email notice without the text, once until read | Tested | `StaffMessages`, `StaffMessagePolicy`, `Messages` pages, `StaffMessageAttachmentController` | `StaffMessagesTest` |
| DASH-01 | Staff dashboard: today's shift, clock-in, doing now, tasks today, unread messages and links, instead of the welcome/sign-out card | Tested | `MyDay` widget | `StaffMessagesTest` (DASH-01) |
| WA-01..03 | Secure expiring price lists, live prices, no hold | Tested | `CreatePriceList`, `/p/{token}` | `PriceListTest` |
| PHONE-01 | International phone input: searchable country list with flag and calling code (ZA default), leading 0 and duplicate code removed, country detected from an international number, validated with libphonenumber, saved in E.164, live wa.me link with Copy and Open WhatsApp; reused on all staff phone fields; numbers on file left unchanged | Tested | `PhoneNumbers`, `PhoneInput` | `WhatsAppLinksTest` |
| PHONE-02 | Guest links in WhatsApp messages are tappable: link on its own line, https on an https site, warning when made on a copy guests cannot reach (laptop) | Tested | `GuestLinks`, `CreatePriceList`, `InvoiceDelivery`, `QuotationDelivery` | `WhatsAppLinksTest` |
| MAIL-01 | Email Centre receive and read: IMAP sync with folder discovery, UID tracking, threading, guest matching, encrypted storage, safe HTML and attachments, shared inbox page with search, Mailbox settings with Test connection, mailbox permissions | Tested (fake mail server; laptop connected to the Gmail test mailbox) | `MailboxSync`, `MessageStore`, `FolderDiscovery`, `Inbox`, `MailboxAccess`, `EmailCentre` page, `MailboxResource`, `MailCentreController` | `MailSyncTest`, `EmailCentrePageTest` |
| MAIL-02 | Email Centre write and reply: new, reply, reply all, forward (with original attachments), uploads, drafts, signature, email templates (MessageTemplate channel email), sent through the mailbox SMTP, kept in Sent at once, SentEmail and activity log, APPEND copy except Gmail, test allow-list; archive, delete to Trash, restore/not spam, star, read/unread pushed to the server on the next check | Tested (fake SMTP and mail server; one real send to the test mailbox) | `SendEmail`, `Composer`, `EmailText`, `MailboxChanges`, `MailTransports`, `EmailCentre` page, `ListMessageTemplates` | `EmailWritingTest` |
| MAIL-03 | Email Centre guest panel: sender or linked guest, their bookings, quotations and invoices; link/unlink a guest (name or exact email search) or booking; new guest from the sender (no duplicate when one guest has the address); New booking / New quotation prefilled from the email and linked back; invoice and quotation PDFs attached to replies | Tested | `ConversationLinks`, `StartsFromEmail`, `SendEmail` (documents), `EmailCentre` page | `GuestPanelTest` |
| MAIL-04 | Email Centre teamwork: give a conversation to someone who may open the mailbox, Take it, status (open, waiting for guest, done; a new guest email reopens), filters Me / Nobody / status, encrypted internal notes, tasks from an email (Task source email, linked back), "someone else is writing a reply" warning, notes and history from the activity log | Tested | `Teamwork`, `TaskManager::create` (source), `Inbox` filters, `EmailCentre` page | `TeamworkTest` |
| MAIL-05 | Email Centre instant delivery: `mail:listen` keeps IMAP IDLE open on the Inbox, checks it the moment mail arrives, retries lost connections (5 s doubling to 5 min), leaves servers without IDLE to the 2-minute check; Reverb private channel per mailbox (only those who may open it) refreshes open pages, with IDs and counts only; off unless BROADCAST_CONNECTION=reverb | Tested (fake server; real IDLE run against the test mailbox) | `MailListener`, `mail:listen`, `MailboxUpdated`, `AnnounceNewMail`, `routes/channels.php`, `config/filament.php` | `InstantDeliveryTest` |
| MAIL-06 | Email Centre AI assistant, off by default: Summarise, Sort (label, urgent, suggested template), Pick out details (pre-fill booking/quotation), Draft a reply (opens in the editor, never sent by AI), Improve wording; Administrator switch, encrypted API key, models and monthly cap in US cents (SpendGuard: owner alert at 80%, stop at 100%); facts from the app only; email text as marked untrusted data, long numbers removed, no attachments, no tools; optional sorting of new mail | Tested (fake AI driver and faked HTTP; no real calls) | `MailAssistant`, `AiAssistant` (`AnthropicAssistant`, `FakeAssistant`, `NullAssistant`), `AiSettings`, `SpendGuard`, `AiCall`, `SortNewMail`, `AiAssistantSettings` page | `AiAssistantTest` |
| TV-01 … TV-22 | Smart TV guest screen (FINAL_SPECIFICATION §19B): devices, pairing, device API with room isolation, home screen and greeting, heartbeat, modes and maintenance PIN, YouTube, install guide, requests, messages, food orders, My Stay, checkout and farewell, feedback, announcements, privacy reset, dashboard and compatibility table, info/Wi-Fi/promotions, offline, security, Android base | TV-01 … TV-06 Laravel side built (Step 1, 3 Dec 2026); Android app first version (pairing, welcome screen, heartbeat) built and run on the real KM7 Plus 4 Dec 2026; TV-07 … TV-09 (modes, maintenance PIN, YouTube, install guide `docs/smart-tv/INSTALL.md`) built 4 Dec 2026, Launcher/Managed untested on a box; TV-10 TV-11 (requests, messages) built 4 Dec 2026 and tried on the KM7 Plus; TV-19 Wi-Fi and Lodge Info screens built 4 Dec 2026 and working on the KM7 Plus, News & Events tile from the website's posts built 4 Dec 2026 (TV promotions targeting rooms not started); TV-13 My Stay built 4 Dec 2026; TV-07 admin shows the selected mode as Working only when the TV proves it (4 Dec 2026), KM7 Plus Home priority surveyed (INSTALL.md); TV-20 offline screen with the kept app list built 4 Dec 2026 (reception number PENDING); TV-12, TV-14 … TV-18, TV-21 not started | `ARCHITECTURE.md` › TV integration map, Smart TV devices and pairing | `tests/Feature/SmartTv/TvDevicesTest.php` (TV-02 pairing, expiry, wrong secret, roles, rate limit; TV-03 device auth, disabled, revoked, HTTPS; TV-03 TV-05 room isolation; TV-05 greeting styles, empty room, room move, checkout; TV-06 heartbeat; TV-04 settings page; TV-07 selected mode working only once reported); `tests/Feature/SmartTv/TvLauncherTest.php` (TV-08 apps, order, rooms switched off, package check; TV-07 PIN locked until set, right/wrong PIN, 15-minute lock per TV, only Administrator/Owner set it, hash kept out of history, PIN format); `tests/Feature/SmartTv/TvRequestsTest.php` (TV-10 DEMO menu, idempotency, quantity cap, cleaning task and statuses, ended/wrong stay, switched-off item, rate limit, menu roles, reception list; TV-11 messages, unread count, conversation isolation); `tests/Feature/SmartTv/TvStayTest.php` (TV-13 dates, nights left, bill, pay code opens the room portal, hidden when settled, statement emailed once per press and cooldown, more nights / late checkout go to reception without changing the booking, no stay or old stay key refused); `tests/Feature/SmartTv/TvNewsTest.php` (TV-19 News: same posts as the website without drafts, future or DEMO posts, event time and place, text to headings/paragraphs/bullets with scripts, links and images dropped, tile hidden while empty); `tests/Feature/SmartTv/TvInfoTest.php` (TV-19 auth, Wi-Fi saved from TV settings with QR rows, password kept when left empty and out of the history, Wi-Fi tile hidden until set, info leaves unset fields and DEMO amenities out); Android repo `lodge-nyala-tv`: `HttpTvRepositoryTest` (TV-02 pairing, TV-03 token, revoked, disabled) and `TvControllerTest` (TV-02 code and expiry, TV-03 revoke and disable, TV-04 offline, TV-06 heartbeat timing, TV-20 offline copy after a restart without guest data), `GuestServicesTest` (TV-10 "Sent" only after the server confirms, retry keeps its key, no stay, refusal; TV-11 send, retry, empty message) |
| WA-06 | Document links by WhatsApp, PDFs by email | Tested | Booking messages + mails | `AutomationsTest` |
| CHK-03 | Farewell once, room Dirty, one checkout clean | Tested | `CheckOut`, `CreateTurnoverTasks` | `AutomationsTest`, `HousekeepingTest` |
| CHK-01/02 | Checkout balance gate, owner override, portal checkout | Tested | `CheckOut::byGuest`, portal Bill page | `ReceptionTest`, `PortalStayTest` |
| SEC-08 | Upload checks, EXIF stripped | Tested (MIME + size + EXIF; antivirus interface pending) | `StripImageMetadata` | `RedirectAndMediaTest` |
| GST-01 | Room QR identifies the room, replaceable | Tested | `Room::portalUrl`, `PortalAccess::rotateRoomQr`, Rooms › Room QR | `PortalAccessTest`, `PortalStaffScreensTest` |
| GST-02 | SMS code, anti-enumeration, expiry, attempts, send limits | Tested | `PortalAccess::requestCode/verifyCode`, rate limiters | `PortalAccessTest` |
| GST-03 | Code unreadable by staff; reception link after ID check | Tested | `PortalAccess::sendCode`, `receptionLink` | `PortalAccessTest`, `PortalStaffScreensTest` |
| GST-04 | Booker adds/removes other guests' phones | Tested | Portal › Other guests | `PortalAccessTest` |
| GST-05 | Signed portal link in welcome message | Tested | `PortalAccess::linkFor`, `portal_welcome` template | `PortalAccessTest` |
| GST-06 | Session scoped to stay; ends on checkout, move, QR change, revoke | Tested | `PortalAccess::currentStay`, `EnsurePortalStay` | `PortalAccessTest` |
| GST-07 | Requests, room service, messages, bill, reviews | Tested | `GuestRequests`, `ModerateReview`, portal pages | `PortalStayTest`, `PortalStaffScreensTest` |
| GST-08 | Reception inbox, alert, escalation | Tested | Guest requests/messages resources, `StaffAlertCentre` (was `GuestPortalAlert`), `EscalateGuestRequests` | `PortalStayTest`, `PortalStaffScreensTest` |
| CHK-04 | Turnover idempotent on retry | Tested | `CreateTurnoverTasks`, `TaskManager::createOnce` | `HousekeepingTest` |
| HK-01 | Task types | Implemented | `TaskType` | `HousekeepingTest` |
| HK-02 | Assignee, checklist, evidence, photos | Tested | `TaskManager::complete`, My tasks | `HousekeepingTest`, `HousekeepingScreensTest` |
| HK-03 | Reception assigns housekeeping; owner/manager assign maintenance | Tested | `TaskPolicy::assignType` | `HousekeepingTest`, `HousekeepingScreensTest` |
| HK-04 | Monday deep clean with spec checklist | Tested | `GenerateDeepCleans`, `TaskChecklistSeeder` | `HousekeepingTest` |
| HK-05 | Scored inspections, rework, re-inspection | Tested (scale PENDING PEND-15) | `Inspections::record` | `HousekeepingTest`, `HousekeepingScreensTest` |
| HK-06 | Ready only after clean + inspection, owner override | Tested | `Inspections`, Room status board | `HousekeepingTest`, `HousekeepingScreensTest` |
| HK-07 | Cleaning effort per room type | Implemented (used by rosters in M9) | `CleaningEstimate` | — |
| HK-08 | Faults, preventive schedules, equipment history, warranties, costs; any task repeating every N days, weeks or months | Tested | `TaskManager::reportFault`, `TaskManager::createRecurring`, `RunMaintenanceSchedules`, `RepeatUnit`, Equipment | `HousekeepingTest`, `HousekeepingScreensTest`, `RecurringTasksTest` |
| HK-09 | Stock ledger, low-stock alerts | Tested | `StockLedger` | `HousekeepingTest`, `HousekeepingScreensTest` |
| HK-10 | Restricted lost-property log | Tested | `LostPropertyItemPolicy` | `HousekeepingTest` |
| EMP-01 | Profiles, self-completed, approved | Tested | `EmployeeProfiles`, Employees, My details | `PeopleTest`, `PeopleScreensTest` |
| EMP-02 | Rosters, leave, holidays, changes, cover | Tested | `Roster`, `LeaveManager`, roster screens | `AttendanceTest`, `PeopleTest`, `PeopleScreensTest` |
| EMP-03 | Staff see only their own; owner/managers see all | Tested | `PeopleRecordPolicy`, My shifts/leave/attendance | `PeopleTest`, `PeopleScreensTest` |
| EMP-04 | Off duty never absent; no non-urgent notices | Tested | `AttendanceCalculator`, `StaffAlert::via` | `AttendanceTest` |
| ATT-01 | AttendanceSource: CSV, manual, Hikvision | Tested (Hikvision stub until POC) | `CsvAttendanceSource`, `PunchRecorder::manual`, `HikvisionAttendanceSource` | `AttendanceTest` |
| ATT-02 | Raw punches separate, idempotent import | Tested | `PunchRecorder::import`, `AttendancePunch::dedupKey` | `AttendanceTest`, `PeopleScreensTest` |
| ATT-03 | Statuses and clock windows per shift | Tested | `AttendanceCalculator`, `Shift::windowOn` | `AttendanceTest` |
| ATT-04 | Corrections with permission, reason, audit | Tested | `AttendanceCorrections` | `AttendanceTest`, `PeopleScreensTest` |
| ATT-05 | Monthly payroll-ready CSV | Tested | `AttendanceExport` | `AttendanceTest` |
| ATT-06 | Hikvision POC document | Written (device test not done) | `docs/HIKVISION_POC.md` | — |
| LSR-01 | Bookable services catalogue; spa price list and Leisure Facilities page (day visit, VIP areas) with photos | Tested | `Service`, Services screen, `PageController`, `site/page.blade.php` | `LeisureTest`, `LeisureScreensTest`, `SpaPageTest`, `LeisureFacilitiesPageTest` |
| LSR-02 | Slots, capacity, hours, notice, cancellation, payment | Tested (online public payment later) | `ServiceAvailability`, `ServiceBookings` | `LeisureTest`, `LeisureScreensTest` |
| LSR-03 | Spa needs therapist + room | Tested | `ServiceBookings::hold`, exclusion constraint | `LeisureTest` |
| LSR-04 | Menus, allergens, order cut-offs, kitchen tickets | Tested | `MenuCategoryRule`, `KitchenTickets`, Kitchen screen | `LeisureTest`, `LeisureScreensTest` |
| LSR-05 | In-house charge to folio | Tested | `ServiceBookings::complete`, portal Book | `LeisureTest`, `LeisureScreensTest` |
| LSR-06 | Optional extras behind flags | Tested (indemnity only; others not built) | `Features` | `LeisureTest` |
| REP-01 | Owner dashboard metrics | Tested | `ReportMetrics`, Owner dashboard | `ReportsTest` |
| REP-02 | Documented formulas, date basis, statuses kept apart | Tested | `docs/REPORT_METRICS.md`, `ReportMetrics` | `ReportsTest` |
| REP-03 | 17:00 snapshot, email, push, delivery log, retries | Tested (push = log driver) | `DailyReports`, `reports:daily`, `DailyReportMail` | `ReportsTest` |
| REP-04 | Report archive, optional day close | Tested | Daily reports, `DailyReports::freeze` | `ReportsTest` |
| REP-05 | Escalation independent of the daily report | Tested | `portal:escalate` schedule | `ReportsTest`, `PortalStayTest` |
| REP-06 | Conversion, sources, campaigns; no benchmarks | Tested | `CaptureCampaign`, `ReportMetrics::marketing` | `ReportsTest`, `CampaignTrackingTest` |
| CHN-01 | ChannelManager interface, null driver | Tested | `ChannelManager`, `NullChannelManager`, `ChannelDrivers` | `ChannelsTest` |
| CHN-02 | Limited iCal import/export, labelled | Tested (automatic fetch off) | `IcalCalendar`, `ChannelSync::importIcal`, `/ical/{token}.ics` | `ChannelsTest` |
| CHN-03 | OTA room auto-assigned or exception queue + alert | Tested | `ImportChannelReservation`, Channel problems | `ChannelsTest` |
| CHN-04 | Stale warnings, scheduled sync, no false sync claims | Tested | `ChannelSync`, `Channel::isStale`, `channels:sync` | `ChannelsTest` |
| SEC-02 | Server-side checks; denied attempts logged | Tested | Policies, `AccessDeniedLogger` | `PrivacyAndSecurityTest` |
| SEC-08 | Upload scanning interface, never shown as active | Tested | `FileScanner`, `NullFileScanner`, `ScanUploadedFile` | `PrivacyAndSecurityTest` |
| PRIV-01 | Access to sensitive records logged | Tested | Data export / refused-access logging | `PrivacyAndSecurityTest` |
| PRIV-03 | Retention per data type, legal hold, anonymisation, nothing deleted until approved | Tested | `GuestPrivacy`, `RetentionReview`, `privacy:retention` | `PrivacyAndSecurityTest` |
| PRIV-05 | Encrypted backups, tested restore | Tested (restore run 21 Nov 2026) | `config/backup.php`, `backup:restore-test` | docs/BACKUP_RESTORE.md |
| ACC-10 | No demo/fake drivers in production; PENDING flagged | Tested | `ProductionReadiness`, `app:production-check` | `PrivacyAndSecurityTest` |
| OBK-02 | Payment methods in configured order, Instant EFT first | Tested | `PaymentMethod::forWebsite`, booking page | `OnlineBookingTest` |
| PRIV-02 | Consent records, opt-outs respected by automations | Tested | `Messenger::decide`, guest opt-outs, marketing consent | `MessengerTest`, `OnlineBookingTest` |
| PRIV-04 | Compliance VERIFY list | Documented | `docs/COMPLIANCE_TODO.md` | — |
| GST-09 | RECOMMENDED: pre-check-in link, preferences with consent | NOT built (recommended item) | — | — |
| SEC-06 | Only an Owner can give or remove the Owner role | Tested (final verification fix) | `SyncStaffRoles`, staff form | `VerificationFixesTest` |
| SEC-07 | Booking and enquiry contact details encrypted, kept out of the audit log | Tested (final verification fix) | `Booking`/`Enquiry` casts, migration `2026_12_02_100000` | `VerificationFixesTest` |
| WFM-01 | Employee name parts, birthday, address, photo (private), profile completion | Tested | `Employee`, `EmployeeProfiles`, `MyProfile`, `EmployeePhotoController` | `WorkforceScheduleTest`, `WorkforceDutiesTest` |
| WFM-02 | Invite staff to sign in without default passwords | Tested | `StaffAccounts::invite` | `WorkforceScheduleTest` |
| WFM-03 | Seven supplied employees, departments and timetables (drafts) | Tested | `WorkforceSeeder` | `WorkforceScheduleTest` |
| WFM-04/05 | Work schedules: draft, preview, publish, recurrence, temporary periods, copy, breaks | Tested | `WorkSchedules`, `WorkScheduleResource` | `WorkforceScheduleTest` |
| WFM-06/07 | Presence-only attendance, early leave, monthly summary and register with CSV | Tested | `AttendanceCalculator`, `AttendanceSummary`, `AttendanceRegister` | `AttendanceSummaryTest` |
| WFM-08 | Task catalogue (categories, definitions) linked to tasks; photo evidence where required | Tested | `TaskDefinitionResource`, `TaskManager::complete` | `WorkforceDutiesTest` |
| WFM-09 | Warning when giving work to someone not scheduled that day | Tested | `Roster::availabilityNote`, `TaskResource` | `WorkforceDutiesTest` |
| WFM-10 | Paused, blocked, awaiting materials | Tested | `TaskStatus`, `TaskManager::setProgress`, "Can't continue" | `WorkforceDutiesTest` |
| WFM-11 | Recurring duties, daily generation (idempotent), "when off" rules | Tested | `DutyAssignment`, `DutyScheduler`, `workforce:generate-duties` | `WorkforceDutiesTest` |
| WFM-12 | Room responsibility groups route room cleans to the responsible person on duty | Tested | `RoomResponsibilities`, `TaskManager::createOnce` | `WorkforceDutiesTest` |
| WFM-13 | Hand-overs and the Sunday/Monday swap (management only) | Tested | `DutyHandovers`, Duties screen | `WorkforceDutiesTest` |
| WFM-14 | 19 maintenance checks, room features, per-check results | Tested | `WorkforceCatalogueSeeder`, `TaskDefinition::checklistItems`, `checklist_results` | `WorkforceDutiesTest` |
| WFM-15 | "What I Am Doing": start, pause, resume, finish, one at a time, task linking, long-running alerts; never attendance | Tested | `WorkActivities`, `workforce:flag-long-activities` | `WorkforceDutiesTest` |
| WFM-16 | Staff home screen on a phone | Tested (Livewire) | `WhatIAmDoing` | `WorkforceDutiesTest` |
| WFM-17 | Live workforce board for management | Tested (Livewire) | `WorkforceToday` | `WorkforceDutiesTest` |
| WFM-18 | Activity and attendance reports with CSV | Tested (Livewire) | `WorkActivityResource`, `AttendanceRegister` | `WorkforceDutiesTest`, `AttendanceSummaryTest` |
| WFM-19 | Notifications: new duties, hand-overs, long-running activities, blocked tasks | Tested | `StaffAlert` via `DutyHandovers`, `WorkActivities`, `TaskManager` | `WorkforceDutiesTest` |
| WFM-20 | Per-employee work page for management: doing now, coming up (tasks, duties), history; edit open tasks | Tested | `EmployeeWork`, `TaskManager::edit`, `TaskManager::addNote` | `EmployeeWorkTest` |
| WFM-21 | Worker's My tasks: Today / Coming up / Done, recurring duties listed and marked, today's duty tasks made on opening, status updates (working on it, paused, blocked, waiting for materials) | Tested | `ListMyTasks`, `MyTaskResource`, `DutyScheduler::generateForEmployee`, `TaskManager::setProgress` | `WorkforceDutiesTest` (WFM-21) |
| WFM-22 | Published timetables editable (days, times, lunch, name, notes, repeat, earlier start) from a chosen date; earlier days kept; past changes re-work attendance | Tested | `WorkSchedules::revise`, `EditWorkSchedule` | `WorkforceScheduleTest` (WFM-22) |
| WFM-23 | One-tap status on each recurring duty's task for today (Start, Finished, Already done / Room already clean, Update status); "found already done" shown to managers on Workforce today, Work page and Tasks | Tested | `ListMyTasks`, `TaskManager::markAlreadyDone`, `WorkforceToday` | `WorkforceDutiesTest` (WFM-23) |
| LIST-01 | Every list sortable and searchable by real, unencrypted fields | Tested | `TableColumnDefaults` | `ListScreensTest` |
| LIST-02 | Tick-box delete where safe; financial, legal and history records never deleted | Tested | `BulkDelete`, policies | `ListScreensTest` |
| LIST-03 | Attendance register by day, week and month | Tested | `AttendanceRegister`, `AttendanceSummary::forPeriod` | `AttendanceSummaryTest`, `ListScreensTest` |
| NOTIF-01 | Sound alerts for staff (guest, urgent, booking, email, payment, kitchen, task, message, schedule) | Tested | `StaffAlerts`, `StaffAlertCentre`, `filament/partials/alert-sounds`, `sound-switch` | `tests/Feature/Notifications/StaffAlertsTest.php`, `PortalStaffScreensTest` |
| APP-01 | Installable staff app with the Lodge@Nyala icon, offered on the sign-in pages, opening the right dashboard | Tested | `AppStartController`, `public/app.webmanifest`, `public/sw.js`, `filament/partials/app-head`, `install-app` | `tests/Feature/App/InstallableAppTest.php` |
| MP-01 | Staff API sign-in with 2FA, one revocable token per device, own device list, admin sign-out of any device | Tested | `SignInStaffDevice`, `RevokeStaffDevice`, `StaffTwoFactor`, `AuthenticateStaffDevice`, `Api/Staff/AuthController`, `Api/Staff/DeviceController`, `StaffDeviceResource` (admin), `routes/api.php` (`api/staff/v1`) | `tests/Feature/StaffApi/StaffSignInTest.php` (sign-in, hash only, equal refusals, rate limit, 2FA code once and recovery code once, setup required, sign-out / deactivate / admin revoke, admin-only page, push token encrypted, other's device refused) |
| MP-02 | Staff API: own tasks, staff messages, day card, alerts per device | Tested | `MyTasks`, `MyDay`, `DeviceAlerts` (shared with the staff page and home card), `TaskManager`, `StaffMessages`, `Api/Staff/TaskController`, `MessageController`, `MyDayController`, `bootstrap/app.php` (error shape) | `tests/Feature/StaffApi/StaffWorkTest.php` (task lists, start and finish with evidence and inspection, blocked needs a note, someone else's task refused, messages unread then read, unknown person 404, day card, alerts once per device) |
| MP-03 | Live update signals for the staff apps over Reverb | Tested | `StaffUpdated`, `StaffRealtime` (Task saved / StaffMessage created hooks in `AppServiceProvider`), `routes/api.php` (`api/staff/v1/broadcasting/auth`), `routes/channels.php` | `tests/Feature/StaffApi/StaffRealtimeTest.php` (own channel only, token required, old and new assignee told, both people told about a message, nothing without Reverb, outage logged and change kept) |
| MP-04 | Phone push for the staff app behind `PushNotifier`, log driver until approved | Tested | `AppPushSender`, `LogAppPushSender`, `StaffAppPushNotifier`, `CombinedPushNotifier` (bound in `AppServiceProvider`), `UpdateStaffDevice`, `SignInStaffDevice`, `PushAlerts` | `tests/Feature/StaffApi/StaffAppPushTest.php` (active devices with push only, rejected token forgotten and "Not delivered" noted, starts from what is already waiting, nothing sent on the log driver); `PushAlertsTest`, `ReportsTest` (log driver still skipped) |
| MP-04 (PEND-19) | Firebase Cloud Messaging driver for the staff app | Tested | `FcmAppPushSender`, `services.fcm`, `AppServiceProvider` binding, `ProductionReadiness` | `tests/Feature/StaffApi/StaffAppFcmTest.php` (signed Google sign-in and cached token, payload and priorities, unknown phone token, token refresh on 401, refusals without key material, Firebase only with a usable key) |
| MP-05 | Delta sync, tombstones, idempotent retries and conflict answers for the staff apps | Tested | `IdempotentRequests` middleware, `ApiIdempotencyKey`, `StaffSync`, `StaffSyncRemoval` (Task saved/deleted hooks in `AppServiceProvider`), `TaskController` (`since`, `If-Match`), `MessageController::thread` (`since`), `StaffSyncRefused`, `model:prune` schedule | `tests/Feature/StaffApi/StaffSyncTest.php` (done once and replayed, reused key refused, refused write not kept, in progress, malformed key, keys per person, task delta with removals, removal cleared on return and noted on delete, full reload when too old, conversation delta with read receipts, 409 with current copy, no copy of someone else's task) |
| NOTIF-02 | Push alerts to staff devices while the app is closed | Tested | `PushAlerts`, `WebPushNotifier`, `PushSubscriptionController`, `alerts:push`, `public/sw.js` | `tests/Feature/Notifications/PushAlertsTest.php` |
