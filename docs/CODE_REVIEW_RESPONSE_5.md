# Fifth response: to the fourth independent verification

**Answered:** [`CODE_REVIEW_VERIFICATION_4.md`](CODE_REVIEW_VERIFICATION_4.md), kept exactly as received (commit `ef8c8eb`, byte-identical to the file supplied).
**Earlier documents, unchanged:** [`CODE_REVIEW.md`](CODE_REVIEW.md), [`CODE_REVIEW_RESPONSE.md`](CODE_REVIEW_RESPONSE.md), [`CODE_REVIEW_VERIFICATION.md`](CODE_REVIEW_VERIFICATION.md), [`CODE_REVIEW_RESPONSE_2.md`](CODE_REVIEW_RESPONSE_2.md), [`CODE_REVIEW_VERIFICATION_2.md`](CODE_REVIEW_VERIFICATION_2.md), [`CODE_REVIEW_RESPONSE_3.md`](CODE_REVIEW_RESPONSE_3.md), [`CODE_REVIEW_VERIFICATION_3.md`](CODE_REVIEW_VERIFICATION_3.md), [`CODE_REVIEW_RESPONSE_4.md`](CODE_REVIEW_RESPONSE_4.md).
**Date:** 8 December 2026.

Every status here is the implementer's claim until the reviewer re-checks it. Each item says which of two things it is:

- **Fixed in source**: the code changed and automated tests cover it. Nothing more is claimed.
- **Verified by functional testing**: the behaviour was exercised on a running system (GitHub's Linux runner, the staging site, or the live site read-only), and the measured result is given.

**Production was not changed.** `main` is still `8c45ef4` (the dependency-security release). Nothing was merged into `main`, the photo hotfix was not released, no production setting was touched, no package was rolled back and nothing was bought. Production was only read, with the owner's permission given on 8 December 2026 for a fixed list of read-only checks.

## 1. Commits

| Repository, branch | Commits in this round |
| --- | --- |
| Website, `review/code-review-fixes` | `ef8c8eb` report added · `a0a72d1` R4-01 to R4-04, R4-07, R4-08, device procedures, release checklist, backup findings · this document |
| Website, `hotfix/photo-privacy` (on GitHub since the owner approved the push, 8 December; not released) | `3cb578c` N-1 · `bf2801f` R4-02 and R4-03 for the same files. Based on `8c45ef4`. |
| Staff app, `review/quality-checks` | `75d60d4` (R4-05, R4-01, R4-08) |
| TV app, `review/quality-checks` | `b216869` (R4-06, R4-01, R4-08) |

**Added in this round.** No dependency, paid service, background process, scheduled job, database table or migration. One staging-only setting, `STAGING_DATABASE=staging`, set on the staging environment so the staging seeder can refuse any other database (R4-07). One new workflow file for checking an older commit by hand (R4-01).

## 2. The ten requested items at a glance

| # | Item | Status |
| --- | --- | --- |
| 1 | N-1 and a narrow photo hotfix from `8c45ef4` | Prepared; on GitHub; its code verified on Linux with and without ImageMagick. **Not released** (section 3). |
| 2 | Read-only check of Cloud's PHP extensions, memory limit, `pg_dump` | Done with permission (section 4). |
| 3 | Are production's scheduled backups being made | Yes: 35 archives, newest 8 December 16:00. None has been restored (section 5). |
| 4 | Backup retention options and cost | Options listed; rates not confirmed; nothing bought (section 5). |
| 5 | R4-01 to R4-08 | Fixed in source, with the limits stated for each (section 6). |
| 6 | Staging cannot reach production | Verified read-only (section 7). |
| 7 | Functional tests on staging that write | Done with made-up records: 52 checks and 8 follow-ups, results in section 8. |
| 8 | Phone and TV test procedures | Written: [`DEVICE_TEST_PROCEDURES.md`](DEVICE_TEST_PROCEDURES.md). **No device has been tested.** |
| 9 | Release checklist | Written: [`RELEASE_CHECKLIST.md`](RELEASE_CHECKLIST.md). |
| 10 | Full checks on each exact candidate | Review branch, both apps and the hotfix's code: green on GitHub (section 9). |

## 3. N-1: the photograph-privacy hotfix

### What was found

The reviewer's reading is correct. At `8c45ef4`, `StripImageMetadata` asks the image library to load and save the picture without saying which tool to use. Where ImageMagick is installed the library chooses it, and ImageMagick keeps the EXIF, XMP and IPTC blocks. A failure is caught and the upload is left as it arrived.

Two facts make this more than theoretical:

- **Production has ImageMagick installed** (section 4). The condition the defect needs is present on the live site.
- The earlier scan of 18 public pictures read only the first 128 KB of each. It does not show that stored pictures are clean.

Whether any picture stored on production actually carries a location was **not** established. Listing or reading stored pictures was not on the list of checks the owner approved, so it was not done.

### What the hotfix is

Branch `hotfix/photo-privacy`, two commits on top of `8c45ef4`, head `bf2801fb70c1f5230126f9a00f76e55d9b271d2b`.

- 10 files, 1,471 lines added, 8 removed. Four existing files touched (`StripImageMetadata.php`, `SmartTvSettings.php`, `bootstrap/app.php`, `config/operations.php`); the rest are new (`PictureCleaner`, `PictureInspector`, `StoredPicture`, `PictureRefused`, two test files).
- **No change** to `composer.json`, `composer.lock`, `package.json`, `package-lock.json`, any migration, any route, or any mail, staff-app or TV-app code. The dependency security updates are untouched.
- No staging gate, demo data or seeder is included, so it must not be deployed to a publicly reachable test site.

What it does:

1. Every JPEG, PNG and WebP upload is re-encoded with GD, which writes only the pixels, whatever other picture software is installed.
2. The result is read back and checked block by block. Only the exact blocks GD writes are accepted (the R4-03 rules: no colour profile, no JFIF thumbnail, exact lengths, PNG check values verified, exact WebP sizes and padding).
3. A picture that cannot be cleaned and confirmed is removed and the person is told why, in plain words. It is never left stored as it arrived.
4. Size limits, so the 512 MB instance is not asked to open something it cannot: up to 12 million pixels is opened in full; above that, ImageMagick shrinks it without opening it in full where ImageMagick is present, and it is refused where it is not; above 80 million pixels it is refused outright.
5. A GIF is not re-encoded. It is accepted only if it carries nothing but the picture, is within the size budget, and has at most 150 frames.
6. Photos for the TV home screen, which do not go through the media library, are cleaned where they are stored.

### Upload paths

| Path | In the hotfix |
| --- | --- |
| Room types, pages, posts and services (header, cover, hero, gallery) | Cleaned (media library) |
| Employee photo, and a profile photo waiting for approval | Cleaned (media library) |
| Housekeeping task photos, work-activity photos | Cleaned (media library) |
| Staff message attachments that are pictures | Cleaned (media library) |
| Guest review photos, proof-of-payment pictures | Cleaned (media library) |
| TV home-screen background photos | Cleaned where stored |
| Pictures attached to emails that **arrive** | Deliberately kept as received (they are records of what was sent to the lodge; they are private and never shown publicly). A picture that cannot be cleaned does not stop the email being saved. |
| Files attached to an email being **written** | Not cleaned: the person chose to send that file as it is. |
| CSV and calendar file imports | Not pictures. |
| The framework's temporary upload folder | **Not covered.** A file waits there, uncleaned and private, between being chosen and the form being saved. |
| Pictures stored before the hotfix | **Not covered.** See "Still to do". |

### Limits of the hotfix, stated plainly

- A media-library picture is cleaned **just after** it is stored, in the same request, not before. For that moment the stored file is the uploaded one. The review branch cleans before storing; bringing that across would have meant replacing the storage layer, which is not a narrow change.
- PDFs and other documents are not cleaned.
- Nothing can remove what is visible in the picture itself.

### How it was checked

- Tests written for it: GPS, XMP, IPTC and comment data removed from the original and every resized copy, on a local disk and on a cloud-style bucket; text in a PNG removed; an uncleanable photo refused with nothing left behind; the outright limit; over-budget behaviour with and without ImageMagick; TV photos; and the R4-02/R4-03 cases.
- Results are in section 9. The production commit carries no workflow files, so pushing the hotfix branch started no checks. With the owner's agreement a second, check-only branch was pushed: `check/photo-privacy-hotfix`, which is the hotfix plus one workflow file. Its first job fails unless that file is the only difference from `bf2801f`. **All jobs passed, with ImageMagick and without it.** The check-only branch is not for release.
- On staging (which runs the review branch, not the hotfix) small and large photo uploads were tested through the staff API: section 8.

### Still to do, each needing the owner

1. **Read the diff**: https://github.com/jamesmlambo/baseline/compare/main...hotfix/photo-privacy (the branch was pushed on 8 December with the owner's approval).
2. **Approve or decline release** of that exact commit.
3. **Until then**, ask staff to avoid uploading new photographs on the live site, or to send them through a tool that removes location data first. This is temporary. No upload route was switched off.
4. **Approve a read-only inventory** of stored pictures (counts only, no content shown) before any decision about cleaning old ones. Nothing is to be deleted or rewritten without a restore that has been proved (section 5).

## 4. Laravel Cloud: what is installed (read-only)

Read on production with the owner's permission. Nothing was written; no setting value that is a secret was printed.

| | Production |
| --- | --- |
| ImageMagick (`imagick`) | Installed, ImageMagick 7.1.2-36 |
| GD | Installed |
| EXIF | Installed |
| PHP memory limit | 256 MB |
| `pg_dump` | Present, version 19.0 |

Also seen, and worth the owner knowing:

- **Production reports its environment name as `staging`.** Debug is off, HTTPS and secure cookies are on, and the staging-site switch is off, so nothing visible depends on it today. It is a settings slip to correct at a release, with approval. It was not changed.
- The instance has 512 MB in all; one PHP request may use up to 256 MB. Two large pictures at once could therefore exhaust it, which is why the cleaner has a pixel budget rather than relying on the PHP limit.

## 5. Backups

Full details are in [`BACKUP_RESTORE.md`](BACKUP_RESTORE.md) › "Checked again on 8 December 2026".

**The scheduled backups are being made.**

| | Production |
| --- | --- |
| Archives found | 35 |
| Total size | 90.47 MB (about 5.1 to 5.6 MB each) |
| How often | Every 4 hours, and once more at 01:30 |
| Newest | 8 December 2026, 16:00 South African time |
| Oldest | 3 December 2026, 20:00 |
| Kept in | The environment's private storage bucket |
| Archive password | Set (not read) |

**What they cover.** The database only. Uploaded files live in the storage buckets and are not in the archives.

**What is not proved.**

- No archive was opened, decrypted or restored. That they exist and are the expected size is confirmed; that they restore is not.
- The archives are in the same private bucket as the application's own private files: one storage account, not an independent second place.
- Whether the owner holds the archive password and the application key outside Laravel Cloud was not checked.
- Staging has no scheduled backups. It holds made-up data only.

**Point-in-time recovery.** One day on each database cluster.

**Options for keeping more, and cost.** Nothing was bought or changed.

| Option | What it gives | What is known about cost |
| --- | --- | --- |
| Longer point-in-time recovery | 7 or 14 days (up to 30), set per cluster | Charged by how much the data changes over the kept period, per gigabyte per month. **The rate was not shown on the pages read.** For a database of about 5 MB it should be small, but that is an estimate, not a quote. |
| Keep more scheduled archives | A longer run of the existing archives | Storage only. A month of nightly archives is under 200 MB. |
| An off-site copy | The archives also written somewhere outside this Cloud account | Depends on the place. A new resource. |
| A restore test | Proof that an archive comes back | Needs a temporary, separate database. A new resource for a short time. |

Recommended, for the owner to decide: read the rate on the cluster's settings page, choose 7 days of point-in-time recovery if it is acceptable, and approve one restore test into a temporary database.

## 6. R4-01 to R4-08

### R4-01: release checks could describe a different commit. Fixed in source; verified on GitHub for a push

- The option to check a different commit was taken out of the release workflow. Every job checks out one commit, and a first job, "Commit checked", fails if that is not the commit GitHub reports for the run.
- All skip logic was removed. Every job runs every time.
- Checking an older commit by hand is now a separate workflow with its own name, "Check a named commit (not a release check)". It cannot produce the Release gate.
- The same was done in the staff and TV apps.

Verified: run 48106597353 on `a0a72d1` shows "Commit checked" and every other job green.

Limits:

- A pull request into `main` has not been run, so the merge result has not been checked this way.
- "Check a named commit" could not be started: GitHub only lets a hand-started workflow run once its file is on the default branch, and it is on the review branch. So `8c45ef4` has no GitHub check run at all (section 9).
- Branch protection is not switched on. That needs the owner's approval.

### R4-02: upload copy limit and cleanup. Fixed in source

- One bounded copy helper is now used by every path that copies an upload, local and remote. It stops at the limit, checks the copied length, closes what it opened and fails if the temporary file cannot be made.
- A write that returns false or stores a different length is cleaned up. Removal is tried twice and checked; a failure is logged without the file's name or content.

Tests: just-over-limit data from a fake stream, a false write, a partial write, a failed delete.

Limits: a public file is visible from the moment it is written until the readback that follows. The readback is a check, not a barrier. A removal that fails twice leaves a stray file and a log line; there is no quarantine area.

### R4-03: the structure check. Fixed in source

- Colour profiles are no longer accepted in any format.
- JPEG: only a JFIF header of the exact length with no thumbnail, an Adobe block of the exact length, and the exact comment line GD writes.
- PNG: header first, once and of the right length; empty end block; check value verified on every block.
- WebP: stated sizes must be exact, padding must be zero, nothing may follow the end.
- GIF: at most 150 frames, the repeat block must have its exact shape, the file must be within the size budget, and frames times canvas must be under the ceiling.

Tests: a made-up picture for each refused shape.

Limits: GIFs are still not re-encoded. They are accepted only as private staff-message attachments and are never shown publicly. Colours in a picture that relied on a profile may look slightly different.

### R4-04: Email Centre timing and locking. Fixed in source. Not tested against a real mailbox

- Time is measured with a clock that only goes forwards.
- The time left is checked before every operation, including the first.
- Held emails and new mail take turns going first from one run to the next, and whichever goes first gets half the time.
- Anything written about a folder (the saved email, the position reached, the last-checked time) is written inside a short database transaction that locks the folder's row and confirms this process still holds the folder's lock. The position is only ever moved forwards against the database's current copy.
- For an oversized email, at most 64 KB of headers is kept.

Tests: two contenders for one folder; a save delayed until after the lock is lost; a slow listing that uses up the time.

Limits:

- One network command can still take as long as the mail server allows; the 30-second limit is per read, not per command. The check comes before each command, not during it.
- For an oversized email the headers are fetched whole before being cut to 64 KB.
- If the lock is lost while one email is being saved, that email is not saved in that run; it is fetched again in the next. No duplicate is created.
- None of this has run against a real mailbox. **The mail listener stays off in production; webmail remains the record.**

### R4-05: staff app sign-out and sessions. Fixed in source. Not tested on a phone

- A sign-out that could not be stored is now written to a small file that survives the app being closed. While it is there, the app does not restore the old sign-in.
- Each sign-in has a mark. An answer that comes back after the sign-in has changed is thrown away.
- A sign-in the app could not save is cancelled at the server.

Tests: 69 unit tests, none failing; run 48104295891 green.

Limits:

- If the phone's storage is failing so badly that neither the sign-in nor the marker file can be written, the app cannot remember the sign-out. It says so on screen; the remedy is to sign the device out from the admin panel.
- If a sign-in is interrupted after the server answered and the cancel request also fails, that sign-in exists at the server unused until it expires or is removed in the admin panel.

### R4-06: TV showing a guest after waking. Fixed in source. Not tested on a TV

- Every return to the screen clears the guest's details at once and asks again. The ten-second allowance is gone.
- An answer to a question asked before the return is thrown away.

Tests: 53 unit tests, none failing; run 48104307820 green.

Limit: what a real TV does when it sleeps and wakes is exactly what unit tests cannot show. Procedures B4 to B7 in the device document cover it.

### R4-07: staging and production. Seeder guard fixed in source and verified on staging; isolation verified read-only

- The staging seeder now refuses to run unless the connected database has exactly the name given for staging, that name does not contain "prod" or "live", and payments, SMS, WhatsApp, outgoing mail and the mail servers are all stand-ins.
- Verified: the deployment of `a0a72d1` to staging ran the seeder with the guard in place and succeeded; staging's values were read and are all stand-ins.
- The isolation evidence is in section 7.

### R4-08: pinned exceptions and the test database guard. Fixed in source

- Accepted exceptions are pinned by their contents (a fingerprint of each file), not by a count. A missing file fails the release check.
- The same was done in both apps, including their lint baselines.
- The test guard now also refuses unsafe read and write database servers, with five new cases.

Limits, which the reviewer already named and which remain true: the guard runs after the application starts, and it cannot stop a deliberately hand-made connection. The secret scan covers the branch's history, not every object GitHub holds. The repository is public and contains these reports; making it private, or moving the reports, is the owner's decision.

## 7. Can staging reach production? Verified read-only

Read on both environments with permission. No value was printed; only whether two values are the same or different.

| | Production | Staging | Same? |
| --- | --- | --- | --- |
| Database cluster | `baseline-staging` (a misleading name) | `lodge-staging-db` | Different |
| Database name | `production` | `staging` | Different |
| Database server address | | | Different |
| Database password | | | Different |
| Storage buckets | | | Different |
| Application key | | | Different |

- Staging's database user and password were offered to production's database server. **The server refused them** (password authentication failed). This was a sign-in attempt only; nothing was read or written.
- On each side the database user owns its own database and nothing else was found granted to it.
- So the arrangement the reviewer was worried about, one cluster with two schemas and shared credentials, is not what exists. Production's database simply sits on a cluster with "staging" in its name.

Limits: this is a check of today's settings. It must be repeated if either database, its password or its cluster changes. Each environment's single user is the owner of its database; narrower users would be a further hardening step.

## 8. Functional tests on staging

Staging: https://baseline-staging-mcnl1t.laravel.cloud, running `a0a72d1`. Every record was made up ("QA Functional …", `example.test` addresses). Each script first confirms it is connected to the database named `staging` and stops otherwise.

**In all: 52 scripted checks, and 8 follow-up checks. 47 of the 52 passed as written. The other 5 were mistakes in the tests or the application correctly refusing; each was followed up, all 8 follow-ups passed, and none of the 5 turned out to be an application fault. One separate finding about where photos are stored is at the end of this section.**

### Bookings and invoices

| Check | Result |
| --- | --- |
| Create a future booking | Pass: 2 nights held |
| Change the dates (one more night) | Pass: 3 nights held, extension invoice R 1 700.00 |
| Cancel | Pass: nights released |
| Reinstate the cancelled booking | **Refused by the application: "Only expired bookings can be reinstated."** The test was wrong; reinstating is for a hold that ran out. Re-tested below. |
| Cancel again | **Refused** (already cancelled): a consequence of the step above. |
| Booking on hold | Pass: 2 nights held, hold given an end time |
| The hold runs out | Pass: status expired, nights released |
| Reinstate the expired booking | Pass: confirmed, 2 nights held again |
| Cancel to tidy up | Pass: nights released, 4 history rows |
| Booking arriving today, then check-in | Pass |
| Issue the stay invoice | **Refused: "already has invoice LN-INV-000005".** Check-in had already issued it; refusing a second is correct. |
| Add a charge (2 × R50) | Pass: LN-INV-000006 |
| Credit note | Pass: LN-CRN-000001, amount owed 10000 → 6000 cents |
| Payment | Pass: R 1 160.00, nothing owed, 1 receipt |
| Totals | Pass: invoices 120000 − credits 4000 = payments 116000 (cents) |
| Check-out | Pass: 1 housekeeping task created |
| An issued invoice cannot be altered | Pass: refused |

### Attendance

| Check | Result |
| --- | --- |
| Clock-in and clock-out recorded; the same clock-in sent twice kept once | Pass |
| The day is worked out from the clockings | **First attempt: "late, 0 minutes".** The test clocked 07:58 to 16:04 on a day the made-up worker was rostered 14:00 to 22:00, so only one clocking fell inside the shift. That answer is right for those clockings. Re-tested with clockings around the shift: **pass**, worked, 486 minutes, not late. |
| A worker cannot correct attendance | Pass: refused |
| A correction needs a reason | Pass: refused without one |
| The owner corrects the day | Pass: 480 minutes; who, when and why kept |
| A raw clocking cannot be changed | Pass: refused |

### Staff tasks, messages and photographs (through the staff API)

| Check | Result |
| --- | --- |
| Worker signs in | Pass |
| A manager creates a task; it is in the worker's list | Pass |
| Start the task; the same press sent twice | Pass: one change |
| A change based on an out-of-date copy | Pass: refused (409) |
| Finish with a photo; finishing sent twice | Pass: saved once, 1 photo |
| The stored task photo and its resized copies carry no location, camera or comment data | Pass |
| A housekeeping worker cannot open or start a maintenance worker's task | Pass: 403 for both |
| Send a message with a photo; the same message sent twice | Pass: saved once |
| The photo read back through the app carries no such data | Pass |
| The photo cannot be opened without signing in | Pass: 401 |
| A file that is not really a picture | Pass: refused (422), no message left behind |
| One large photo, 4000 × 3000 | Pass: accepted in about 3 seconds, stored clean at 955 KB |
| The site still answers afterwards | Pass |
| Sign out; the sign-in stops working | Pass |

Memory around the large photo: 138 MB in use before, 140 MB after. The instance's highest-ever figure and its limit could not be read from inside the instance, so this shows that one upload did no harm, **not** what happens under load.

### TV pairing, guest requests and messages (through the TV API)

The first run stopped at pairing because the earlier booking test had checked its made-up guest out again. A made-up guest was checked in and the run repeated.

| Check | Result |
| --- | --- |
| A TV starts pairing; an administrator pairs it to the guest's room | Pass |
| The TV collects its sign-in; a second collection | Pass: second refused (410) |
| Home screen is for that guest's stay | Pass |
| Request menu offered | Pass: 9 items |
| A request is placed; the same request sent twice | Pass: saved once |
| A request made for another stay | Pass: refused (409) |
| A guest message is sent | Pass |
| The request and the message are on the stay's record once each | **The test's own query named a column that does not exist.** Re-read correctly: pass, 1 request (from the TV, with the TV recorded), 1 message. |
| The TV is taken off its room | Pass: its sign-in stops working (401) |

### Found while testing

- **Task photos are kept on the instance's own disk on Cloud, not in a storage bucket.** `TaskManager` stores them on the disk called `local`, and on staging that disk is the instance's filesystem, which Laravel Cloud clears at every deployment. The same is true of guest review photos and work-activity photos. This is not new in this round and is not a privacy fault, but **such photos would be lost at the next deployment**. It must be corrected before staff rely on task photos. It was not changed here, to keep this round narrow.

### Not tested

- Admin screens by hand with the two-step code: the tests above call the same actions the screens call, not the screens themselves.
- Email sending and receiving (stand-ins only on staging).
- Two people doing the same thing at the same moment.
- The staff and TV apps as installed today against this version of the website.
- Any real phone or TV.

## 9. Checks on each exact candidate

| Candidate | Exact commit | Where checked | Result |
| --- | --- | --- | --- |
| Website review branch | `a0a72d130a6f3f8c82964f7d256b04d0b5ba9bda` | GitHub, push run 48106597353, Linux with ImageMagick | **All 8 jobs green**: commit checked, build, dependency audit, formatting, secret scan, static analysis, tests (1,098 passed, 5,419 assertions, 316 s), release gate |
| | same | Development machine (no ImageMagick) | 1,094 passed, 4 skipped (the ImageMagick cases), formatting and static analysis clean |
| Staff app | `75d60d4ab2e5491ba3369381a826e86848c2f854` | GitHub, run 48104295891 | All 5 jobs green; 69 unit tests |
| TV app | `b2168698b573948aa230247b539655747364d7dd` | GitHub, run 48104307820 | All 5 jobs green; 53 unit tests |
| Photo hotfix | `bf2801fb70c1f5230126f9a00f76e55d9b271d2b` | GitHub, run 48113981307 on the check-only branch (`316f0c7`: the same application code plus one workflow file, confirmed by the run's first job) | **All 6 jobs green**: same code as `bf2801f`; tests with ImageMagick (995 passed, 5,068 assertions); tests without ImageMagick (995 passed, 5,059 assertions); formatting; dependency audits (Composer and npm); production build. No secret scan or static analysis: neither is set up at the production commit. An earlier run (48113845711) failed before any job started because of a syntax mistake in the workflow file, since corrected. |
| | same | Development machine (no ImageMagick) | 995 passed, formatting clean |
| Production as it is | `8c45ef442985922b4f65a4d93bc422cc58c74ea3` | Not checked in this round | No GitHub run exists for it, and the workflow that would check it by hand cannot start yet (R4-01). The fourth response recorded an earlier hand-started run of it, in which the two photo tests failed: that is N-1. |

This document is committed after `a0a72d1`. The commit that carries it changes documents only; its own GitHub run is the one to read for the branch head.

## 10. Remaining release blockers

The full sorting, with technical debt and future improvements, is in [`RELEASE_CHECKLIST.md`](RELEASE_CHECKLIST.md) section 6.

**For the photo hotfix**

1. The owner has not read the diff or approved the commit.
2. It has not been tried on staging as its own build (staging runs the review branch, which shares the cleaner code).
3. No production archive has been restored. Releasing a code fix does not need one; cleaning old pictures afterwards does.

**For merging the whole review branch**

1. A pull request into `main` has not been run, and `main` is not protected (R4-01).
2. No restore from a Cloud archive has been proved.
3. No real phone or TV has been tested (R4-05, R4-06). This blocks handing the apps out, not the website merge itself.
4. The Email Centre has not run against a real mailbox (R4-04). This blocks switching its listener on, not the merge.
5. Task, review and work-activity photos are stored where a deployment clears them (section 8).
6. The `mail_held_messages` migration and its way back have not been rehearsed.
7. Memory under real load on the 512 MB instance has not been measured.
8. The apps as installed today have not been tried against the new website.

**Decisions waiting for the owner**

- Approve or decline release of `hotfix/photo-privacy` (`bf2801f`).
- Ask staff to hold off photo uploads on the live site meanwhile.
- A read-only inventory of stored pictures.
- Point-in-time recovery length, after reading the rate; and a restore test in a temporary database.
- Branch protection on `main`.
- Correct production's environment name at a release.
- Whether the repository, which holds these reports, should be private.
