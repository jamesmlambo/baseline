# Fourth response: to the third independent verification

**Answered:** [`CODE_REVIEW_VERIFICATION_3.md`](CODE_REVIEW_VERIFICATION_3.md), kept exactly as received (commit `2cf9354`, byte-identical to the file supplied).
**Earlier documents, unchanged:** [`CODE_REVIEW.md`](CODE_REVIEW.md), [`CODE_REVIEW_RESPONSE.md`](CODE_REVIEW_RESPONSE.md), [`CODE_REVIEW_VERIFICATION.md`](CODE_REVIEW_VERIFICATION.md), [`CODE_REVIEW_RESPONSE_2.md`](CODE_REVIEW_RESPONSE_2.md), [`CODE_REVIEW_VERIFICATION_2.md`](CODE_REVIEW_VERIFICATION_2.md), [`CODE_REVIEW_RESPONSE_3.md`](CODE_REVIEW_RESPONSE_3.md), [`REVIEW_REQUEST_3.md`](REVIEW_REQUEST_3.md).
**Date:** 8 December 2026.

Every status here is the implementer's claim until the reviewer re-checks it. Each item says which of two things it is:

- **Fixed in source**: the code changed and automated tests cover it. Nothing more is claimed.
- **Verified by functional testing**: the behaviour was exercised on a running system (GitHub's Linux runner, the staging site, or the live site read-only), and the measured result is given.

**Production was not changed.** `main` is still `8c45ef4` (the dependency-security release). Nothing was merged into `main`, no production setting was touched, and no package was rolled back. Production was only read.

## 1. Commits

| Repository, branch | Commits in this round |
| --- | --- |
| Website, `review/code-review-fixes` | `2cf9354` report added · `4822816` photos (R3-02, R3-03) · `0700aca` Email Centre (R3-04) · `818ae4e` checks and test isolation (R3-01, R3-07, D-03) · `359e988` merge of `main` (`8c45ef4`) · `7772e30` missing import · `dff7cbd` signed-out answer, spreadsheet tests · `7b44e33` staging two-step enrolment · `075e0d9` manual runs get their own queue slot · `a4446a0` self-describing ImageMagick test, secret scan of older commits · `276a99b` ImageMagick PNG fix · and the commit that adds this file (accepted-exceptions check, documents) |
| Staff app, `review/quality-checks` | `07817fa` (R3-06, R3-01, backup rules) · `0f7129c` (queue slot) |
| TV app, `review/quality-checks` | `b0557d7` (R3-06, R3-01, backup rules) · `da0cbdb` (queue slot) |

**Added in this round.** No dependency, paid service, background process, scheduled job, database table or migration. One optional staging-only setting (`STAGING_ADMIN_AUTHENTICATOR_SECRET`). One small file the checks read (`.github/accepted-exceptions.txt`).

## 2. The ten requested items at a glance

| # | Item | Status |
| --- | --- | --- |
| 1 | Immediate production verification | Done read-only (section 3). Signed-in role checks on production are the owner's to do. |
| 2 | GitHub Actions merge verification | Fixed in source and verified on GitHub (R3-01). |
| 3 | Photo storage and pixel budget | Fixed in source; the ImageMagick route is now verified on GitHub's Linux runner. Not verified on Laravel Cloud's own image (R3-02, R3-03). |
| 4 | Email Centre retry time and lock | Fixed in source with tests against the fake mail server. Not verified against a real IMAP server (R3-04). |
| 5 | Staff session isolation and TV guest privacy | Fixed in source with unit tests. Not verified on phones or a TV (R3-06). |
| 6 | Staging isolation and signed-in admin testing | Verified on staging: 39 checks including a real two-step sign-in (section 5). Write workflows on staging were not exercised; see limits. |
| 7 | Test isolation | Fixed in source, verified locally and on GitHub (R3-07). |
| 8 | Divergence between `main` and the review branch | Resolved by merging `main` into the review branch; package records compared (section 6). |
| 9 | All checks on the integrated release candidate | Verified on GitHub: every job and the release gate pass (section 7). |
| 10 | Backup retention and rollback procedure | Retention confirmed (one day, a finding). Rollback procedure written and its inputs checked. No restore drill was run (section 8). |

## 3. Production verification (item 1; report section 2.3). Read-only

| Check | Measured result |
| --- | --- |
| Deployed commit | `8c45ef4` on `main`. Two successful deployments of it (11:42 and 11:58 UTC, 8 Dec). The one before was `08e2cc1`. |
| Memory | Before the release, 689 samples: average 52.5%, maximum 92.1% of 512 MB. After, first 13 samples: average 45.6%, maximum 64.1%. This is a few hours on a quiet site, not a load test and not a trend. |
| CPU, restarts | CPU unremarkable. No restart seen in the period read. |
| Server errors | No 5xx answer in the 24 hours read. |
| 4xx after the release | About 137, all `POST /livewire-…/update 404` from one browser tab that had been left open across the deployment: the old page script met the updated Livewire, which rejects it. A fresh `GET /admin` at 12:12:49 UTC answered 200 and its Livewire update answered 200, so a signed-in admin page works on the new packages. A staff member with a page open across a deployment has to reload it. |
| Application log | 43 lines at information level in the window read; no error or warning. |
| Scheduler, queue | Scheduler is on for the one app instance. No separate queue worker or mail listener exists on production to check. |
| Public photos | The 18 original photos reachable from the public pages were read (first 128 KB each, nothing kept): none carries an EXIF block. See the new finding N-1 below. |
| Exact production commit on Linux | Run by a manual GitHub run (section 7). |

**Not done, and why.**
- Signing in to production as each role (report 2.3.1). That needs the owner's own accounts and two-step codes; it was not attempted. The only signed-in evidence is the admin request above, seen in the access log.
- Installed PHP extensions on the Cloud image (2.3.2). This needs a command run on the environment, which the owner declined earlier; it was not worked around. This matters for N-1.
- Review of logs from before the upgrade for signs of misuse (2.3.3). The Cloud tool returns at most 100 rows per request and keeps a short history; a full review was not possible. A lack of findings here is not evidence of safety.
- Several days of memory figures. Only hours exist since the release.

### N-1. New finding from running the production commit on Linux. Medium–High, privacy

On GitHub's Linux runner, with ImageMagick installed, two tests of the code that is live on production fail: `CloudStorageTest` "SEC-08 still removes…" and `RedirectAndMediaTest` "SEC-08 strips camera…". In both, an uploaded JPEG keeps its location (GPS) text in the stored original. They pass on the development machine, which has no ImageMagick. The review branch's rewritten cleaner passes both on the same runner.

What this means: **if** Laravel Cloud's image has ImageMagick, a photo uploaded to production today can keep its camera and location data. Whether it has was not established (see above). The 18 public photos on production are clean, but they may have been cleaned on the laptop before being copied up, so they prove nothing either way. Until the review branch is released, the safe working rule is: do not upload new photos to the live site, or strip them first. This is the strongest reason found in this round to release the review branch.

## 4. Findings R3-01 to R3-08

### R3-01. CI could be green without testing the merge. Fixed in source; verified on GitHub

**Change** (website `818ae4e`, `075e0d9`, `a4446a0`; staff `07817fa`, `0f7129c`; TV `b0557d7`, `da0cbdb`).
- A pull request is always checked as the merge it would produce, and no job is skipped for one.
- Code checks are skipped only on a push to a branch other than `main` or `release/*`, and only when nothing but documents changed since the nearest earlier commit whose code checks all passed. That commit is found from GitHub's own check records, not assumed.
- A final job, **Release gate**, runs always and fails if any job failed, was cancelled, or was skipped without that reason.
- Any commit can be checked by a manual run (`workflow_dispatch` with `ref`).

**Verified.** The gate failed three runs in this round for real reasons (section 7) and passed when they were fixed. Two faults in the new workflow itself were found by using it and fixed: a manual run and a push cancelled each other (`075e0d9`), and the secret scan could not start on a commit with no rules file (`a4446a0`).

**Not done.** Branch protection is not switched on (owner's decision, not approved). Until it is, the gate reports but cannot block a merge or a Cloud deployment. A pull-request run was not exercised, because opening one was not asked for.

### R3-02. Photo storage failure could bypass the clean-up. Fixed in source

**Change** (`4822816`). A picture is refused when storage answers false. After writing, the stored bytes are read back and compared (length and SHA-256, streamed) with the cleaned copy before anything is told the picture exists; on a mismatch the stored file and its record are removed. The same check covers staff profile photos and TV backgrounds.

**Tests.** `PictureCleaningTest`, "VERIFY-3 R3-02 …": storage answering false, storage keeping partial or different bytes, a pending profile photo kept when the new one fails, TV background mismatch.

**Limit.** The misbehaving storage is simulated. Not exercised against Laravel Cloud's object storage.

### R3-03. Pixel budget not enforced; metadata assurance overclaimed. Fixed in source; ImageMagick route verified on GitHub

**Change** (`4822816`, `276a99b`).
- A picture over the budget is saved at min(its own size, 2560 on the long side, the pixel budget), same shape, never enlarged. The saved file's real pixel count is checked afterwards and the picture is refused if it is over.
- The structural check now works from what a clean file may contain rather than from a list of known bad blocks. For JPEG, PNG, WebP and GIF every block is read; comments, text, unknown blocks, bytes after the end and animation all count as carried data.
- Uploads are copied as a stream with a 40 MB cap instead of being read whole.

**Tests.** `PictureCleaningTest`, "VERIFY-3 R3-03 …": seven size cases (24 and 50 megapixel photos, tall panorama, tiny budgets, a one-pixel strip), no enlargement, the allow-list cases, GIF refusal, web sizes carrying EXIF, XMP, IPTC and a comment, and JPEG, PNG and WebP through ImageMagick.

**Verified.** The four ImageMagick tests cannot run on the development machine. On GitHub's runner the PNG case **failed** first: ImageMagick writes a private one-byte orientation block (`orNT`) into a PNG, which the new strict check refused. The refusal was the safety net doing its job, but it meant every over-budget PNG would have been refused. Fixed in `276a99b`; all three types now pass there. The test now prints the saved file's parts when it is refused, so a failure on another machine can be read.

**Limit.** Verified with the runner's ImageMagick, not Laravel Cloud's. Memory use of a real 50-megapixel photo on the 512 MB instance was not measured (M-03/M-09 stay open).

### R3-04. Mail retry could outlive the folder's time and lock. Fixed in source

**Change** (`0700aca`, `7772e30`). Listing the folder, asking again for held emails and reading new ones share one time limit counted from the moment the lock is taken. Held retries get at most half of it; at least one new email is read per run. The lock lasts as long as the slowest step can take. Once the lock may have run out, nothing more is written and the run stops with a warning in the log.

**Tests.** `MailSyncTest`, three "VERIFY-3 R3-04 …" tests, using the fake mail server with a hook that moves the clock at each fetch. Mail Centre suite: 108 passed.

**Not done.** The oversized-header case still fetches the whole message once to read its headers (`ImapMailServer`, around lines 104–108). Changing it safely needs a real IMAP server to test against, which was not available. Nothing here was run against a real mailbox, and SIGTERM, CPU and memory during a sync were not measured.

### R3-05. Staging is not a universal infrastructure boundary. Verified on staging; accepted as described

No code change to the gate. It was checked from outside and is described here as what it is: an application-level password in front of the web pages, not a network boundary.

| Check on staging | Result |
| --- | --- |
| Every web page without the password | 401, with `X-Robots-Tag: noindex, nofollow` |
| `/up`, `/robots.txt`, built CSS/JS | Served without the password (public content only) |
| `/.env`, `/composer.lock` | 404 |
| APIs without a token | 401 JSON; sign-in and pairing are rate-limited |
| No password configured | The gate refuses everything (fails closed) |
| Database and storage | Its own database schema and its own buckets; not production's |
| Outside services | Setting names show only fake or log drivers for payments, SMS, WhatsApp and mail; the mailbox servers are simulated; no push or SMTP credentials are set |
| Data | Made-up accounts on a reserved domain, made-up guests and bookings; no real guest or staff record was copied |

Laravel Cloud's own password protection was tried earlier and is not available on this plan.

One fault found while checking and **fixed in source** (`dff7cbd`): a staff API request with no token and no JSON header was answered 422 with the text "Route [login] not defined". It now gets the same 401 "signed out" answer as any other, and a browser is sent to the staff sign-in page. Tests: `StaffSignInTest`, two "VERIFY-3 …" tests.

### R3-06. Staff and TV privacy. Fixed in source

**Staff app** (`07817fa`). A sign-out the phone cannot store is retried three times and then said plainly; while it is not stored, starting or signing in is blocked. A sign-in the phone cannot store is refused with a message. A generation counter stops a push-token save that began under one sign-in from finishing under the next. 4 new unit tests; 62 pass.

**TV app** (`b0557d7`). The "is the guest's home still current" check reads a clock that keeps counting through sleep (`elapsedRealtime`) and looks every 5 seconds. On resume the guest's screen is replaced by the starting screen until the server has answered again. 3 new unit tests; 52 pass.

**Both apps.** Explicit rules now exclude everything from cloud backup and device transfer, and the lint baseline entry that hid this was removed.

**Not done.** No test on a phone or a TV (the TV box was not to be touched). Server-bound session checks beyond what exists, neutral push notification wording (M-05), and generation fencing of every callback in the TV interface were not added. The TV's three-minute allowance and the checkout farewell are unchanged.

### R3-07. Test isolation and fresh install. Fixed in source; verified locally and on GitHub

**Change** (`818ae4e`). Tests now refuse to start with saved (cached) settings, outside the testing environment, or with any real mail, queue, broadcast, message, push, payment, mailbox or AI setting. Every database connection is checked at the moment it is opened, not just the default one: PostgreSQL only, a name ending in `_testing`, a local host, no connection URL. An empty backup address falls back to the sender address, so a fresh `.env.example` starts (D-03); the GitHub workaround for it is no longer used on the branch.

**Tests.** `TestIsolationTest`, 11 tests.

**Limit.** The guard covers what Laravel configures. A raw socket opened by hand in a test would not be seen; none exists. A database role limited to the test database was not created (it needs database administration outside the code).

### R3-08. Exceptions could grow unseen; public repository holds review documents. Partly fixed in source

**Change** (this commit). `.github/accepted-exceptions.txt` records the accepted figures: 131 static-analysis baseline entries, 3 ignored secret-scan findings, and the checksum of the secret scanner's rules. The secret-scan job fails if the real figures differ in either direction, so any change has to appear as an edit to that file. Tried locally both ways before pushing.

**Not done.** The same check was not added to the two Android repositories (their lint baselines). Whether the repository should be private, or the review documents moved, is the owner's decision; nothing was changed. The secret scan of the production commit with the scanner's built-in rules reports three findings: the same three reviewed test and factory placeholders already listed as exceptions on the review branch. No new secret was found, which is not proof that none exists.

## 5. Staging: signed-in administration with two-step sign-in (item 6; report 6.2.3)

**How two-step was set up.** Nothing was switched off. The staging seeder can now enrol the made-up administrator with an authenticator secret taken from a staging-only setting (`7b44e33`). The secret was generated on the development machine, stored in the local credentials file that is never committed, and set on the staging environment only. The admin panel still requires two-step sign-in for everyone. Without the setting, the account is sent to set it up at first sign-in as before. Tests: `StagingEnvironmentTest`, two "VERIFY-3 …" tests (enrolment, real code accepted, wrong code refused, malformed secret refused).

**Measured on staging** (commit `276a99b`, script run from the development machine):

| Area | Result |
| --- | --- |
| Password alone | Does not open the admin panel; a code is asked for |
| Wrong code | Refused |
| Password and current code | Signs in |
| Admin pages | 87 open without error. 2 answer 403 for the administrator: the owner dashboard and daily reports, which are for the owner and manager roles only. That is the intended rule, so it is counted as correct, though the script marks it as its one failure (38 of 39). |
| Named screens | Bookings, invoices, quotations, employees, week roster, Email Centre, mailboxes, guest requests, service bookings, TV settings, TV devices: all 200 |
| Staff panel | Housekeeping worker signs in; 12 pages answer; the admin user list is refused (403) |
| Staff API | Wrong password refused; sign-in, seven reads, sign-out; token dead after sign-out |
| TV API | Refused without a token; a new TV can start pairing |

**`/staff/my-profile` 404 for kitchen and manager accounts.** Looked into: those staging accounts have no employee record (the demo seeder gives one to reception, housekeeping, maintenance and inspector). The page is hidden from the menu for an account without one and the direct address answers "not found". This is the intended distinction, not a fault.

**Not done.** The checks open pages and call the APIs; they do not create, change or cancel a booking, issue an invoice, import or send mail, or upload a photo on staging. Those workflows are covered by the automated tests on the test database, not by hand on staging. A migration run against a production-like copy was not done, since no real data may be copied.

## 6. Divergence between `main` and the review branch (item 8)

`main` (`8c45ef4`) was merged into the review branch (`359e988`); `main` itself was not touched. The review branch is now 0 behind `main`.

| Check | Result |
| --- | --- |
| Runtime packages | 170 on each side, identical record for record (name, version, source reference) |
| Development packages | Differ only by the three static-analysis packages the review branch adds |
| `require` in `composer.json` | Identical |
| `composer audit` | No advisories |
| `composer validate --strict` | Exits non-zero only for the exact-version warning on `league/flysystem-aws-s3-v3`, which `main` has too |

## 7. Checks on the integrated release candidate (item 9)

**Locally** (Windows, PostgreSQL test database, no ImageMagick): full suite 1026 passed, 4 skipped (the ImageMagick tests) before the last additions; the files changed afterwards were re-run and pass. Pint, PHPStan (0 errors), Composer and npm audits, production build and the secret scan (no leaks) all pass.

**On GitHub** (Linux, PHP 8.5, PostgreSQL, ImageMagick):

| Run | Commit checked | Result |
| --- | --- | --- |
| Push | `075e0d9`, `a4446a0` | **Failed**: one ImageMagick PNG test (R3-03). Gate failed, as it should. |
| Push | `276a99b` | **Passed**: secret scan, dependency audit, Pint, static analysis, build, tests (1036 passed, 0 skipped, 5304 assertions, 309 s), release gate. |
| Manual | `8c45ef4` (production) | Audit, Pint, static analysis and build pass. Tests: 943 passed, **2 failed** (N-1). Secret scan: the three known placeholders. Gate failed, correctly. |
| Staff app push | `0f7129c` | Passed |
| TV app push | `da0cbdb` | Passed |

The run for the commit that adds this document is reported in `docs/QUALITY_ASSURANCE.md` once it has finished. About ten website runs were used in this round at 6 to 7 minutes each, within the free allowance for a public repository.

## 8. Backups, retention and rollback (item 10)

**Retention, as found.**
- Production's database is on the Neon cluster named `baseline-staging`, in its own schema. Point-in-time recovery is on with **one day** of history. That is short: a problem noticed after a weekend could not be recovered this way. Longer retention is a plan setting that may cost money, so it is left to the owner.
- The application's own backups (`spatie/laravel-backup`) are scheduled every four hours and nightly, production has a backup name, disks and archive password set, and the scheduler is on. Whether those backups actually complete on Laravel Cloud (it needs `pg_dump` on the image) was **not** verified: the log window read showed no backup lines either way. The owner can confirm from the health email at 07:00 or by looking in the backup bucket.
- No restore drill was run. A drill needs a separate database to restore into, which is a new resource and needs approval. The last recorded drill is the local one of 21 November 2026.

**Rollback procedure** is written in [`BACKUP_RESTORE.md`](BACKUP_RESTORE.md), "Rolling back a release". In short: the release changed 35 files, all package and published-asset files, and no migration, so going back is a code change only: revert `8c45ef4` on `main` (which restores exactly the tree of `08e2cc1`) and let Cloud deploy it. That brings back the 40 advisories, so it is for a demonstrated serious regression and needs the owner's approval. A code rollback never restores data, and a database restore goes to a separate database, never over production.

## 9. Corrections to the upgrade report (report section 2.2)

[`DEPENDENCY_UPGRADE_REPORT.md`](DEPENDENCY_UPGRADE_REPORT.md) is corrected:

- **Laravel numeric validation advisory.** The two public request classes cited use plain whole-number limits and do not show a vulnerable path; the claim is withdrawn. An inventory found no arbitrary-precision rule (`decimal`, `multiple_of`, digit-count or numeric comparison rules) in any request, action or service outside the signed-in panels; three panel screens use numeric fields. Reachability without sign-in is not shown.
- **Filament notifications advisory.** Moved from "no path found" to "possibly reachable without sign-in": the notifications component is on the panels' sign-in pages. Not reproduced. The earlier memory peaks are not assumed to be attacks.
- **Spreadsheet formula injection.** The application writes three CSV files of its own: the monthly attendance export, the attendance register and the activity history. All three already prefix a cell that starts with `=`, `+`, `-`, `@`, tab or return. Only the first had a test; the other two now have one (`AttendanceSummaryTest`, `WorkforceDutiesTest`, "VERIFY-3 …").
- The remaining "no path found" judgements stay provisional, as the reviewer says.

## 10. The reviewer's QA points 1 to 8

| Point | Now |
| --- | --- |
| 1. Static-analysis baseline | Growth now needs a visible edit (R3-08). The 131 entries were not triaged further. |
| 2. `parseModelCastsMethod` | Accepted; no change. |
| 3, 4. ImageMagick tests and resize | Fixed and verified on Linux (R3-03). |
| 5. Test guard | Extended (R3-07). |
| 6. Gitleaks | Rules checksum and ignored count now pinned (R3-08). |
| 7. Android baselines | Backup and transfer rules added and the baseline entries removed. The `PropertyEscape` suppression is unchanged. |
| 8. D-03 to D-07 | D-03 fixed. D-04 (old Fragment library) not tested on a device. D-05, D-06, D-07 unchanged. |

## 11. Still open

Owner decisions: branch protection; whether the repository stays public; longer database history; approval for a separate restore target; release of the review branch.

Not verified anywhere real: phones and TV; a real IMAP mailbox (including the oversized-header fetch); Laravel Cloud's own ImageMagick and object storage; memory under load; write workflows on staging; signed-in role checks on production.

Unchanged from the report's section 6.1: B-01/B-02 (payments and log-only messages), M-01, H-02/M-06 (durable retry), M-08, M-05, M-03/M-09, historical photo clean-up.

## 12. For the reviewer

The points most worth an independent look: the allow-list picture check and the ImageMagick route (`app/Support/PictureInspector.php`, `PictureCleaner.php`); the one shared time limit in `MailboxSync.php`; the skip rule and gate in `.github/workflows/quality.yml`; the staging enrolment in `StagingSeeder.php` (it must never weaken two-step sign-in or run on production); and finding N-1.
