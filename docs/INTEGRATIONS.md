# Integrations

No outside service is live. Every integration sits behind an interface with a fake or log driver until the client approves a provider (PEND-07) and it has been tested.

| Integration | Interface | Driver now | Status | Spec |
|---|---|---|---|---|
| Payment gateway (Ozow / PayFast / Yoco candidates) | `PaymentGateway` | **fake** (`/dev/fake-gateway`, HMAC-signed webhooks, refuses production) | Interface, webhook pipeline and refunds built (M4). Real adapter waits for provider choice. | PAY-05, PAY-06 |
| SMS / OTP | `MessageProvider` (SMS) | **log** (`SMS_DRIVER`) | Messaging, templates, retries, spend cap built (M6). Real provider waits for PEND-07. | MSG-01, GST-02 |
| WhatsApp | `MessageProvider` (WhatsApp) | **log** (`WHATSAPP_DRIVER`) + click-to-chat links for staff | As SMS. A real WhatsApp Business provider will also need template approval. | MSG-01, WA-06 |
| Email | Laravel mail | SMTP (Gmail test account on the laptop, app password in `.env`); Cloud still `log` | Laptop sends real email since 30 Nov 2026 (test account); launch: send as booking@nyalalodge.co.za through the domain mail host | MSG-01 |
| Email Centre mailbox | IMAP (directorytree/imapengine) + SMTP per mailbox | Laptop: Gmail test mailbox emaildethings@gmail.com (app password), sending limited by MAIL_CENTRE_ALLOWED_RECIPIENTS; Cloud: none yet | Live: booking@nyalalodge.co.za on Afrihost, only when the client says the site goes live | MAIL-01..02 |
| Instant delivery | Laravel Reverb (WebSockets) + IMAP IDLE (`mail:listen`) | Off (`BROADCAST_CONNECTION=log`); 2-minute check and 30-second page refresh instead | Cloud (approved 3 Dec 2026): scheduler on, Reverb cluster `lodge-reverb` (100 connections, US$5/mo) attached with `BROADCAST_CONNECTION=reverb`, background process `php artisan mail:listen`; all take effect on the next deploy | MAIL-05 |
| Email Centre AI assistant | Anthropic Claude Messages API over Laravel's HTTP client (no SDK); `AiAssistant` contract with `AnthropicAssistant`, `FakeAssistant` (tests), `NullAssistant` (off) | Off: no API key, switch off, no spending limit. No real calls made | The client switches it on, enters an API key and sets a monthly limit on Settings → AI assistant (Administrator) | MAIL-06 |
| Channel manager (Booking.com, LekkeSlaap) | `ChannelManager` | **null** (not connected) | Interface, import rules, exception queue, sync log and stale warnings built (M12). Real driver waits for PEND-07/08. | CHN-01–04 |
| iCal (per room) | `IcalCalendar` | export link + manual import; automatic fetch **off** (`channels.ical_fetch_enabled`) | Limited fallback, dates only (M12). | CHN-02 |
| Hikvision DS-K1T342MFWX-E1 | `AttendanceSource` + push receiver | **CSV import + authorised manual entry** (M9); push receiver built, **off** (`HIKVISION_PUSH_ENABLED`) | Device pushes events via HTTP Listening to `/webhooks/attendance/hikvision/{token}`. Not yet tested with the real device (`docs/HIKVISION_POC.md`). Pull adapter stays a stub. | ATT-01, ATT-06 |
| Web push | `PushNotifier` | **live** (`WebPushNotifier`) when VAPID keys are set, otherwise **log** | Approved 3 Dec 2026 (NOTIF-02): `minishlink/web-push` 11 (MIT). Keys made with `php artisan push:keys`, kept in `.env` only (Cloud needs its own `VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`). Free; messages are encrypted end to end through Google/Apple/Mozilla push services. Staff alerts every minute (`alerts:push`) and the daily report push. On Windows, PHP needs `OPENSSL_CONF` pointing to Herd's `openssl.cnf` to make keys or send. | REP-03, NOTIF-02 |
| Staff app push (Android / iOS) | `AppPushSender` (inside `PushNotifier` via `CombinedPushNotifier`) | **FCM** when a key is set, otherwise **log** (`LogAppPushSender`) | Built 4 Dec 2026 (MP-04). Tokens come from the staff app at sign-in or `PATCH /api/staff/v1/devices/current`, stored encrypted. **Firebase Cloud Messaging approved 5 Dec 2026** (PEND-19) and built (`FcmAppPushSender`, HTTP v1, no new package); live once `FCM_CREDENTIALS_BASE64` (Cloud secret) or `FCM_CREDENTIALS_PATH` (laptop) holds a service-account key. **Live from 5 Dec 2026:** Firebase project `lodge-nyala`, key set on the laptop and Cloud; the Android staff app sends its token after sign-in and when Firebase renews it. Free. | MP-04 |
| Antivirus scanning | `FileScanner` | **null** (`NullFileScanner`) | Interface and upload hook built (M13). Files are marked "not scanned"; never shown as clean until a real scanner (e.g. ClamAV) is connected. | SEC-08 |
| Backups | `spatie/laravel-backup` | local `backups` disk | Built and restore-tested (M13). Production must add an off-site disk. | PRIV-05 |

## Rules
- Never send real SMS, WhatsApp or payments from local or test environments.
- Every driver is chosen through `.env` plus an admin setting.
- Do not claim an integration works until it has been tested against the provider's sandbox and the result is recorded here.
