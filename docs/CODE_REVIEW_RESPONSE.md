# Response to the independent pre-release code review

**Review answered:** [`CODE_REVIEW.md`](CODE_REVIEW.md), kept exactly as received (commit `bdb32bb`). Nothing in it has been edited.
**Date of this response:** 8 December 2026.

**How to read the statuses.** A status here is the implementer's claim, not a verification. No finding is independently verified until the reviewer has re-checked it against the commits listed.

- **Fixed**: the defect described is closed and a regression test shows it.
- **Partially Fixed**: the main failure is closed, but a named part remains.
- **Disputed**: we disagree, with evidence.
- **Outstanding**: not changed.

**Where the commits are.** Website commits follow `08e2cc1` in `baseline-lodge`. Staff app commits follow `c402f00` in `lodge-nyala-staff`. TV app commits follow `a93ca9e` in `lodge-nyala-tv`. At the time of writing these commits are local only: none has been pushed or deployed.

**No new dependencies, services or hosting cost** were added by any fix below.

## Summary

| ID | Severity | Status | Commit(s) |
| --- | --- | --- | --- |
| B-01 | Blocker | Outstanding (owner's decision) | none |
| B-02 | Blocker | Outstanding (owner's decision) | none |
| H-01 | High | Fixed | web `469bdcb`, `f952e0c` |
| H-02 | High | Partially Fixed | web `1eff170` |
| H-03 | High | Fixed | web `ee60615` |
| H-04 | High | Fixed (test limitation noted) | web `ce7493f` |
| H-05 | High | Fixed (real mail server path untested) | web `7c2523d` |
| H-06 | High | Partially Fixed | web `1b79b11` |
| H-07 | High | Fixed | staff `67536f9` |
| H-08 | High | Partially Fixed | staff `67536f9`, web `6e9b56f` |
| H-09 | High | Fixed | TV `75f139e` |
| H-10 | High | Fixed (room screens have no test of their own) | TV `75f139e` |
| M-01 | Medium | Outstanding (part Disputed) | none |
| M-02 | Medium | Fixed | web `f41dd2d` |
| M-03 | Medium | Partially Fixed | web `9f9edfb` |
| M-04 | Medium | Fixed | staff `67536f9` |
| M-05 | Medium | Partially Fixed | staff `a7fec8f` |
| M-06 | Medium | Outstanding | none |
| M-07 | Medium | Fixed | staff `b342f9f` |
| M-08 | Medium | Fixed | web `538f724` |
| M-09 | Medium | Fixed (decode not exercised in tests) | TV `75f139e` |

## Test runs

| Project | Command | Result |
| --- | --- | --- |
| Website | `php artisan test --compact` (serial, PostgreSQL `baselineCL_testing`) | 959 tests, 959 passed (4,893 assertions) at `6e9b56f` |
| Staff app | `gradlew testDebugUnitTest assembleDebug` at `a7fec8f` | 45 tests, 0 failures; debug APK built |
| TV app | `gradlew testDebugUnitTest assembleDebug` at `75f139e` | 42 tests, 0 failures; debug APK built |

Not run: tests on a real phone or TV, tests against a real IMAP server, tests on Laravel Cloud, and anything needing the Imagick or pcntl extensions (neither exists on the development laptop).

## Blockers

### B-01: live online payment provider. Outstanding
Agreed as a fact, not changed. The project rule is that payments stay on fake drivers until the owner approves a provider. This is a business decision: either launch as a limited pilot without online payment, or choose and approve a provider, which then needs its own build, test and review.

### B-02: live SMS and WhatsApp providers. Outstanding
Same position as B-01. Email and in-app push work today; SMS and WhatsApp use the log driver until a provider is approved.

## High

### H-01: guest text in production message logs. Fixed
**Commits:** `469bdcb`, `f952e0c`.
**Change:** `app/Services/Messaging/Providers/LogProvider.php` writes the message body only when the environment is `local`. Anywhere else it writes a masked recipient, the character count and the template name.
**Why:** on Cloud the log driver is the active SMS/WhatsApp provider, so every guest message was landing in the log in full.
**Tests:** `MessengerTest`: "REVIEW H-01 never writes the message text or the recipient to the log outside a developer machine". The older PRIV-01 test in `VerificationFixesTest` was tightened to match.
**Not covered:** log lines written before this change are still in Cloud's log store until they age out (one day).

### H-02: idempotency record can strand a write. Partially Fixed
**Commit:** `1eff170`.
**Change:** `IdempotentRequests` treats a reserved key with no recorded answer as abandoned after 5 minutes and answers 409 `outcome_unknown` with a message to check before repeating. Before, it answered `in_progress` for 48 hours.
**Why:** a worker whose request died mid-way was locked out of that action for two days with a misleading message.
**Test:** `StaffSyncTest`: "REVIEW H-02 says the outcome is unknown, instead of in_progress for two days…".
**What remains:** the key record and the business write are still not one transaction. Wrapping the request in a transaction was tried and rejected: the database cache lock relies on a caught unique-key violation, and PostgreSQL aborts the whole transaction when that happens. So after a crash the server still cannot say whether the write landed; it now says so honestly. Closing this fully needs each write to record its own key inside its own transaction.

### H-03: ambiguous employee name matching. Fixed
**Commit:** `ee60615`.
**Change:** the seeder's employee lookup requires exactly one match among employees who are not demo records and not Inactive. Zero or several matches leave the duty unassigned, record the name in `$ambiguousPeople` and print a warning.
**Tests:** `WorkforceDutiesTest`: "REVIEW H-03 leaves duties unassigned when a first name fits two employees…" and "REVIEW H-03 never gives duties to someone who has left…".
**Not done:** the reviewer's preferred option, a stable employee identifier in the supplied data, needs the owner to supply one.

### H-04: mail listener ignored its shutdown flag. Fixed
**Commit:** `ce7493f`.
**Change:** new `app/Services/Operations/StopSignal.php`. The signal handler and the loop condition in `routes/console.php` share that one object. Before, the arrow function captured the boolean by value, so the loop never saw it change.
**Test:** `InstantDeliveryTest`: "REVIEW H-04 stops listening once a shutdown has been requested, also when the request comes after the loop was set up".
**Limitation:** the test drives the object and the loop condition. It does not deliver a real SIGTERM, because pcntl is not available on Windows. A reviewer with Linux should send the signal for real.

### H-05: whole-message allocation for incoming mail. Fixed
**Commit:** `7c2523d`.
**Change:** `ImapMailServer::fetch` asks the server for the size first. A message over `MAIL_CENTRE_MAX_MESSAGE_KB` (default 10 MB) is brought in from its headers only, as a short notice saying the email is too large to show, marked `X-Lodge-Too-Large`. `EmailParser` now measures attachments from the stream in 64 KB pieces.
**Tests:** `MailSyncTest`: "REVIEW H-05 brings in an email over the size limit as a short notice, never whole" and "REVIEW H-05 leaves an email under the size limit exactly as it was".
**Limitation:** both tests run against the fake mail server, which applies the same limit. The real IMAP branch has not been run against a live mailbox with an oversized message.

### H-06: image processing buffers and decodes whole images. Partially Fixed
**Commit:** `1b79b11`.
**Change:** `StripImageMetadata` reads the dimensions first. A picture over `IMAGE_MAX_PIXELS` (default 12 million) is never decoded in full: with Imagick it is opened at reduced size under resource limits; without Imagick it is left as uploaded and a log line records it. `MediaFile` copies to and from cloud storage as streams and writes back only when the file changed.
**Tests:** `CloudStorageTest`: "REVIEW H-06 never opens a picture over the pixel budget in full" and "REVIEW H-06 still cleans a picture inside the pixel budget".
**What remains:** (1) the Imagick branch has not run anywhere yet: the laptop has no Imagick, Cloud does. (2) Media-library conversions still decode the full image before this listener runs. (3) There is no dimension limit at the upload form itself. (4) An over-budget picture left as uploaded keeps its metadata.

### H-07: old-account requests reach the new account. Fixed
**Commit:** staff `67536f9`.
**Change:** `StaffController` runs each signed-in person's work in its own scope and cancels it on sign-out. `StaffRepository` clears the token after a 401 only if the token that got the 401 is still the one in use.
**Tests:** `StaffControllerTest`: "REVIEW H-07 a slow answer for the person who signed out never appears for the next person"; `HttpStaffRepositoryTest`: "REVIEW H-07 a late 401 for an earlier sign-in does not sign out whoever uses the phone now".

### H-08: offline sign-out leaves push registration active. Partially Fixed
**Commits:** staff `67536f9`, web `6e9b56f`.
**Change, app:** sign-out clears the phone first, then keeps the old token (encrypted) as "owed" and repeats the sign-out call at start-up and before the next sign-in until the server answers. Notifications and cached attachments are removed at sign-out.
**Change, server:** when a device registers a push address, any other device holding the same address loses it (`UpdateStaffDevice`). The column is encrypted, so the comparison is made after reading.
**Tests:** `HttpStaffRepositoryTest` and `StaffControllerTest` "REVIEW H-08 …" (two tests); `StaffAppPushTest`: "REVIEW H-08 gives a phone's push address to whoever signed in on it last…".
**What remains:** a phone that is signed out while offline and then stays signed out can still receive and display a notification for the previous person, until either the owed sign-out reaches the server or someone else signs in. Closing that needs the app to delete its Firebase token locally at sign-out, which was not done here.

### H-09: network loss keeps a personal welcome indefinitely. Fixed
**Commit:** TV `75f139e`.
**Change:** `TvController` keeps the last home screen for at most two minutes without the server (`staleHomeMillis`), then shows the offline screen.
**Test:** `TvControllerTest`: "REVIEW H-09 a long outage takes the guest's name off the screen instead of keeping the last home for ever".
**Note:** two minutes is an engineering choice, not a client decision. It is a constructor value and easy to change.

### H-10: guest service screens keep prior-stay data. Fixed
**Commit:** TV `75f139e`.
**Change:** `GuestServices` and `RoomServices` run their requests in a per-stay scope. `TvViewModel` watches the stay key; when it changes, both cancel their work and reset their state and retry keys.
**Test:** `GuestServicesTest`: "REVIEW H-10 when the stay changes the guest screens are cleared, and an answer that comes back late is never shown".
**Limitation:** `RoomServices.forgetStay()` follows the same pattern but has no test of its own, and the ViewModel wiring is not unit tested.

## Medium

### M-01: timetable migration succeeds without a publisher. Outstanding, part Disputed
**Not changed.** The review itself says not to rewrite an applied migration. This migration has already run on both the laptop and Cloud, and the timetables it published are visible on Cloud, so the failure described did not happen in either existing environment.
**Disputed part:** that this is a release risk for the current deployment. It is a risk only for a fresh environment built from nothing, where the migration would run before any publisher exists.
**Agreed part, still to do:** a small readiness check that lists supplied timetables still in draft would catch that case. Not built.
**Evidence a reviewer can check:** the production migration state, which this response cannot show because direct Cloud database access is not available to the implementer.

### M-02: mail sync advances past a failed fetch. Fixed
**Commit:** `f41dd2d`.
**Change:** `MailboxSync` asks again for a listed message the server did not hand over, on up to three runs, before moving the cursor past it.
**Tests:** `MailSyncTest`: "REVIEW M-02 asks again for a listed email the server did not hand over…" and "REVIEW M-02 moves past an email that stays missing…".

### M-03: memory diagnostics miss the real exhaustion. Partially Fixed
**Commit:** `9f9edfb`.
**Change:** `MemoryWatch` log lines also carry `rss_mb` and `rss_peak_mb` read from `/proc/self/status` where the system provides it.
**Test:** `MemoryWatchTest`: "REVIEW M-03 reads what the whole process holds from the system, beside PHP's own figure".
**What remains:** this is one process, not the whole instance. Several php-fpm workers together can still exhaust 512 MB without any single line showing it; Cloud's own metrics remain the only whole-instance view. The recycle decision still uses PHP's own figure on purpose: a process whose resident size is over the limit at start would otherwise restart in a loop.

### M-04: refreshes overlap. Fixed
**Commit:** staff `67536f9`.
**Change:** `refresh()` is single-flight; requests made while one runs collapse into one follow-up run.
**Test:** `StaffControllerTest`: "REVIEW M-04 refreshes asked for while one is running become one more, not one each".

### M-05: read-notification race. Partially Fixed
**Commit:** staff `a7fec8f`.
**Change:** `StaffPush.show` and `StaffPush.clearMessages` are synchronized, so check-then-cancel can no longer interleave with update-then-post.
**No regression test:** these functions call Android's notification manager, which the unit tests cannot run. This needs a device test.
**What remains:** the timestamp is still process-local, and a notification Android displays itself while the app is in the background is still not recorded. The reviewer's versioned-count proposal is not built.

### M-06: offline retry state is volatile. Outstanding
**Not changed.** We agree with the finding. A persistent, per-person encrypted outbox is a real piece of work with its own failure modes, and it was not rushed in beside the other fixes. Current behaviour: an unsent message is lost if Android kills the app, and only one retry key is kept at a time.

### M-07: file picker reads whole file before the limit. Fixed
**Commit:** staff `b342f9f`.
**Change:** `InputStream.readAtMost(limit)` stops just past the limit; `OutgoingFiles` uses it (40 MB ceiling for photos, which are resized afterwards; the normal limit for other files).
**Tests:** `BoundedReadTest`: two "REVIEW M-07 …" tests.

### M-08: pairing token issued after code expiry. Fixed
**Commit:** `538f724`.
**Change:** a paired TV must collect its token within two minutes (`DevicePairing::COLLECT_MINUTES`). After that the answer is `expired`, the stored token is erased and the device is revoked.
**Test:** `TvDevicesTest`: "REVIEW M-08 hands the token only to a TV that collects it soon after pairing, and cancels a token nobody collected".

### M-09: TV image loader unbounded. Fixed
**Commit:** TV `75f139e`.
**Change:** `RemoteImages` refuses a picture over 12 MB, by declared length and by a bounded read; samples by height as well as width; and limits its cache by bytes (48 MB) instead of by count.
**Tests:** `ImageBudgetTest`: two "REVIEW M-09 …" tests covering the sampling arithmetic and the bounded read.
**Limitation:** the actual bitmap decode and the cache need Android and are not exercised by unit tests.

## Other points raised in the review

- **Repository visibility.** The review notes the website repository on GitHub is public. Not changed: this is the owner's setting. The two Android repositories are private.
- **Scheduler and polling.** The memory work in `08e2cc1` (scheduler tasks in one process, sequential app refresh) went live on 8 December 2026. Only the first half hour of metrics had been seen when this was written; a full day is still needed before calling it settled.
- **Release checklist and pending decisions.** Unchanged by this response.

## Open after this response

1. B-01 and B-02: the owner's decision.
2. M-06: build the offline outbox, or accept the limitation for the pilot.
3. H-02, H-06, H-08, M-03, M-05: the remaining parts named above.
4. M-01: readiness check for fresh environments.
5. Device and live-service checks the unit tests cannot give: real SIGTERM (H-04), real oversized email (H-05), Imagick on Cloud (H-06), notifications on a phone (H-08, M-05), picture decoding on a TV (M-09).
