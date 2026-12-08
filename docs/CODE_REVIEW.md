# Lodge@Nyala — independent pre-release code review (updated, partial static audit)

**Release decision: NO — not safe to ship as it stands.** All three GitHub snapshots are now accessible. The findings below are verified by targeted static source inspection; this is not an exhaustive review of every commit/file or a completed release sign-off. Updated 8 December 2026.

| Severity | Verified code findings |
|---|---:|
| Blocker | 2 |
| High | 10 |
| Medium | 9 |
| Low | 0 |
| Total | 21 |

Unconfirmed matters and missing release evidence are listed separately and excluded from the counts. A verified finding means the behavior is present in the inspected code; it does not imply an incident has been reproduced in production.

## Test results and scope limitations

| Repository | Requested command | Actual result |
|---|---|---|
| baseline-lodge | `php artisan test --compact` (serial) | 945/945 passed; 4,845 assertions — run by the owner’s environment, not by the reviewer, 8 Dec 2026. |
| lodge-nyala-staff | `./gradlew testDebugUnitTest` | 38/38 passed — run by the owner’s environment, not by the reviewer, 8 Dec 2026. |
| lodge-nyala-tv | `./gradlew testDebugUnitTest` | 38/38 passed — run by the owner’s environment, not by the reviewer, 8 Dec 2026. |

Total reported: 1,021/1,021 tests passed across the three suites. No tests were executed by the reviewer, and raw output, exact environment configuration and test-to-commit provenance were not independently verified. The passing suites do not contradict the static findings below.

- The requested Windows folders and Android Studio JBR are not mounted in this session. The available Linux environment is separate from the user's PC. This report is provided as a single downloadable file; it could not be written directly to `C:\Projects\baseline-lodge\docs\CODE_REVIEW.md`.
- Repository 1: accessible GitHub mirror `jamesmlambo/baseline`, branch `main`, commit `08e2cc1dc84532a7b96ca3ed1c193576bcf66c16`. This is not proof that the local HEAD or deployed Cloud revision is identical. GitHub's comparison from `916b452` reports 70 commits; their subjects were retrieved, but the comparison's changed-file list was capped at 300 and individual diffs were not exhaustively reviewed. This does **not** satisfy the requested every-commit review. The tree contains 1,239 files; the review sampled the relevant paths below, not all files.
- Repository 2: [jamesmlambo/lodge-nyala-staff](https://github.com/jamesmlambo/lodge-nyala-staff), private, `main` at `c402f000d738d7f97d437cfc5d81effedadcdfe6`. Complete tree enumerated; targeted inspection of Kotlin controller/repository, push, token, attachment, UI, manifest, Gradle and selected tests. Not every file was read.
- Repository 3: [jamesmlambo/lodge-nyala-tv](https://github.com/jamesmlambo/lodge-nyala-tv), private, `main` at `a93ca9e90317205f2a2de245ff87974da55e6283`. Complete tree enumerated; targeted inspection of controller/repository, guest and room services, UI, pairing, offline state, device controls, manifest, Gradle and selected tests. Not every file was read.
- Both Android repositories now exist remotely. Their earlier lack of remotes is no longer a release finding. Local remote configuration, uncommitted work, actual builds, APK contents, signatures, effective merged manifests and device behavior are NOT REVIEWED. No credential-file contents were accessed.
- Requested introductory documents were requested from the GitHub mirror. `CLAUDE.md`, `docs/PENDING_DECISIONS.md`, `docs/PRODUCTION_CHECKLIST.md` and `docs/SMART_TV_PROMPT.md` were inspected; the larger specification, architecture and implementation-progress retrievals were incomplete in the available output. Full document review is outstanding. The Lodge@Nyala rebrand is explicitly accepted and not reported as a defect.
- No repository modifications, commits, pushes, deployments, database connections or device contacts were performed. No environment/credential files or secret values were accessed. No dependencies were installed. No Laravel Cloud commands were executed.
- All paths and line numbers below refer to the inspected GitHub revision (not an independently verified Windows checkout). Source links, where useful, are pinned to that revision. Findings are organized in the requested priority order.

## 1. Security and data protection

### H-01 — Guest-identifying text can remain in production message logs
**Severity:** High · **Repo:** baseline-lodge · **Locations:** `app/Services/Messaging/Providers/LogProvider.php:35–44`; `app/Services/Messaging/BookingMessages.php:109–125`; `app/Services/Messaging/Messenger.php:64–98,151–179`.

**What is wrong:** Outside local development the log provider masks the recipient and digit runs of four or more, but still logs the rendered body. The guest messaging path supplies the guest name, stay dates and booking URL to the renderer. Alphabetic names, shorter numbers and alphanumeric bearer links are not reliably redacted by this rule.

**Real-world failure:** Routine notification attempts can place personal information or rendered access links in operational logs, even though delivery is disabled. Actual production log contents and template values were not accessed; this is a verified unsafe logging mechanism, not a claim that a particular person's data has leaked.

**Smallest fix:** In non-local environments, log only message ID, channel, template key, status and safe error code; never log the rendered body or recipient. Add regression tests using names and synthetic access links containing both letters and numbers. Restrict access to existing logs and review retention under the approved privacy policy.

### H-02 — Staff API idempotency records can strand a write after a crash
**Severity:** High · **Repo:** baseline-lodge · **Locations:** `app/Http/Middleware/IdempotentRequests.php:38–71,76–98,122–129`; `app/Models/ApiIdempotencyKey.php:27,42–45`; `routes/console.php` (daily `model:prune` schedule); `routes/api.php` (staff middleware group).

**What is wrong:** The middleware creates a reservation row before calling the downstream action and saves the result separately. An interrupted worker can leave `status_code` null; the same key then returns `in_progress` without a recovery mechanism until the record is eligible for pruning after 48 hours. A later retry after pruning may repeat a business mutation that already committed.

**Real-world failure:** A staff message or task update interrupted by an out-of-memory restart may remain stuck for days, or be duplicated when the client retries after the record disappears. The Android retry behavior is now partly inspected: the repository maps a non-conflict 409 to `Call.Refused`; task and feature controllers discard their saved key for any result other than `Call.Offline`. See M-06 for the additional retry-state weakness. Message retries preserve their per-message key only in memory.

**Smallest fix:** Couple the idempotency result to the business mutation transaction where possible; for external side effects use a durable operation identifier and reconciliation. Add a bounded recovery state for abandoned reservations that distinguishes an already committed mutation from one that never executed. Do not simply delete stale keys or blindly retry uncertain operations. Test both crash windows. Existing `tests/Feature/StaffApi/StaffSyncTest.php:42–101` covers ordinary replay, refusal, in-progress and per-user keys, not the crash cases shown here.

### Security checks not completed — unconfirmed

- The inspected `routes/api.php`, `AuthenticateStaffDevice.php` and `AuthenticateTvDevice.php` show authentication groups, device revocation checks, production HTTPS checks and throttling. This does not establish that every controller, policy, Livewire action and model binding enforces object-level authorization. Cross-worker, guest-to-staff and cross-room isolation require full controller/service and test review.
- File upload and download authorization, content sniffing, virus scanner coverage, private disk enforcement, path traversal, mass assignment, all committed history and APK secret scanning remain unconfirmed. The repository currently contains a tracked `.env.example`, not proof of a secret leak or a clean history.
- `app/Services/Staff/WorkSchedules.php:124–125,186–188` explicitly writes employee names into the audit activity text. This is a verified logging location, not by itself a defect: an authorized audit trail is part of the specification. Verify role-restricted access, retention and whether the full name is necessary. Also review `MailboxSync.php:78–89` and `MailListener.php` exception logging: actual error content and production logging exposure remain unconfirmed.
- The GitHub Laravel repository is public according to its metadata. This is an ownership/release decision, not evidence of a vulnerability by itself. If proprietary distribution is intended, confirm visibility and review historical disclosures with an authorized owner. No settings changed.

## 2. Correctness

### H-03 — Ambiguous employee name matching silently assigns duties to the first match
**Severity:** High · **Repo:** baseline-lodge · **Locations:** `database/seeders/WorkforceCatalogueSeeder.php:153–174,176–205,216–225`.

**What is wrong:** Employee lookup accepts a first name, exact full name or matching full-name prefix, then sorts by ID and takes the first match without detecting ambiguity or restricting to active employees. The result is used directly to create duty assignments. Room matching, in contrast, requires exactly one match.

**Real-world failure:** If two workers have the same first name or an inactive former employee matches first, duties and room-cleaning responsibilities can be assigned to the wrong person without warning; subsequent seeding may preserve that assignment.

**Smallest fix:** Resolve an explicitly approved stable employee identifier, or require exactly one active non-demo match and report unmatched/ambiguous employees. Apply the same safety principle already used by `matchRoom()`. Add collision and inactive-worker tests in addition to the existing full-name-only case (`tests/Feature/Staff/WorkforceDutiesTest.php:703+`).

### M-01 — One-off timetable migration silently succeeds without a publisher
**Severity:** Medium · **Repo:** baseline-lodge · **Locations:** `database/migrations/2026_12_23_100006_publish_supplied_staff_timetables.php:23–55`; `app/Services/Staff/WorkSchedules.php:92–135,385–389`.

**What is wrong:** If eligible drafts exist but no active authorized publisher exists, the migration returns successfully without publishing anything. As a one-off migration, a successful return is recorded as applied; creating the publisher later will not rerun it automatically. The migration also intentionally skips employees with an existing published timetable.

**Real-world failure:** A fresh or differently ordered deployment can leave the supplied timetables in draft indefinitely while the migration appears successful. The actual production migration state is unknown. The future-dated filename itself is not treated as a defect; migration ordering and applied state must be verified separately.

**Smallest fix:** Add a safe, idempotent reconciliation/readiness check that identifies eligible unpublished supplied timetables and requires an explicit authorized publication action. For an unapplied migration, fail clearly on missing prerequisites instead of silently recording success. Do not rewrite an already-applied migration or alter historical attendance without approval. Test the no-publisher and existing-published cases in the isolated test environment.

### Correctness checks not completed — unconfirmed

- PostgreSQL session timezone is set in `config/database.php:87–106` (default Africa/Johannesburg). No complete audit of raw SQL, alternative connections, imported offsets, timestamps or Android formatting was performed.
- The inspected payment controller uses a `Money` value and integer cents (`app/Http/Controllers/Site/BookingPaymentController.php:41–56,105–115`); all financial arithmetic, refund reconciliation, booking holds, row locks, and inventory uniqueness remain unconfirmed. `RoomNightLedger` and the complete booking transitions were not traced.
- `WorkforceCatalogueSeeder.php:216–225` rejects ambiguous room matches. Whether supplied room labels match actual production rows, shift allocations and approved duties remains unconfirmed; no database was queried. Existing timetable dates, recurrence, attendance corrections and payroll boundaries require the full service/test audit.

## 3. Memory and stability (512 MB production instance)

### H-04 — Mail listener ignores its captured shutdown flag
**Severity:** High · **Repo:** baseline-lodge · **Locations:** `routes/console.php:245–261,269–291`; `app/Services/MailCentre/MailListener.php` (`listen()` loop); `app/Services/MailCentre/Server/ImapMailServer.php:140–147`.

**What is wrong:** Signal handlers change `$stop` by reference, but the later arrow function captures its value when it is created. The listener and IMAP timeout callback repeatedly call that function, which continues seeing the original false flag instead of the updated signal state. The independent time and memory checks still apply.

**Real-world failure:** The process may ignore a graceful shutdown request during deployments or restarts and be forcibly terminated while syncing. This is a verified PHP closure defect; Cloud supervisor behavior is unconfirmed.

**Smallest fix:** Use an ordinary closure with `use (&$stop, $stopAt, $watch)` and return the same stop conditions. Add a shutdown-signal regression test and confirm clean supervisor restart behavior in an approved non-production environment.

### H-05 — Incoming mail is processed in whole-message allocations without a byte budget on the inspected path
**Severity:** High · **Repo:** baseline-lodge · **Locations:** `app/Services/MailCentre/Server/ImapMailServer.php:91–99`; `app/Services/MailCentre/MailboxSync.php:123–143`; `app/Services/MailCentre/MessageStore.php:33–35,49–80,106–113,197–202`; `app/Services/MailCentre/EmailParser.php:22–45,53–84`.

**What is wrong:** IMAP fetch loads the body and casts the message to a string. Parsing decodes complete attachment streams just to count their bytes, then original-message storage encrypts the full string. The per-folder batch count and elapsed-time limit do not bound the bytes needed for a single message; the stop check is after processing each message.

**Real-world failure:** One large email or attachment can exhaust PHP or cluster memory before the listener's 160 MB recycle check is reached, bringing down other processes on the same machine. Large-mail involvement in the four reported December 7 restarts is unconfirmed.

**Smallest fix:** Enforce a message-size budget from server metadata before fetching the body; quarantine or defer oversized messages with an operator-visible status and a safe retry mechanism (do not silently advance past them). Use bounded streams for attachment measurement/extraction and compatible encryption/storage where feasible. Add tests at the byte limit and measure process RSS and aggregate server memory under concurrent web load.

### H-06 — Cloud image processing buffers the entire image, then decodes it
**Severity:** High · **Repo:** baseline-lodge · **Locations:** `app/Listeners/StripImageMetadata.php:24–41`; `app/Support/MediaFile.php:24–48`.

**What is wrong:** Cloud storage is copied using `disk->get()` and `file_put_contents()` and uploaded with `file_get_contents()`. The callback opens/re-encodes the image with Spatie Image and has no pixel-count bound of its own. The image decoding cost is driven by dimensions, not just compressed file size.

**Real-world failure:** A high-resolution phone image can cause a large memory spike on the 512 MB instance; another concurrent worker may be killed. The exact maximum upload accepted by each entry point and actual production occurrence are unconfirmed.

**Smallest fix:** Stream the cloud copy in and out; check dimensions and a maximum decoded-pixel budget before decoding. Reject or safely downscale images that exceed the budget. Avoid accumulating multiple image buffers and verify worst-case permitted photos on a constrained test instance.

### M-02 — Mail sync advances its cursor after an unsuccessful null fetch
**Severity:** Medium · **Repo:** baseline-lodge · **Locations:** `app/Services/MailCentre/MailboxSync.php:131–139`; `app/Services/MailCentre/Server/ImapMailServer.php:91–99`.

**What is wrong:** A fetch returning null is treated as processed: `last_uid` advances even though there was no stored message. The IMAP adapter returns null if the lookup yields no message object; the code does not distinguish a genuinely removed message from a temporarily unavailable one.

**Real-world failure:** If a message is still present but a lookup transiently yields null, future incremental checks may skip it. A deleted message is a legitimate null case; whether the deployed IMAP library or server can return a transient null is unconfirmed.

**Smallest fix:** Distinguish confirmed deletion from an inconclusive fetch. Retry or persist a pending UID before moving the cursor on an inconclusive result. Test a fake server that returns null once and the message on a later fetch. Do not reset production cursors during review.

### M-03 — Memory diagnostics can miss the actual process/cluster exhaustion
**Severity:** Medium · **Repo:** baseline-lodge · **Locations:** `app/Services/Operations/MemoryWatch.php:31–44,75–92`; `app/Http/Middleware/RecordHeavyRequests.php` (`terminate()`); `config/operations.php:10–24`.

**What is wrong:** The diagnostics measure PHP allocator usage, not process RSS or the total memory used by PHP workers, native libraries and the entire compute instance. The scheduled-task logging occurs in `finally`, request logging at termination, and the mail threshold only when called; a killed process need not reach these points.

**Real-world failure:** An out-of-memory restart may still have no matching warning or a misleadingly low PHP peak. The absence of a warning is not proof a process stayed within the cluster budget.

**Smallest fix:** Retain the lightweight PHP instrumentation, label its measurement accurately, and correlate it with Cloud instance memory and worker/process metrics. Add bounded task-start/duration telemetry for expensive jobs, and an alert on cluster headroom. Do not increase the PHP limit simply to suppress failures.

### Scheduler and polling — unconfirmed release risks

- `routes/console.php:37–39` uses `Schedule::call()` and `Artisan::call()` to run commands in the scheduler process. This is a genuine implementation of the intended reduction in subprocesses. The inspected schedules use task-level locks. Whole-scheduler overlap remains unconfirmed because the deployed cron/supervisor configuration was unavailable. A long run can potentially coincide with the following minute even when individual task locks work. Assess safe whole-run concurrency control against the two-minute booking-hold SLA; do not blindly skip critical work.
- The callback returns the integer command exit status. Whether the installed Laravel 13 callback event treats a nonzero integer as a failure, and whether later tasks run after exceptions, was not verified against the installed framework. Test nonzero exits, thrown exceptions, lock release, subsequent task execution and fatal-process recovery. `tests/Feature/MemoryWatchTest.php:21–48` covers scheduling shape and command result forwarding, not proof of isolation on production.
- Mail listener restart after exiting at the recycle threshold and the two-minute fallback's behavior when the listener stops are not verified with the Cloud supervisor. `tests/Feature/MemoryWatchTest.php:88–105` exercises the threshold, not the supervisor.
- `config/cache.php` defaults to database cache, which could keep PostgreSQL active through scheduled locks and rate limits. Actual `CACHE_STORE`, database sleeping and cost implications were not inspected. No infrastructure changes are recommended without measurements.
- Full `wire:poll`, Filament `->poll()`, polled endpoint query counts, N+1 checks, and all other unbounded result sets remain unconfirmed. Native Android polling and request cancellation have now been sampled (M-04, and the TV observations in section 5). Do not treat local PHP memory measurements or reported tests as verification of the 512 MB production capacity.

## 4. Staff Android application (c402f00)

For all Kotlin paths in this section, the prefix is `app/src/main/java/za/co/nyalalodge/staff/` unless stated otherwise. Source-only findings; runtime reproduction is outstanding.

### H-07 — Old-account requests can populate the new account or revoke its token
**Severity:** High · **Repo:** lodge-nyala-staff · **Locations:** `ui/StaffController.kt:159–205,207–247,308–328,517–559`; `data/StaffRepository.kt:125–131,195–219`; `MainActivity.kt:28–29`.

**What is wrong:** Requests are launched in a ViewModel-wide scope. Signing out clears state but does not cancel those jobs or establish a session generation. Several responses only check whether *someone* is signed in; `refreshDay()` has no identity check at all. The repository also clears whichever token is currently stored when any earlier request returns 401.

**Real-world failure:** On a shared phone, an old worker’s slow response may populate the next worker’s day, photo, or conversation list; an old 401 can clear the new worker’s token. This is a client-side privacy boundary defect, not proof that Laravel returned another worker’s data to an unauthorized token.

**Smallest fix:** Assign each session an immutable generation and use a cancellable per-session scope. Invalidate the generation before sign-out and gate all responses and subsequent requests on it. Clear a stored token only if it still matches the token used by the failed request, atomically. Test delayed success and delayed 401 from account A after account B signs in. The existing `StaffControllerTest.kt:422–438` tests ordinary forced sign-out, not this interleaving.

### H-08 — Offline sign-out leaves push registration active on the server
**Severity:** High · **Repos:** lodge-nyala-staff and baseline-lodge · **Locations:** Staff `data/StaffRepository.kt:125–131`, `push/StaffMessagingService.kt:32–36`, `push/StaffPush.kt:118–146`, `ui/StaffController.kt:159–165,552–560`; Laravel `app/Http/Controllers/Api/Staff/AuthController.php:80–84`, `app/Actions/Staff/RevokeStaffDevice.php:17–29`, `app/Actions/Staff/UpdateStaffDevice.php:22–30`, `app/Services/Notifications/AppPush/StaffAppPushNotifier.php:26–40,59–69`, `app/Services/Notifications/AppPush/FcmAppPushSender.php:96–111`.

**What is wrong:** The phone deletes its local token before attempting server revocation, ignores failures, and has no durable revocation retry. The server keeps sending to active device rows with a push token. A subsequent sign-in registers a new row and the update action does not transfer the installation's push registration away from the old one. Push reception does not check the active user before showing content; the server also sends a notification payload for background display.

**Real-world failure:** Signing out while offline may leave the previous worker’s alerts arriving on a shared or reassigned phone, even after another worker signs in. Local state reset also does not cancel existing notifications. Actual Firebase delivery on a specific phone has not been reproduced.

**Smallest fix:** Make installation push registration exclusive to the current account, implement durable server revocation/reconciliation with bounded credential retention, clear existing notifications and app-private attachment cache on logout, and suppress account-specific content for unauthenticated or mismatched sessions. Prefer privacy-safe notification text until the authenticated app fetches details. Test offline sign-out, token rotation, account switching and delayed delivery on real devices under owner supervision.

### M-04 — Sequential refreshes can still overlap and multiply server requests
**Severity:** Medium · **Repo:** lodge-nyala-staff · **Locations:** `ui/StaffController.kt:166–199,221–237,255–278`; `ui/StaffApp.kt:129–138`; `ui/MessageScreens.kt:350–356`; `MainActivity.kt:75–78`; `data/StaffRepository.kt` (15-second connect and 30-second read timeouts).

**What is wrong:** The five refresh stages are now sequential within one `reloadAll()`, but `refresh()` launches a fresh job every time; only pull-to-refresh has a busy flag. The home timer, push arrival and separate five-second thread refresh can overlap; `fetchDay()` itself makes two requests, and upcoming tasks can request the same endpoint twice.

**Real-world failure:** A slow server or a burst of pushes causes more requests while previous ones are still running, recreating part of the 512 MB server pressure and potentially applying stale data. The exact peak concurrency was not measured.

**Smallest fix:** Use one single-flight refresh loop per session with a conflated refresh signal, await completion before polling again, coalesce chat refreshes and fetch upcoming tasks/planned days in one response. Add jitter and backoff when offline or rate-limited. Test a slow fake repository and assert a bounded in-flight count.

### M-05 — Read-notification race is not fully closed
**Severity:** Medium · **Repos:** lodge-nyala-staff and baseline-lodge · **Locations:** Staff `push/StaffPush.kt:91–104,141–146`, `push/StaffMessagingService.kt:32–36`, `MainActivity.kt:67–78`, `ui/StaffController.kt:305–324`; Laravel `app/Services/Notifications/AppPush/FcmAppPushSender.php:104–106,121–129`.

**What is wrong:** Checking the time and cancelling the tagged notification is not synchronized with updating the time and posting a notification. Also, the timestamp is process-local and is updated only in `StaffPush.show()`, whereas the server supplies a background notification payload which may be displayed without that callback.

**Real-world failure:** A newer alert can disappear when an older zero-unread response clears it, or after a background arrival that was not recorded by the process. The latter's precise Android/FCM behavior requires real-device testing; the check-then-cancel race is visible in the source.

**Smallest fix:** Serialize notification updates and clears; reconcile a monotonic server message/unread version with the notification generation. Ensure background arrivals participate in the same mechanism or avoid clearing based on an unversioned stale count. Test new push between the time comparison and cancellation, after process death, and when permission/channel settings change. Existing controller tests at `StaffControllerTest.kt:345–390` cover count ordering but not Android notification posting/cancellation.

### M-06 — Offline retry state is volatile and task retry keys are not retained reliably
**Severity:** Medium · **Repo:** lodge-nyala-staff · **Locations:** `ui/StaffController.kt:50–68,116,358–415,461–526,552–560`; `data/StaffRepository.kt:220–228`.

**What is wrong:** Pending messages and the single `unsent` key are ViewModel memory only; another task/feature action overwrites the one retained key. Non-`Offline` responses clear task/feature retry keys even when a 409 `in_progress` is mapped to refusal by the repository.

**Real-world failure:** Android process death loses an unsent message and its retry identifier. After a timeout followed by another action or an in-progress response, retrying the first mutation can use a different key, defeating the middleware’s replay guarantee. Whether an individual task duplicates depends on server-side business guards.

**Smallest fix:** Persist a bounded, account-scoped encrypted outbox for mutations promised as retryable, with a stable key per operation until its outcome is known; distinguish definitive refusal from uncertain/in-progress outcomes. Do not automatically replay another account’s queue. Clearly label unsent work and reconcile with the server before retrying uncertain results. Add process-restart and interleaved retry tests.

### M-07 — File picker reads the entire file before applying the 10 MB limit
**Severity:** Medium · **Repo:** lodge-nyala-staff · **Locations:** `ui/OutgoingFiles.kt:60–106`; `data/StaffApi.kt:321–332`; `ui/MessageScreens.kt:473–485`.

**What is wrong:** The picker calls `readBytes()` on an arbitrary content stream before checking the permitted size, then may decode and re-encode the image. The client limits the final bytes, not the amount read from the provider.

**Real-world failure:** Selecting a very large PDF or photo can terminate the staff app before it has a chance to reject or shrink it, particularly while several attachments are retained.

**Smallest fix:** Check known size metadata first and read through a bounded stream even when metadata is absent or incorrect. For photos, inspect dimensions and decode a sampled image directly from a bounded input. Reject oversized input clearly and test both a huge and an unknown-length content stream.

### Staff app remaining checks — unconfirmed / not reviewed

- Both Android apps use AES-GCM with Android Keystore and encrypted token values in DataStore (`data/KeystoreTokenStore.kt:27–59`); staff manifest disables backups, and its FileProvider is non-exported. This confirms design, not the security of the final APK or installed device.
- Staff PDFs are saved in private cache and shared via read-only FileProvider (`ui/Attachments.kt:192–208`). No purge is present in the inspected controller logout path. Complete cache/URI grant cleanup across all screens and third-party viewers remains unconfirmed; external viewers can retain a copy.
- Attachment HTTP response uses `@Streaming`, but `StaffRepository.kt:186–192` reads it into a byte array. Verify server download limits and in-memory image caches. No blanket finding of path traversal or cross-worker server authorization is made.
- Entire feature-action dispatch, all Compose screens, navigation, dynamic forms, all API policies, data-at-rest scans, all dependency/commit history and every unit-test assertion remain unreviewed. Notification channel and tags were inspected, actual sound/permissions/delivery were not.

## 5. Android TV application (a93ca9e)

For all Kotlin paths in this section, the prefix is `app/src/main/java/za/co/nyalalodge/tv/` unless stated otherwise.

### H-09 — Network loss preserves a personal welcome indefinitely
**Severity:** High · **Repo:** lodge-nyala-tv · **Locations:** `ui/TvController.kt:96–121,137–138`; `ui/TvApp.kt:138–179,361–405`; `data/OfflineCopy.kt:11–18`; Laravel `app/Services/SmartTv/TvHome.php:43–81,94–115`; `docs/SMART_TV_PROMPT.md` (Step 7 offline requirements).

**What is wrong:** If a home request fails after a successful response, the controller keeps the full old `HomePayload`, including greeting and stay key, and merely sets `connectionProblem=true`. Every retry repeats that behavior indefinitely, bypassing the deliberately non-personal `OfflineCopy`.

**Real-world failure:** A TV that loses internet before checkout may still greet the outgoing guest by name when someone else enters the room, and guest service tiles remain available based on stale data. The Laravel stay-key validation still protects the inspected mutations against an old key; it cannot retract information already on the screen.

**Smallest fix:** Use a bounded freshness deadline for personal state, immediately or within a deliberately short approved grace period; then switch to a generic offline screen and remove all personal state/guest-service actions. Test a prolonged outage during turnover. Existing `TvControllerTest.kt:129–145` explicitly expects the stale home to be kept, while the restart test at 146–180 checks only the safe disk copy. Update the first test to reflect the privacy requirement.

### H-10 — Guest service screens retain prior-stay data and accept late replies across turnover
**Severity:** High · **Repo:** lodge-nyala-tv · **Locations:** `ui/TvViewModel.kt:54–69`; `ui/TvApp.kt:75–90,138–190,202–211`; `ui/GuestServices.kt:62–90,125–170,175–218`; `ui/RoomServices.kt:71–109,197–261`; `ui/StayScreens.kt:51–75`; Laravel `app/Services/SmartTv/TvHome.php:67–74,89–92`; `app/Http/Controllers/Api/Tv/GuestServicesController.php:33–48,74–85,109–118`.

**What is wrong:** The backend supplies a changing stay key, but the ViewModel does not observe it to reset guest services; the UI resets the page only when `home` becomes null, not when its stay key changes. Guest/room controllers keep their prior payloads and apply asynchronous results without checking which stay was current when the request began. Cart cleanup is conditional on a cart existing, and the checkout cleanup resets only two room-service flows.

**Real-world failure:** On a room move, reception checkout or rapid new check-in, the next guest can briefly or persistently see the previous guest’s messages, requests, orders or bill while a new fetch is pending or failing. Late responses can restore old data even after a screen is reset. This is a local privacy defect; it does not establish that the server lets a device retrieve another room’s records.

**Smallest fix:** Bind every guest data flow and retry key to `(device/session, stayKey)`; on any change, revocation, disable or expiry atomically cancel prior jobs, clear all personal data/drafts/checkout state and navigate to Home. Never render a response for an outdated generation. Require current stay before guest actions. Add turnover and delayed-response tests with two distinct stays and a failed network refresh.

### M-08 — Pairing collection can issue a token after the stated code expiry
**Severity:** Medium · **Repos:** baseline-lodge and lodge-nyala-tv · **Locations:** Laravel `app/Services/SmartTv/DevicePairing.php:35–56,62–97,110–134`; TV `data/TvRepository.kt:111–124`; `ui/TvController.kt:70–93`.

**What is wrong:** Staff pairing checks `isExpired()`, but token collection checks expiry only while the device has not yet been paired. Once paired, possession of the matching collection secret can retrieve the encrypted token after expiry until the pairing record is cleaned up or otherwise invalidated. The collection also consumes the token before the client confirms durable receipt.

**Real-world failure:** A delayed client can obtain a device token outside the stated ten-minute window. If the response is lost after the server consumes it, the TV must pair again and can leave an orphaned device row. The secret is separate from the visible code; this is not a finding that anyone who sees the short code can obtain the token.

**Smallest fix:** Enforce collection expiry regardless of pairing state; explicitly expire unused device credentials and reconcile abandoned pairings. Provide a safe limited retry/acknowledgment protocol if desired. Test late collection, revoked-before-collection and lost responses without any real device.

### M-09 — TV image loader does not bound downloaded bytes or decoded pixel count
**Severity:** Medium · **Repo:** lodge-nyala-tv · **Locations:** `data/RemoteImages.kt:17–44`; `ui/TvApp.kt:254–264`.

**What is wrong:** `RemoteImages` reads the whole response into memory, downsamples only using width, and caches six images by count rather than bytes. Tall images or large compressed responses can bypass the intended screen-sized memory bound.

**Real-world failure:** A large configured photo can slow or crash an older box, particularly while rotating backgrounds and retaining cached bitmaps. Actual memory consumption on a specific device was not measured.

**Smallest fix:** Bound transfer length, both image dimensions and total decoded pixels before decoding; use a byte-sized LRU cache. Test oversized and extreme-aspect-ratio assets and verify peak memory on supported hardware.

### TV polling, pairing and device observations — not complete

- Home polling is sequential, clamped to 15–600 seconds (`TvController.kt:97–124`), heartbeat every five minutes (140–153); pairing every five seconds and reconnect retries every 15 seconds. The loop is ViewModel-scoped and is not conditioned on screen visibility. `GuestScreens.kt:82–86,323–327` adds 30-second request and 15-second message polling; `StayScreens.kt:52–57` adds 60-second stay polling. Screen-level loaders start jobs without awaiting prior jobs. Use single-flight requests, exponential bounded backoff/jitter, and measure combined traffic on the 512 MB server. Actual configured intervals and production concurrency are unconfirmed.
- `DevicePairing.php` uses separate secret, hashed token, expiry when pairing, row locks and authorization; TV stores bearer token encrypted. `TvHome.php:33–38,89–92` uses the device room and an HMAC stay key. The inspected requests/messages controller derives the stay server-side rather than trusting a client room identifier. All food, checkout, stay, multi-room-booking and race paths need full service/policy testing; cross-room isolation is not fully certified.
- Maintenance PIN verification is server-based. Offline screen directly offers network settings (`TvApp.kt:319–323`; `DeviceControl.kt:143–148`). Whether this permits escape from Managed mode or other unauthorized settings depends on the actual firmware and policy; unconfirmed. Real launcher/lock-task behavior, boot/update handling, entertainment logout/privacy reset, announcements/overlay, device-admin provisioning and physical turnover checklist are not reviewed end-to-end. No TV was contacted.
- Complete review of all remaining Kotlin UI files, build inputs, dependency history and test assertions is outstanding.

## 6. Tests and evidence gaps

The owner reports the three passing suites in the summary above, run on 8 Dec 2026. The reviewer did not execute any test, Gradle build, database query or Cloud command. `phpunit.xml:25–41` declares PostgreSQL and `baselineCL_testing`, blank DB URL and fake mail settings; `tests/Pest.php:16–24` includes refresh/truncation traits. Resolved connection and run provenance were not inspected. Never run against `baseline_lodge*` or production.

Highest-priority regression cases: guest log redaction (H-01), idempotency interruption/reconciliation (H-02), ambiguous/inactive employee match (H-03), mail shutdown and oversized inputs (H-04–H-06), staff cross-session late response/401 and offline logout push (H-07–H-08), TV prolonged offline and turnover late reply (H-09–H-10), migration prerequisites (M-01), UID recovery (M-02), RSS monitoring (M-03), single-flight refresh (M-04), push clear/post race (M-05), durable retry keys (M-06), bounded picker input (M-07), pairing expiry/lost response (M-08), bounded image decode (M-09). Existing test code was sampled, not fully reviewed. No claim is made that these tests fail today or that all existing assertions are meaningful.

The owner’s unit-test results are positive but cannot establish Android Keystore behavior, installed APK identity, actual background notification delivery, lock-task/boot behavior, real hardware privacy reset, production load capacity or payment/SMS integration readiness. Those need evidence from approved test environments or owner-run device checks; no further device contact is authorized by this review.

## 7. Release readiness

### B-01 — Live online payment provider is not implemented
**Severity:** Blocker · **Repo:** baseline-lodge · **Locations:** `app/Services/Payments/PaymentGatewayManager.php:16–26`; `app/Services/Payments/Gateways/FakeGateway.php:28–32`; `app/Http/Controllers/Site/BookingPaymentController.php:25–58`; `docs/PRODUCTION_CHECKLIST.md:15–16`; `docs/PENDING_DECISIONS.md:15`.

**What is wrong:** The manager only resolves the fake gateway, whose constructor explicitly refuses production. The online card/Instant EFT payment controller invokes this manager. Changing an environment driver name alone cannot provide a functioning real gateway.

**Real-world failure:** Guests who try an offered online payment path can receive an application error or be unable to pay. No real payments can be processed through the inspected gateway implementation. Ordinary bank-transfer workflows are separate; no claim is made that they are broken.

**Smallest fix:** For an intentionally EFT-only pilot, explicitly disable online payment choices and reject online checkout gracefully before gateway resolution; approve that reduced scope. Otherwise implement the approved live provider, sandbox payment/refund/signature/idempotency checks and production readiness validation before enabling the methods. Do not enable the fake gateway in production.

### B-02 — Live SMS and WhatsApp providers are not implemented
**Severity:** Blocker · **Repo:** baseline-lodge · **Locations:** `app/Services/Messaging/MessageProviderManager.php:17–24`; `app/Services/Messaging/Providers/LogProvider.php:35–44`; `docs/PRODUCTION_CHECKLIST.md:17–19`; `docs/PENDING_DECISIONS.md:15`; `app/Services/Operations/ProductionReadiness.php:48–52`.

**What is wrong:** The manager resolves only a log provider, which does not send any message but returns a receipt with `delivered: true`. The specification requires SMS for booking confirmation and guest portal codes; email and click-to-chat cover only some alternative workflows. The readiness code itself treats log-only SMS as a failure.

**Real-world failure:** Required messages are not transmitted, and a log-only delivery receipt can be misleading. Guests relying on SMS may not receive booking confirmations or portal access codes. WhatsApp click-to-chat is not automated delivery. The actual production environment settings remain unconfirmed.

**Smallest fix:** Implement and sandbox-test the approved SMS provider, accurately represent simulated delivery, and disable/clearly label any unavailable automated channel. If the owner approves a smaller pilot, provide a tested alternative for guest access and confirmations and document the explicit exception. Do not claim the full specified release is ready while required communication channels are missing.

### Release checklist — all items require evidence, not merely checked boxes

The retrieved `docs/PRODUCTION_CHECKLIST.md:5–53` contains unchecked boxes. This is a documentation snapshot; actual production completion is unconfirmed unless the source implementation above establishes a gap.

| Checklist area | Outstanding verification / acceptance evidence |
|---|---|
| Client decisions (lines 5–8) | Approved real room/rate/occupancy content, photos, contacts, menu, services, duties, shifts and cleaning times; legal/tax review of POPIA, guest register, VAT, biometrics and retention. |
| Demo data (10–13) | No demo seeders or active demo users/records in production; named individual accounts; privileged 2FA. No production data was accessed. |
| Providers (15–20) | B-01 and B-02 confirmed source gaps; SMTP delivery and SPF/DKIM/DMARC, spend caps, approved templates, optional VAPID/virus scanning/channel manager/iCal/Hikvision readiness all unconfirmed. |
| Server/security (22–32) | Production environment, debug off, HTTPS and cookies, APP_KEY handling (presence only), PostgreSQL isolation, approved migrations/seeders, assets/caches/OPcache, private storage, supervised workers or an approved sync-queue alternative, scheduler, CSP decision, live-domain login/reset rate limiting. No configuration secrets inspected. |
| Backups (34–37) | Archive encryption configured, off-site destination, successful backup and isolated restore evidence, backup failure notification. No restore command run. |
| Monitoring (39–42,50–53) | Exceptions reviewed, log rotation, uptime/disk alerts, daily report received, production performance and load-test evidence. Recent OOM mitigation not independently validated in production. |
| Go-live (44–48) | Redirect mapping, checked historical imports, pilot/UAT sign-off, staff training, business ownership of accounts and infrastructure. |

### Pending decisions inventory

From `docs/PENDING_DECISIONS.md:7–30` (actual settings/approvals unconfirmed):

- PEND-01: online/manual hold durations. PEND-02: late-EFT handling is implemented as an attention/reinstate-or-refund workflow; verify approval. PEND-05b: deposit percentage still uses a development default in the document. PEND-03: payment ordering and documented bank-transfer-only WhatsApp bookings; verify public checkout configuration.
- PEND-04: rates, capacities, descriptions, photos, remaining room-number mappings, contact details, portal information and remaining menu items. Breakfast is documented as decided; do not invent missing values. PEND-05: policy pages and check-in/out decisions documented; cancellation charges not automatically calculated. PEND-06: verify approved override authority. REC-04: confirm mandatory register fields with adviser.
- PEND-07/07b: payment/SMS/WhatsApp/channel providers, message spend limits and automatic iCal fetching. PEND-08: custom versus hybrid PMS decision. PEND-09: budget/approver. PEND-10: languages. PEND-11: retention periods and enforcement. PEND-12: escalation timing. PEND-13: production non-functional targets. PEND-15: inspection score/pass mark. PEND-16: AI provider, budget, automatic sorting and privacy notice. PEND-14/14b: optional extras/feedback, feature flags and any legal wording. WA price-list expiry/follow-up defaults also require confirmation.
- PEND-17: deferred TV push, remote updates and other optional features are not mandatory release defects if explicitly excluded. PEND-18: TV Wi-Fi room mapping, reception phone, maintenance PIN, promotions and photos. PEND-19: Firebase setup is documented; real staff push and iOS/APNs readiness need evidence as applicable. Do not inspect service-account credential contents.

### Android packaging and repository continuity — release evidence outstanding

Both GitHub repositories now exist and are private at the requested commits. The no-remote issue from the initial brief is superseded. No need to publish them again; verify local remote and branch protection separately. The website repo remains public according to GitHub metadata.

Both Android `app/build.gradle.kts:37–42` release blocks have no explicit production signing configuration in the inspected source. Signing may be supplied externally; actual APKs, merged manifests, signing certificates, embedded URLs/secrets, debuggability, build variants, version provenance, and release installation/upgrade behavior are **NOT REVIEWED** because APKs are not in the repositories. The earlier description of unsigned debug builds is not independently verified; ordinary debug APKs are generally debug-signed. `lodge-nyala-staff/app/build.gradle.kts:7–11` enables Firebase only when a local configuration file exists, so a Git checkout alone cannot prove the built APK has FCM enabled. No credential values were opened. Require owner-controlled release signing, an artifact tied to a commit, approved configuration and a release-mode device acceptance check before distribution.

## Release recommendation

**NO — do not sign off the full release.** There are 2 verified source blockers (live payments and required SMS delivery), 10 high and 9 medium findings. First fix the account/stay privacy boundaries (H-07–H-10), logging and interruption risks, and keep the 512 MB instance under observation. Then resolve or formally exclude unsupported integrations for an explicitly limited pilot, reconcile the checklist and pending decisions, complete all remaining source/commit reviews and verify production headroom. The owner’s passing tests (945 Laravel + 38 staff + 38 TV) are useful but do not eliminate these issues. No code, repositories, database, devices or infrastructure were changed. Only this report was updated in the review environment.
