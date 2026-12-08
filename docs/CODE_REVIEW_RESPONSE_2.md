# Second response: to the independent verification

**Answered:** [`CODE_REVIEW_VERIFICATION.md`](CODE_REVIEW_VERIFICATION.md), kept exactly as received (commit `c6dc582`).
**Earlier documents, unchanged:** [`CODE_REVIEW.md`](CODE_REVIEW.md), [`CODE_REVIEW_RESPONSE.md`](CODE_REVIEW_RESPONSE.md).
**Date:** 8 December 2026.

As before, every status here is the implementer's claim. Nothing is independently verified until the reviewer re-checks it.

**Commits.** Website: after `35452b8`, on branch `review/code-review-fixes` once pushed. Staff app: after `a7fec8f`. TV app: after `75f139e`. No new dependency, service, background process or hosting cost was added.

## Where the first response was wrong

The verification caught claims in the first response that the code did not support. They are corrected here rather than argued.

| First response said | What was true | Now |
| --- | --- | --- |
| H-03: zero or several matches "record the name" | Only several did; a name with no match was silent. Pending employees could match. | Fixed in `e2f602e` |
| H-06: conversions "decode the full image before this listener runs" | Wrong the other way: the listener runs first (see Disputed, below). | Corrected |
| H-06: an over-budget picture "left as uploaded" was an acceptable remainder | It left location data on a public picture. | Fixed in `587d9c4` |
| H-08: server clears the address when "a device registers" | Only on a later update, not at sign-in. | Fixed in `0ea27a7` |
| H-09: home kept "at most two minutes" | Only checked when a request failed. | Fixed in TV `f84d317`; see the honest limit there |
| H-10: "Fixed" | The typed message and the open page survived a stay change. | Fixed in TV `f84d317` |
| M-04: "single-flight" | Pull-to-refresh and the chat poll ran beside it. | Fixed in staff `df9e704` |

A further defect, not in either review, was found while making pictures fail closed: **profile photos sent from the staff app were never cleaned of location data.** The cleaner failed on the stored file's name (no picture extension) and the failure was swallowed. Fixed in `0ea27a7`; the existing test `MP-08 EMP-01 sends a new profile photo…` now exercises it, and would have returned an error before the fix.

## New findings N-01 to N-09

| ID | Severity | Status | Commit |
| --- | --- | --- | --- |
| N-01 | High | Fixed | staff `df9e704` |
| N-02 | High | Fixed (one part by design, noted) | staff `df9e704`, web `0ea27a7` |
| N-03 | High | Fixed (Compose layer not unit tested) | TV `f84d317` |
| N-04 | High | Partially Fixed | web `40a04a4` |
| N-05 | High | Fixed (Imagick branch still not run) | web `587d9c4`, `0ea27a7`, `a2f2fd8` |
| N-06 | Medium | Fixed | web `40a04a4` |
| N-07 | Medium | Fixed | TV `f84d317` |
| N-08 | Medium | Fixed | staff `df9e704` |
| N-09 | Medium | Fixed | web `e2f602e` |

### N-01: sign-out racing a new sign-in. Fixed
**Change.** `StaffController` runs start, sign-in and sign-out one at a time, in the order asked (`turn`, a fair mutex). A sign-in made straight after a sign-out waits until that sign-out has finished with the token. `TokenStore.clearIf(token)` compares and clears in a single DataStore edit, so a late 401 can only remove its own token.
**Tests.** `StaffControllerTest`: "VERIFY N-01 a sign-in made straight after a sign-out waits until that sign-out has finished with the token". `HttpStaffRepositoryTest`: "VERIFY N-01 signing out never touches a token saved after it, and a late 401 clears only its own token".
**Limit.** The tests use the in-memory token store. The real `KeystoreTokenStore` needs Android and is not unit tested.
**Cost.** A sign-in now waits for a sign-out's server call to finish or fail first.

### N-02: revocation durability and address ownership. Fixed
**Change, app.** `TokenStore.moveToOwed()` removes the phone's token and adds it to an encrypted queue of owed sign-outs in one DataStore edit: there is no moment where it is in neither place. The queue holds up to five; each is sent until the server answers 2xx or 401.
**Change, server.** New `ClaimPushAddress` action, used at sign-in as well as on update. It runs in a transaction under a PostgreSQL advisory lock, so two phones registering at once take turns.
**Tests.** `HttpStaffRepositoryTest`: "VERIFY N-02 every sign-out still owed is sent…". `StaffSignInTest`: "VERIFY N-02 takes the push address away from the earlier person when the next one signs in on the same phone".
**Not done, by choice.** A unique hash column for the address was not added; the advisory lock gives the same exclusivity without a migration. The scan still decrypts each device row, which is fine for a lodge's handful of phones and would not be for thousands.
**Not tested.** Two genuinely simultaneous registrations.

### N-03: guest screens across a stay change. Fixed
**Change.** `TvController` calls `onStayChanged` before it publishes any screen for a different stay, so the reset and the new home are no longer two separate events. `TvApp` returns to the home page when the stay changes. The typed message in `MessagesScreen` is tied to the stay. A room with no stay shows no earlier requests or messages.
**Tests.** `TvControllerTest`: "VERIFY N-03 the earlier stay is dropped before the next stay's home screen is published, never after". `RoomServicesTest`: "VERIFY N-03 when the stay changes the food order and bill screens are emptied, and a late answer is never shown" (the test the first response lacked).
**Limit.** The Compose changes (page reset, typed text) are read-verifiable only: this project has no UI test set-up. They need a check on a real TV.

### N-04: oversized and unknown-size email. Partially Fixed
**Change.** A message whose size the server does not give is treated as over the limit and never fetched whole. The header block is cut at 64 KB before it is read. The notice carries the server UID, so two oversized emails without a Message-ID stay two emails.
**Test.** `MailSyncTest`: "VERIFY N-04 never fetches an email whole when the server does not say how large it is".
**What remains.** (1) The notice is still stored as the message; there is no "fetch the original" action, and raising the limit later does not bring the full email in. Webmail remains the way to read it. (2) An accepted message up to 10 MB is still held whole in memory while it is stored. (3) Still not run against a real IMAP server.

### N-05: unsafe picture fallback. Fixed
**Change.** A picture that cannot be cleaned safely is now removed and the upload fails with a plain message. That covers: over the pixel budget where ImageMagick is absent, over a hard ceiling (80 megapixels) anywhere, unreadable dimensions, and any failure while cleaning. The same check runs earlier, as a validation rule on every admin picture upload (`CleanablePicture`), so the person is told at once. ImageMagick's limits are set for one picture and restored afterwards, with a disk limit added.
**Tests.** `CloudStorageTest`: the H-06 test now asserts refusal and that no stored file contains the location marker; plus "VERIFY N-05 removes a picture that cannot be read at all…" and "VERIFY N-05 tells the person choosing a picture why it is refused…".
**Still not run.** The ImageMagick shrink branch (no ImageMagick on the laptop). On Cloud, where it exists, over-budget JPEGs take that branch. It should be tried on staging before release.
**Behaviour change.** A failure while cleaning used to be swallowed and the picture kept. It now fails the upload.

### N-06: missing-email counter. Fixed
**Change.** The counter's key includes the folder's UIDVALIDITY, is cleared when the email arrives, and is cleared when the email is finally passed over. Passing over writes a warning with the mailbox, folder, UIDVALIDITY and UID.
**Tests.** `MailSyncTest`: "VERIFY N-06 says in the log which email was passed over…" and "VERIFY N-06 starts counting afresh once an email has arrived…".
**Unchanged on purpose.** The third failure still moves on. The alternative is one unreadable message blocking a mailbox for ever. It is now recorded instead of silent.

### N-07: the two-minute limit depended on polling. Fixed
**Change.** A separate timer takes the home screen down, whatever the request loop is doing. The controller's clock is now `System.nanoTime`, which cannot be set back.
**Test.** `TvControllerTest`: "VERIFY N-07 the guest's name comes off the screen by the clock alone, even while a request to the lodge is hanging".
**Honest limit.** The deadline is the poll interval plus two minutes, counted from the last answer. It cannot be shorter than the poll interval, because between polls a healthy TV has heard nothing new either. With the current 20-second setting that is about 2 minutes 20 seconds; with a 10-minute poll it would be 12 minutes. The two minutes is an engineering value awaiting the owner's approval.

### N-08: refresh triggers overlapping. Fixed
**Change.** Pull-to-refresh joins the single reload instead of starting its own. The chat's 5-second poll does not fire while a full reload is running.
**Test.** `StaffControllerTest`: "VERIFY N-08 pulling down while a reload is running joins it…".
**What remains.** Opening a screen (`loadTasks`, `loadConversations`, `openThread`) still makes its own request. Those are one request each, on a tap. The duplicate "upcoming" request is unchanged.

### N-09: seeder matching. Fixed
**Change.** Only Active employees match. Names with no match are collected in `$missingPeople` and reported.
**Test.** `WorkforceDutiesTest`: "VERIFY N-09 gives no duties to someone still waiting for approval, and reports every name it could not place".
**Not done.** Existing assignments are not audited or repaired by this change.

## Original findings the verification downgraded

| ID | Verification | Now | What changed since |
| --- | --- | --- | --- |
| H-02 | Partial | Partially Fixed | App marks a non-conflict 409 as uncertain and keeps the retry key (staff `df9e704`). Tests: "VERIFY H-02 …" in both staff test classes. Server atomicity unchanged. |
| H-03 | Partial | Fixed | N-09. |
| H-05 | Partial | Partially Fixed | N-04. |
| H-06 | Partial | Fixed, Imagick branch unrun | N-05. |
| H-07 | Partial | Fixed | N-01. |
| H-08 | Partial | Partially Fixed | N-01, N-02. Push text is still personal: see decisions. |
| H-09 | Partial | Fixed | N-07. |
| H-10 | Partial | Fixed, UI layer untested | N-03. |
| M-02 | Partial | Fixed | N-06. |
| M-03 | Partial | Partially Fixed | Restart line now carries the process size. Nothing else; the verification allows this to follow a pilot. |
| M-04 | Partial | Fixed for reloads | N-08. |
| M-05 | Partial | Partially Fixed | Clearing at sign-out takes the same lock. Background and process-death cases unchanged. |
| M-06 | Not verified | Outstanding | Only the retry-key part above. No durable outbox. |
| M-08 | Partial | Fixed, one point for the owner | A cancelled or switched-off TV gets no token (web `0ea27a7`). Test: "VERIFY M-08 hands no token to a TV that was cancelled or switched off…". The two-minute hand-over after pairing is kept: see decisions. |
| M-09 | Partial | Unchanged | Needs measuring on a real TV. |
| M-01, B-01, B-02 | Not verified | Outstanding | No change. |

## Disputed

**H-06, "conversions run before the listener".** The verification repeats this from the first response, which was mistaken. In the installed media library, `Filesystem::add` fires `MediaHasBeenAddedEvent` and only then calls `createDerivedFiles` (`vendor/spatie/laravel-medialibrary/src/MediaCollections/Filesystem.php`, lines 41 and 43). The website sizes are therefore always made from the cleaned picture, and since N-05 an unsafe picture is removed and the exception stops the conversions from being made at all.

**H-08, "deleting a Firebase token at sign-out cannot solve offline delivery".** Agreed, and it supports not doing it. The remaining exposure is a message already queued for a phone that is signed out and offline. Only notification text that carries nothing personal closes that fully. That is a product decision, listed below.

## Decisions needed from the owner

1. **B-01, B-02:** pilot without online payment, SMS and WhatsApp, or approve providers.
2. **Push notification text:** keep showing who wrote and the start of the message, or show only "New message" so nothing personal can appear on a shared phone.
3. **TV grace period (N-07):** two minutes after a missed poll, or another value.
4. **TV pairing (M-08):** keep the two-minute hand-over after staff pair a TV, even when the on-screen code's ten minutes run out during it, or cut it off at the code's expiry.
5. **M-06:** build the offline outbox before the pilot, or run the pilot online-first with staff told to check before repeating.
6. **Repository visibility:** the website repository is public and now holds three review documents describing weaknesses.

## Test runs

| Project | Command | Result |
| --- | --- | --- |
| Website | `php artisan test --compact` (serial, PostgreSQL `baselineCL_testing`) | 967 tests, 967 passed (4,923 assertions) at `a2f2fd8`. An earlier run at `0ea27a7` had 1 failure (a picture removed by the virus check was refused a second time), fixed in `a2f2fd8` |
| Staff app | `gradlew testDebugUnitTest assembleDebug` at `df9e704` | 51 tests, 0 failures; debug APK built |
| TV app | `gradlew testDebugUnitTest assembleDebug` at `f84d317` | 45 tests, 0 failures; debug APK built |

## Still needs a real device or live service

None of these can be shown by the unit tests, and none has been done:

- A real SIGTERM to the mail listener on Linux (H-04).
- A real IMAP mailbox with an oversized and an ordinary email (H-05, N-04).
- ImageMagick shrinking a large JPEG, PNG and WebP on staging (N-05).
- Two phones, offline sign-out, next person signing in, notifications in foreground and background (N-01, N-02, M-05).
- A real TV through a guest change-over, with a page open and text typed (N-03, N-07), and with large pictures (M-09).
