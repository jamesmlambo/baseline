# Pending client decisions

Seeded from `FINAL_SPECIFICATION.md` §3.2. Items with a setting show up in **Admin › Settings › System settings** with a warning until the client decides.

| Ref | Decision needed | Setting key(s) | Current build behaviour |
|---|---|---|---|
| PEND-01 | Hold durations | `booking.hold_minutes_online` (30, development default), `booking.hold_hours_manual_eft` (empty) | Every hold must have an expiry (enforced in the database). Online holds use the 30-minute development default; callers can pass a specific expiry. Expired holds are released every minute. |
| PEND-02 | Late EFT after a hold expires | — | Payment is flagged "Needs attention". A Manager/Owner can **Reinstate** (only if the room or another of its type is free), otherwise refund. |
| PEND-05b | Deposit needed to confirm | `payments.deposit_percent` (100, dev default) | Full payment confirms. Change to e.g. 50 for a deposit. |
| PEND-03 | Card vs ordinary EFT order | `payments.method_order` | Instant EFT → Card → EFT, configurable. **Decided 24 Nov 2026:** bookings from WhatsApp (price-list links, or source "WhatsApp") are paid by bank transfer only. |
| PEND-04 | Rooms, rates, contact details, guest-portal info, room-service menu | `contact.*`, `portal.*` (empty) | Nothing invented. Public site shows a DEMO banner; empty portal info is hidden; demo menu items are marked DEMO (local only). **Room types and rooms supplied 22 Nov 2026** (9 types, 25 rooms, `AccommodationSeeder`). Still pending: nightly rates and guest capacity (owner sets them under Bookings › Rooms & rates; each type stays hidden until priced), descriptions and photos, and room numbers for the two Twin Double Bed rooms (the single Family Luxury, Vista, Honeymoon Suite and Villa Suite rooms are named "#1" as the client asked) (placeholder names, noted on each room). |
| PEND-05 | Policies, check-in/out times | `booking.check_in_time` 14:00, `booking.check_out_time` 10:00 | **Decided 29 Nov 2026** (client): policies and house rules on the website pages. Cancellation charges are not calculated automatically yet. |
| PEND-06 | Override authority | — | Owner only: confirm without payment (M4) and check out with money owed (M5), each with a recorded reason. |
| REC-04 (VERIFY) | Guest register required fields | `register.required_fields` (full name only) | Staff can capture ID, nationality, address, vehicle; only full name is enforced until a legal adviser confirms. |
| PEND-07 | Providers (payment, SMS, WhatsApp, channel manager) | `messaging.monthly_cap_*` (empty), `messaging.preferred_channel` (whatsapp) | Fake payment gateway and log-only SMS/WhatsApp drivers. Nothing is sent or charged. The "booking confirmed" message always goes by SMS (client request, 22 Nov 2026), so an SMS provider is needed before go-live. Invoices are sent by WhatsApp through click-to-chat links until a WhatsApp provider is approved. |
| PEND-14b | Feedback request after checkout | `messaging.feedback_request_enabled` (no) | Template exists, switched off. |
| WA price lists | How long links work; when to follow up | `price_lists.valid_hours` (24), `price_lists.follow_up_hours` (4) | Development defaults. |
| PEND-08 | Custom Laravel vs hybrid PMS | — | Custom Laravel behind interfaces. |
| PEND-09 | Budgets, named approver | — | Not a build item. |
| PEND-10 | Website languages | — | English only. |
| PEND-11 | Retention periods | `retention.guest_profile_months`, `retention.message_months`, `retention.portal_code_months` (empty), `retention.enforcement_enabled` (no) | Nothing changed or deleted. `php artisan privacy:retention` previews the effect. |
| PEND-12 | Escalation timers | `escalation.backup_minutes` (10), `escalation.owner_minutes` (30) | Recommended defaults. |
| PEND-15 | Inspection scoring scale and pass mark | `inspections.scale_max` (5), `inspections.pass_mark` (4) | Development defaults: every checklist item scored 0–5; below 4 fails and creates rework. |
| PEND-07b | Fetch channel calendars automatically | `channels.ical_fetch_enabled` (no) | Calendars are uploaded or pasted by staff until the server may download them. |
| PEND-13 | Non-functional targets | — | FINAL_SPECIFICATION §20 values used as design targets. |
| PEND-16 | Email Centre AI assistant (MAIL-06) | `ai.enabled` (off), no API key, no `ai.monthly_cap_usd_cents` | Paid calls only after the client approves: provider account and key, monthly limit, whether new emails are sorted automatically, privacy notice wording. |
| PEND-14 | Optional extras | `features.indemnity`, `features.vouchers`, `features.packages`, `features.event_hire` (all "no") | Off by default. Only the indemnity acknowledgement is built; its wording needs legal review. |
| PEND-17 | Smart TV: later, not now (TV-xx) | — | Not built: Firebase push (needs a Firebase project; not every box has Play Services), Reverb push to TVs on Cloud, Netflix / DStv Stream (not offered: no commercial licence), room-group and per-device settings beyond room level, silent remote app updates, automatic staff assignment beyond the existing rules, management feedback trend reports. TVs poll the server instead. |
| PEND-18 | Smart TV values still to come from the owner | `tv.wifi_name`, `tv.wifi_password`, `tv.reception_phone` (empty, PENDING), `tv.maintenance_pin` (not set) | **Decided 3 Dec 2026** (FINAL_SPECIFICATION §19B, "Decisions"). Still pending: Wi-Fi name and password, reception phone number for the TV, maintenance PIN (maintenance mode stays locked until an Administrator sets one), real promotions and background photos. |
