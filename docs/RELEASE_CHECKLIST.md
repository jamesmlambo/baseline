# Release checklist

Written 8 December 2026, after the fourth independent verification (`docs/CODE_REVIEW_VERIFICATION_4.md`).
It sits beside `docs/PRODUCTION_CHECKLIST.md`: that one is about going live for the first time with real
guests; this one is about **each release after that**, and about telling apart what must stop a release
from what can wait.

The rule for sorting: a **blocker** is something that, if released as it is, could expose a person's
private details, lose or corrupt data, take the site down, or leave no way back. Everything else is
**technical debt** (known, bounded, written down, safe to release with) or a **future improvement**
(not built yet; nothing depends on it today).

Nothing in this document authorises a release. The owner approves each one.

## 1. Rules that hold for every release

- [ ] The owner has approved **this exact commit** (the full 40-character SHA is written in the approval).
- [ ] The release is the smallest change that does the job. A privacy or security fix is released on its
      own from the live commit, not together with unrelated work.
- [ ] Security-patched packages are never rolled back to fix something else. A fault is corrected forwards
      unless a serious regression is shown and the owner approves going back.
- [ ] No new paid service, larger server, extra database or background worker is part of the release
      unless the owner approved that cost in writing.
- [ ] Production settings, domain, compute and database are changed only by the release itself.
- [ ] Staging is never pointed at the live database, never holds real guest or staff details, and never
      uses live email, payment, SMS or push credentials.

## 2. Checks on the exact commit (all must be green)

Run by GitHub on the commit itself. The "Release gate" job fails unless every job below passed **for the
commit it checked out**, and that commit is the one GitHub reports for the run
(`.github/workflows/quality.yml`, job "Commit checked").

| Check | Website | Staff app | TV app |
|---|---|---|---|
| Commit checked is the commit reported | ☐ | ☐ | ☐ |
| Secret scan of the whole history | ☐ | ☐ | ☐ |
| Accepted exceptions unchanged (contents pinned) | ☐ | ☐ | ☐ |
| Libraries with known vulnerabilities (Composer and npm, or Gradle) | ☐ | ☐ | ☐ |
| Formatting (Pint) / source rules | ☐ | ☐ | ☐ |
| Static analysis (PHPStan) / Android Lint and compiler warnings | ☐ | ☐ | ☐ |
| Tests, on Linux, with ImageMagick installed (website) | ☐ | ☐ | ☐ |
| Build (`npm run build` / debug APK) | ☐ | ☐ | ☐ |
| Release gate | ☐ | ☐ | ☐ |

- [ ] The run is a **push or pull-request run of the branch itself**. A run started by hand with "Check a
      named commit" is information only and never counts as the release check.
- [ ] For the website, the run that counts is the pull request into `main`, so the merge result is what
      was tested.
- [ ] The diff from the live commit has been read in full by the owner or the reviewer.
- [ ] `composer.lock` and `package-lock.json`: any difference from the live commit is listed and explained.
- [ ] Migrations in the release are listed. Each says what happens to its data if the release is taken
      back. A release with no migration says so.

## 3. Before the release

- [ ] **Backups.** The newest scheduled archive is less than 5 hours old, and one archive from the last
      7 days has been opened and restored into a separate, empty database (never production).
      Date of the last restore test: ______
- [ ] **Way back.** The commit to return to is written down, and whether returning needs any data step.
      (`docs/BACKUP_RESTORE.md` › Rolling back a release.)
- [ ] **Staging.** The same commit is running on staging and the functional checks in section 5 passed there.
- [ ] **Devices.** If the release changes anything a phone or TV uses, the tests in
      `docs/DEVICE_TEST_PROCEDURES.md` marked as release-stopping passed on a real device.
- [ ] **Old apps.** The staff and TV apps as installed today still work against the new website on staging.
- [ ] A quiet time is chosen: no arrivals or departures in the next hour, nobody mid-payment.

## 4. After the release

- [ ] The live site reports the released commit.
- [ ] Signed-in smoke check: admin sign-in with two-step code, reception screen, one booking opened,
      staff panel, the staff app's sign-in, the TV home screen. Reading only; nothing is changed.
- [ ] Error log: nothing new in the first 30 minutes.
- [ ] Memory: the instance's memory is read at 5, 30 and 120 minutes and written down.
- [ ] Scheduler: the next scheduled backup ran and its archive is listed.
- [ ] **Stop conditions.** The release is taken back (forwards-fix preferred) if any of these is seen:
      a person's private details shown to someone else; data lost or wrong; sign-in broken; the site
      running out of memory; a scheduled backup failing.

## 5. Functional checks on staging (made-up records only)

A page that opens is not proof that it works. Each of these creates or changes a made-up record and
then reads it back.

- [ ] Booking: create, change the dates or room, cancel, reinstate. The room's free nights add up.
- [ ] Invoice: issue, add a charge, record a payment, void or credit. The totals reconcile.
- [ ] Check-in and check-out, with the housekeeping task it creates.
- [ ] Attendance: a day is recorded and a correction with a reason is kept with who made it.
- [ ] Staff task: created, assigned, started and finished from the staff API; pressing twice saves once.
- [ ] Guest request and message from the TV API; sent twice with the same key saves once.
- [ ] Photograph: a photo carrying GPS, camera and comment details is uploaded; the stored original and
      every resized copy carry none. A photo that cannot be cleaned is refused and nothing is left stored.
- [ ] One large photo within the size limits, with the instance's memory read before and after.
- [ ] Roles: a housekeeping worker is refused the admin screens and other people's records.

## 6. Where each open item stands

### 6.1 Blockers

**For the photo-privacy hotfix (N-1):**

| Item | Needed before release |
|---|---|
| Owner's approval of the exact commit | Not given yet |
| Checks green on GitHub for that commit, with ImageMagick | See `docs/CODE_REVIEW_RESPONSE_5.md` |
| Small uploads and one large upload proved on staging | See `docs/CODE_REVIEW_RESPONSE_5.md` |
| A restore of a production archive proved in a separate database | Not done: needs an approved, separate target |

**For merging the whole review branch into `main`:**

| Item | Why it blocks |
|---|---|
| R4-01 release check provenance | A green tick must describe the commit being released. Fixed in source; proved only once a real pull request into `main` has run. |
| R4-07 staging cannot change production | Shown by a read-only check on 8 December 2026. Must be shown again if either database, its password or its cluster changes. |
| Photo privacy (N-1, R4-02, R4-03) | The hotfix covers production first. The review branch must not be merged in a way that weakens it. |
| R4-04 Email Centre timing and locking | Blocks **switching the Email Centre's mail listener on** in production, not the merge itself: until it has run against a real mailbox on staging, webmail stays the place of record. |
| R4-05 and R4-06 on real devices | Block **giving the new apps to staff and putting them on guest TVs**. Unit tests pass; no phone or TV has been tested. |
| Backup restore from a Cloud archive | Never done. Without it there is no proven way back from lost data. |
| Task, review and work-activity photos | Stored on the instance's own disk on Cloud, which a deployment clears (seen on staging, 8 December 2026). They must move to a storage bucket before staff rely on them. |
| Branch protection on `main` | Not switched on (needs the owner's approval). Until it is, nothing technical stops a direct push. |
| `mail_held_messages` migration and its way back | To be rehearsed on staging before the merge. |
| Memory under load on the 512 MB instance | Not measured with real upload, email and scheduler peaks together. |

### 6.2 Technical debt (known and bounded; safe to release with, written down so it is not forgotten)

| Item | What it is | What keeps it safe meanwhile |
|---|---|---|
| H-02 / M-06 | A write from the staff app interrupted at the wrong moment may need the person to check before repeating it; retry state is not kept when the app is closed. | The app says plainly when it could not confirm a save. Online-first use. |
| M-01 | A one-off timetable migration does nothing if no publisher exists. | Already run; no further effect. |
| M-03 | Memory diagnostics may miss the moment the instance runs out. | Memory is read by hand after each release (section 4). |
| M-05 | A notification can be cleared a moment late; alert wording on a shared phone's lock screen is not yet neutral. | Push alerts are not switched on. Must be closed before they are. |
| M-08 | A TV pairing code can be collected slightly after its stated expiry. | Pairing needs a signed-in manager to approve the code. |
| M-09 | The TV's picture loader does not cap download size or pixel count. | The TV only loads pictures from the lodge's own site, which the website now cleans and sizes. |
| Photo cleaning moment (hotfix) | In the hotfix a picture is cleaned just after it is stored, within the same request. | A picture that cannot be cleaned is removed in that same request. The review branch cleans before storing. |
| GIF | Not re-encoded; accepted only as a private chat attachment, with strict structure, size and frame limits. | Never shown publicly. |
| Email headers | For an oversized email the headers are fetched whole; mail servers limit their size, the site does not. | The body is never fetched. |
| Live site reports `APP_ENV=staging` | A settings slip on production. Debug is off, HTTPS and secure cookies are on, the staging switch is off. | To be corrected by the owner at the next release; nothing depends on it today. |
| Backups share storage with the app | The archives are in the same private bucket as the app's own files. | Neon point-in-time recovery is separate. An off-site copy is a future improvement. |
| Historical photographs | Pictures uploaded to production before the hotfix have not been inventoried or cleaned. | Needs an approved, backed-up, read-only inventory first (counts only). |
| Public repository holds the review documents | The reports describe weaknesses in detail. | Owner's decision: make the repository private or move the reports. |

### 6.3 Future improvements (not built; nothing live depends on them)

| Item | Note |
|---|---|
| B-01 live payment provider | Payments use the stand-in gateway until the owner chooses a provider. |
| B-02 live SMS and WhatsApp | Messages are written to the log only, until providers are chosen. |
| Push alerts to staff phones | Needs a Firebase project, neutral alert wording (M-05) and device tests. |
| Longer point-in-time recovery (7 to 14 days) | A paid option: see `docs/BACKUP_RESTORE.md` for what is known about cost. Not bought. |
| Off-site backup copy | A second storage place for the archives. May carry a cost; needs approval. |
| Separate, least-privilege database users | Today each environment's one user owns its own database. Narrower users are a hardening step. |
| Offline working for the staff app | The app is online-first by design for the pilot. |
| Content-Security-Policy | Not set; needs testing with Filament and Livewire. |
| Scanning stored photographs in bulk | After the inventory above, with the owner's approval. |

## 7. Order of releases agreed after the fourth verification

1. **Now.** Production stays on the dependency-security release. Staff are asked to avoid new photo
   uploads on the live site until the hotfix is out. Backups and Cloud capabilities checked (done).
2. **Photo-privacy hotfix**, on its own, from the live commit, once the owner approves the exact commit.
3. **Before the full merge.** Everything in 6.1 for the full merge is closed or switched off; staging write
   tests and device tests done; restore proved.
4. **Full merge**, through a pull request into a protected `main`, on the owner's approval of the exact
   commit.
5. **After each release**, section 4, and a watched period before the next one.
