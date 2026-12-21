# Hikvision terminal — proof of concept (ATT-06)

**Status: IN PROGRESS (21 Dec 2026).** Device settings read on site; the push receiver is built and tested with sample events, but not yet with the real device. Until the tests below pass, attendance comes from CSV exports and authorised manual entries (People › Attendance), and the receiver stays off (`HIKVISION_PUSH_ENABLED=false`).

**Chosen route: push ("HTTP Listening").** The website runs on Laravel Cloud and cannot reach the lodge network, so the device sends each event to the website instead: `POST /webhooks/attendance/hikvision/{token}` (`HikvisionEventController`, `HikvisionEventReader`, `PunchRecorder::recordFromDevice`). The long secret token in the link is the device's only credential; a wrong token or a switched-off receiver gives 404. The pull adapter `HikvisionAttendanceSource` (ISAPI from the server) stays a stub that refuses to run.

Device: **Hikvision DS-K1T342MFWX-E1** (face / fingerprint, with PIN or M1 card as the alternative — DEC-07).

## Ground rules
- Only **punch events** (person ID, time, direction, device serial, verify mode) are read. Face images and fingerprint templates stay on the device and never enter our database (DEC-07, COMPLIANCE_TODO › biometrics).
- The app never writes to the device (no enrolment, no user sync) without a separate decision.
- No credentials in the repository. Device username/password go in `.env` on the server only.

## What to record (fill in on site)

| Item | Result |
|---|---|
| Firmware version (Configuration › System › Device information) | V4.39.180 build 250912 (web V5.2.1_R0401), read 21 Dec 2026 |
| Device serial number | GL3359086 |
| Network: fixed IP / VLAN, reachable from the app server? | Wired, DHCP (192.168.18.148 on 21 Dec), internet access via the lodge router. Not reachable from Cloud, so push is used. A DHCP reservation is advised |
| Protocol chosen: **ISAPI** (app pulls events over HTTPS on the LAN) or **ISUP / EHome** (device pushes to the server) | **HTTP Listening** (System and Maintenance › Network › Network Service): device pushes events over HTTPS to a domain and URL. ISUP 5.0 also offered but not used (needs a Hikvision server) |
| HTTPS with a valid certificate, or HTTP on an isolated network only | HTTPS to the website. Whether the device checks the certificate: _to test_. Laptop test uses HTTP on the lodge LAN only |
| Device clock: timezone set to SAST (UTC+2), NTP server | Clock matched SAST on 21 Dec (10:24 event at 10:26). NTP setting not read |
| Sample event (paste one, redact names): `employeeNoString`, `time`, `attendanceStatus`, `currentVerifyMode`, `serialNo` | _to fill_ |
| How the person ID maps to our employee (`Employee › ID on the clock terminal`) | Employee ID on the device: plain numbers (1 to 14 in use, 12 people). Enter the same number on each employee |

Other settings seen: attendance mode **Auto** (check in/out decided by the device's schedule, sent as `attendanceStatus` checkIn/checkOut); 12 people, all with a fingerprint, 8 with a face, no cards; three people have the device's Administrator role; 27,594 of 150,000 events stored.

## Laptop test (before any live use)
1. On the laptop `.env`: `HIKVISION_PUSH_ENABLED=true`, a new `HIKVISION_PUSH_TOKEN` (at least 32 random characters), `HIKVISION_DEVICE_SERIAL=GL3359086`.
2. Serve the laptop app on the lodge network and point HTTP Listening at it (laptop IP, port, URL `/webhooks/attendance/hikvision/<token>`, protocol HTTP). Saving this on the device needs the owner's go-ahead.
3. Clock in, then check People › Clock events. Record one sample event below.
4. Afterwards clear the HTTP Listening address on the device again.

## Laptop test results so far (21 Dec 2026)
- The device posts `multipart/form-data` with one text part named `AccessControllerEvent` holding the JSON event; no picture part was seen. Heartbeats (`eventType: heartBeat`) arrive between events.
- Clock-ins arrive as major type 5 with `employeeNoString`, `dateTime` with `+02:00`, `currentVerifyMode`, and `attendanceStatus` (`checkIn`) when set; older ones have no status and are stored as direction "unknown". Door, network and failed-fingerprint events (major 2 and 3, and 5 without a person) are ignored.
- On first connection the device **replays every stored event, oldest first, about two a second** (27,594 events from 8 July: roughly four hours). This also shows how it recovers after an outage. The route limit was raised to 600 a minute for this reason.
- A factory reset sets the time zone to **GMT+08:00 (Beijing)** while the screen still shows the right local time, so punches arrive with `+08:00` and are stored six hours early. **After any reset, set Time Zone to (GMT+02:00), DST off, and sync the time** (the list has no Pretoria entry; "Athens, Jerusalem" with DST off is UTC+2). Done on 21 Dec 2026 after the owner's factory reset (people re-enrolled from scratch; new employee IDs start at 101 to avoid mixing with the laptop's test history).
- The device has no way to clear events only: the web pages offer none, and the device's Delete Data menu has only "Person Data" (which deletes staff and their biometrics; do not use).

## Tests to pass

1. **Basic read.** Pull (or receive) the last 24 hours of events; every punch on the device appears once in People › Clock events with the right time in SAST.
2. **Duplicates.** Read the same period twice: no new rows (dedup key = source + device serial + person ID + time + direction; device sequence numbers are not used on their own — ATT-02).
3. **Outage recovery.** Unplug the network for 30 minutes, punch on the device, reconnect: the missed punches arrive on the next read, with their original times.
4. **Timezone.** A punch at 07:59 on the device shows as 07:59 SAST, also across midnight (night shift).
5. **Direction.** Check whether the device sends in/out (attendance status) or only "authenticated". If only the latter, attendance uses first/last punch (already supported: direction "unknown").
6. **Unknown people.** A person on the device with no matching employee is kept as "Not matched" and linked automatically once their ID is entered on the employee.
7. **Load.** A month of events (≈ staff × 4 × 30) imports in under a minute.

## Acceptance
All seven tests pass on the installed firmware, results are written into the table above, `docs/INTEGRATIONS.md` is updated, and only then is the adapter switched on (scheduled read every 5–15 minutes, plus the existing hourly `attendance:derive`).

## Until then: CSV import
Export from the terminal's software (iVMS-4200 / Hik-Connect) and import under People › Attendance › Import clock CSV. Recognised headers are listed in `CsvAttendanceSource`. Re-importing the same file is safe.
