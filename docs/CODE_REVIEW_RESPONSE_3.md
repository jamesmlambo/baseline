# Third response: to the second independent verification

**Answered:** [`CODE_REVIEW_VERIFICATION_2.md`](CODE_REVIEW_VERIFICATION_2.md), kept exactly as received (commit `bdaf1e8`).
**Earlier documents, unchanged:** [`CODE_REVIEW.md`](CODE_REVIEW.md), [`CODE_REVIEW_RESPONSE.md`](CODE_REVIEW_RESPONSE.md), [`CODE_REVIEW_VERIFICATION.md`](CODE_REVIEW_VERIFICATION.md), [`CODE_REVIEW_RESPONSE_2.md`](CODE_REVIEW_RESPONSE_2.md).
**Date:** 8 December 2026.

Every status here is the implementer's claim. Nothing is independently verified until the reviewer re-checks it. No test in this round was run on a phone, a TV, a real mail server, or a server with ImageMagick.

**Commits.** Website, branch `review/code-review-fixes`: `bdaf1e8`, `b5bdcbd`, `7676694` and the commit that adds this file. Staff app: `59d91aa`. TV app: `9b3db05`. Nothing was merged into `main`.

**Added in this round.** One database table (`mail_held_messages`, new table only). One setting (`STAFF_DEVICE_IDLE_DAYS`, default 60). No new dependency, paid service, background process or scheduled job.

## The ten new or remaining risks

| ID | Severity | Status | Commit |
| --- | --- | --- | --- |
| R2-01 | High | Fixed | staff `59d91aa` |
| R2-02 | High | Fixed (simultaneous registrations not tested) | web `b5bdcbd`, staff `59d91aa` |
| R2-03 | High | Fixed (ImageMagick shrink path still not run) | web `bdaf1e8` |
| R2-04 | High | Fixed | web `bdaf1e8` |
| R2-05 | High | Fixed | TV `9b3db05` |
| R2-06 | High | Fixed in source (no Compose test, no TV run) | TV `9b3db05` |
| R2-07 | Medium | Fixed | staff `59d91aa` |
| R2-08 | Medium | Fixed | web `bdaf1e8` |
| R2-09 | High | Partially Fixed | web `7676694` |
| R2-10 | Medium | Partially Fixed | staff `59d91aa` |

### R2-01: sign-out shown before it was stored; token overwritten after an offline start. Fixed
**Change.** `StaffController.signOut()` still stops and drops the person's data at once, but the sign-in screen now stays busy until `repository.signOut()` has moved the token to the owed queue in one DataStore edit. That call no longer touches the network. Closing the app at any point either leaves the person signed in (nothing stored yet) or signed out for good; it can no longer show "signed out" and then bring them back.
`HttpStaffRepository.signIn()` moves any token still on the phone to the owed queue before it saves the new one, so a token kept through an offline start is never overwritten. `start()` called again while someone is signed in does nothing.
**Tests.** `StaffControllerTest`: "VERIFY N-01 a sign-in made straight after a sign-out…" (rewritten: the screen is busy and takes no sign-in until the sign-out is stored), "VERIFY-2 R2-01 starting again while someone is signed in leaves their session alone". `HttpStaffRepositoryTest`: "VERIFY-2 R2-01 signing in never overwrites a token still on the phone…", "REVIEW H-08…" (now asserts nothing is sent before the token is moved).
**Not done.** There is still no session number checked on every answer. Cancelling the person's work on sign-out is what protects late answers, as the review notes. The real `KeystoreTokenStore` is still not unit tested; process death was reasoned about, not reproduced.

### R2-02: owed tokens dropped; push address written before its lock. Fixed
**Change, app.** The owed queue has no upper limit any more: `MAX_OWED` is gone and nothing is dropped to make room.
**Change, server.**
- `ClaimPushAddress` is now the only place a push address is written. `UpdateStaffDevice` and `SignInStaffDevice` no longer write it themselves. Inside the transaction it takes the advisory lock, reads the device again with a row lock, and writes nothing if the device has been signed out.
- `RevokeStaffDevice` takes the same lock, so a late update cannot give a signed-out device its address back.
- Any other device holding the same address is the same phone (a push address belongs to one installation), so it is signed out for good: token deleted, `revoked_at` set. This is the server-side end for a sign-out the phone could never report.
- `AuthenticateStaffDevice` now signs a device out for good when its owner is no longer staff, instead of only answering 401. It also signs out a device unused for `operations.staff_devices.idle_days` (60 by default).
- `StaffAppPushNotifier::devicesFor()` skips devices of deactivated people.
**Tests.** `StaffSignInTest`: four new "VERIFY-2 R2-02…" tests (earlier session on the same phone ended and its token refused; no address for a device signed out a moment earlier; lost staff access ends the device and its alerts; idle expiry). `HttpStaffRepositoryTest`: "VERIFY-2 R2-02 a waiting sign-out is never dropped to make room…".
**Not done, by choice.** Still no unique hash column; all writers now go through one serialized transaction, which is the condition the review gave for doing without it.
**Not tested.** Two registrations on separate database connections at the same moment. The tests run inside one transaction and cannot show it.
**Still required before push is switched on.** Neutral notification text (owner decision 2). The review is right that this is not optional on shared phones; push stays off (log driver) until it is done.

### R2-03: ordinary pictures were not explicitly stripped. Fixed
**The review was right.** With ImageMagick installed, the picture library picks it by itself and its save does not strip profiles. On Laravel Cloud an ordinary-size photo could have kept its GPS data.
**Change.** New `App\Support\PictureCleaner`. An ordinary-size picture is always re-encoded with the GD driver, chosen explicitly, which writes pixels only. Over the pixel budget, ImageMagick still reads it reduced and calls `stripImage()`. Either way the saved file is then read back by new `App\Support\PictureInspector`, which walks the JPEG, PNG or WebP structure and refuses the picture if any EXIF, XMP or IPTC block, or a second frame, is found.
Also: moving pictures (APNG, animated WebP) are refused. Picture types that are not JPEG, PNG or WebP are refused, except GIF, which is only accepted as a private chat attachment and is refused if it carries an XMP block. The two pixel limits can no longer be switched off with a setting of zero.
**Tests.** `PictureCleaningTest`: the fixture is a real EXIF block with a GPS section, which PHP's own `exif_read_data` reads a position from. Five stored-file cases (JPEG with GPS, JPEG with XMP and IPTC, PNG with GPS, PNG with XMP, WebP with GPS) each assert the stored file carries nothing. Also "refuses moving pictures and picture types it cannot clean" and "the picture size limits cannot be switched off".
**Not run.** The ImageMagick shrink path: this laptop has no ImageMagick. If it misbehaves on Cloud the read-back check refuses the picture rather than keeping it. To be confirmed on staging.

### R2-04: the original was public before it was cleaned; the write-back was unchecked. Fixed
**Change.** Cleaning no longer happens after storage. New `App\Support\CleaningFilesystem` replaces the media library's own file step: it copies the upload to a local working file, cleans and confirms it there, and only then stores it. An uncleaned picture is never in a bucket. There is no write-back left to go wrong; `MediaFile` is now read-only (virus scan) and checks its copy. If storing fails, the record is removed.
The old `StripImageMetadata` listener is deleted. Smart TV background photos, which are stored without the media library and were not cleaned at all, now go through `PictureCleaner::storeCleaned()` first.
**Tests.** `PictureCleaningTest`: "R2-04 has already cleaned a picture by the time it reaches storage" (reads the bucket at the first moment anything else can), "R2-04 keeps no record of a picture when storage refuses it" (a disk whose write throws), "cleans a Smart TV background photo before it is stored".
**Outstanding.** Pictures stored before this change were cleaned by the old code or not at all. See owner decision 7.

### R2-05: a TV taken off its room could keep the last guest on screen. Fixed
**Change.** On `Unpaired` the controller shows the plain starting screen at once, before pairing is tried. The offline screen is published first, empty, and the kept lodge copy is added afterwards only if reading it takes under three seconds and that screen is still showing. A home request is given up after 30 seconds, so an answer that arrives later is never published. The TV asks at least once a minute whatever the admin setting says, so the longest a name can stay after the lodge stops answering is three minutes, not twelve.
**Tests.** `TvControllerTest`: four new tests (taken off its room with pairing unable to start; stuck storage; late answer; one-minute cap).
**Not done.** The clock still does not count time the TV spent asleep. Not run on a TV.

### R2-06: an outgoing page could act for the next stay. Fixed in source
**Change.** In `TvApp` everything a guest can open is wrapped in `key(stayKey)`. When the stay changes the whole block is discarded in that same frame, including a page that is fading out, so nothing remembered or captured by it survives. A "no stay" answer now resets every field of that screen's state, not only its list.
**Tests.** None new for the Compose layer: this project has no UI test set-up. The existing controller tests still cover the ordering.
**Needs.** A turnover on a real TV with a page open and text typed.

### R2-07: sign-in could wait minutes behind sign-outs. Fixed
**Change.** Telling the lodge about owed sign-outs now runs outside the turn-taking lock after a sign-out, one run at a time, for at most eight seconds in all on the real clock. At start and before a sign-in the same eight-second limit applies.
**Tests.** `HttpStaffRepositoryTest`: "VERIFY-2 R2-07 … gives up after a set time when the lodge does not answer". `StaffControllerTest`: "VERIFY-2 R2-07 a lodge that is slow to hear about a sign-out does not hold up the next sign-in".
**Not done.** The app does not yet tell the person that a sign-out is still waiting to reach the lodge. `owedSignOuts()` exists for it.

### R2-08: a refused replacement lost the photo already waiting. Fixed
**Change.** `EmployeeProfiles::submit()` no longer clears the waiting photo first. The collection holds one file, and the library removes the older one only after the new one is stored. A refused photo throws before that and before anything else is saved.
**Test.** `PictureCleaningTest`: "VERIFY-2 R2-08 keeps the profile photo already waiting when its replacement is refused".
The staff app photo route now also applies the dimension rule, and a refused picture reaches every client as a validation message.

### R2-09: header size, notice identity, skipped mail. Partially Fixed
**Change.**
- Before the size check only size and flags are fetched. A message of unknown size has nothing more fetched, not even headers.
- New table `mail_held_messages` records each email not brought in by mailbox, folder, the folder's numbering (UIDVALIDITY), its number, the reason and its real size.
- An email moved past after three misses is no longer only logged. It is asked for again on later runs (five per run, up to forty tries) and saved when the server hands it over. One held under an older numbering is never fetched under a new one.
- The Mailboxes list shows a "Not brought in" count per mailbox.
**Tests.** `MailSyncTest`: three new "VERIFY-2 R2-09…" tests.
**Still open.**
- For a message known to be oversized, the header block is still fetched whole before it is cut to 64 KB. The mail library offers no partial fetch; mail servers themselves cap header size, but that is their protection, not ours.
- An oversized email still cannot be brought in later by raising the limit. Its record says where it is; it must be read in webmail.
- No real IMAP server was used.

### R2-10: chat read first, then a full reload. Partially Fixed
**Change.** A full reload now waits for an open-chat read that is under way, so the two no longer run side by side in either order.
**Test.** `StaffControllerTest`: "VERIFY-2 R2-10 a full reload asked for while the open chat is being read waits for it…".
**Still open.** Opening a screen starts its own request outside this, and the upcoming-tasks request is still made twice. There is no shared request budget.

## Other items in the table

| Item | Status | Note |
| --- | --- | --- |
| H-02 | Partially Fixed | A 409 is now "uncertain" only for `in_progress` and `outcome_unknown`; any other 409 is a plain refusal. Test: "VERIFY-2 H-02 a plain refusal with the same status…". One pending slot, a new key per delete, and loss on process death are unchanged. |
| M-06 | Outstanding | No durable outbox. Owner decision 5. |
| M-08 | Unchanged | Owner decision 4. |
| M-05 | Unchanged | Depends on neutral push text (decision 2). |
| M-03, M-09 | Unchanged | Need staging measurements and a real TV. |
| M-01, B-01, B-02 | Outstanding | Not started. Owner decision 1. |
| N-09, H-03 | Verified by the reviewer | Earlier assignments still need the owner's eye. |
| Staff profile photo | Fixed | Now covered by a real GPS fixture with no file extension: "VERIFY-2 cleans a photo that arrives from the staff app with no picture extension". |

## Disputes

None in this round. Both earlier disputes were accepted by the reviewer in the narrow form stated. The reviewer's point that conversion order did not prove metadata safety was correct, and led to R2-03 and R2-04.

## Tests

| Suite | Result |
| --- | --- |
| Website (Pest, PostgreSQL `baselineCL_testing`) | 993 of 993 passed, 5,052 assertions, serial, at `7676694` |
| Staff app (JUnit) | 58 of 58 passed; debug build made |
| TV app (JUnit) | 49 of 49 passed; debug build made |

## Decisions for the owner

1. Pilot without online payments, SMS and WhatsApp, or approve providers. (unchanged)
2. Neutral push notification text. The reviewer now calls this required for shared phones. (unchanged)
3. TV: the app now asks at least once a minute and keeps a name at most three minutes after the lodge stops answering. Shorter is possible at the cost of more requests.
4. TV pairing: two-minute hand-over after approval, or strict code expiry. (unchanged)
5. Offline outbox before a pilot, or an online-first pilot with stated limits. (unchanged)
6. Make the website repository private. (unchanged)
7. **New.** Pictures stored before this round: list them and re-clean or replace them, in a separate, backed-up, approved run. Nothing has been touched.
8. **New.** Staff phones are signed out after 60 days without use. Say if another number of days is wanted, or none.

## Not verified by anyone yet

Real SIGTERM and memory under load on Linux; a real IMAP mailbox; ImageMagick on Cloud; two phones with a test Firebase project; a real TV at turnover. These are what the staging environment is for.
