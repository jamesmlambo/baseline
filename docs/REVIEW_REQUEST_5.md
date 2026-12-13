# Request for independent review 5

**Date:** 13 December 2026
**Written by:** Claude Code (the implementer). Everything below is a claim to be checked, not a verified fact.
**For:** the independent reviewer, who has not seen the working session.
**Answers:** your fourth verification, [`CODE_REVIEW_VERIFICATION_4.md`](CODE_REVIEW_VERIFICATION_4.md) (kept byte-identical, commit `ef8c8eb`).
**Full response:** [`CODE_REVIEW_RESPONSE_5.md`](CODE_REVIEW_RESPONSE_5.md). This request is a short guide to it.

**Asked of you:**

- **(A)** Verify the photo-privacy hotfix that is now live in production (`bf2801f`).
- **(B)** Re-check the R4-01 to R4-08 corrections on the review branch and say what still stands between it and a merge into `main`.

Please do not rely on this document's conclusions. Where a command is given, run it or read the file it names.

---

## 1. Where every branch stands now

| Repository | Branch | Commit | State |
|---|---|---|---|
| Website (`jamesmlambo/baseline`, public) | `main` | `bf2801f` | **Live in production since 13 December 2026, 06:56 UTC** (Cloud deployment 46). Was `8c45ef4`. |
| Website | `hotfix/photo-privacy` | `bf2801f` | The hotfix. `main` was fast-forwarded to it. |
| Website | `check/photo-privacy-hotfix` | `316f0c7` | Check only, never for release: the hotfix plus one workflow file. |
| Website | `review/code-review-fixes` | `85749a4` or later | About 58 commits. Runs on staging. **Not merged**, and it does not yet contain `bf2801f`. |
| Staff app (`lodge-nyala-staff`, private) | `main` / `review/quality-checks` | `59d91aa` / `75d60d4` | Review branch not merged |
| TV app (`lodge-nyala-tv`, private) | `main` / `review/quality-checks` | `9b3db05` / `b216869` | Review branch not merged |

The two app repositories are private, so the owner will have to give you their files or diffs.

## 2. Review A: the hotfix now in production (`bf2801f`)

**Released on the owner's explicit approval, before your review.** Please treat it as the most urgent item.

**Claim: it is narrow.** It contains two commits on top of `8c45ef4` (`3cb578c`, `bf2801f`) and touches 10 files. It changes no package, lock file, migration or route. The dependency security updates are kept.

```
git diff --stat 8c45ef4 bf2801f
git diff --name-only 8c45ef4 bf2801f -- composer.json composer.lock package.json package-lock.json database routes   # expect nothing
```

**Claims to check in the code:**

- `app/Listeners/StripImageMetadata.php`: every JPEG, PNG and WebP upload is re-encoded with GD whether or not ImageMagick is installed. The result is read back and checked. A picture that fails is removed and the upload refused.
- `app/Support/PictureInspector.php`: only exact block shapes are accepted (your R4-03 points).
- `app/Support/PictureCleaner.php`: one bounded copy helper; cleanup that is checked and logged without paths (your R4-02 points). Pixel budget: 12 million opened in full; ImageMagick shrinks larger pictures where it is present; refused above 80 million.
- `app/Filament/Pages/SmartTvSettings.php`: TV home-screen photos are cleaned where they are stored.

**Known limits, stated in the response, §3:**

- A media-library picture is cleaned just after it is stored, in the same request, not before.
- Pictures attached to incoming email are kept as received.
- The framework's temporary upload folder is not covered.
- Pictures stored before the release are not covered.
- GIFs are not re-encoded.

**Evidence offered:**

- GitHub run **48113981307** on `check/photo-privacy-hotfix` (`316f0c7`). Its first job fails unless the workflow file is the only difference from `bf2801f`. Tests passed with ImageMagick (995 tests) and without it (995 tests); formatting, Composer and npm audits and the production build passed too. It had no secret scan and no static analysis, because neither is set up at that base. An earlier run, 48113845711, failed before any job started because the workflow file had a syntax error.
- The development machine: 995 passed.
- After deployment, read-only: `/up` returns 200; `PictureCleaner` is loaded; ImageMagick is present; the 12-megapixel budget is in force; no upload had been made since the release.

**Not done after release:**

- No signed-in upload on the live site.
- No memory reading.
- No inventory of pictures stored before the release. That needs the owner's approval.

## 3. Review B: the R4 findings on the review branch

Main commit: `a0a72d1`. Response sections are given in brackets.

| Finding | Claim | Where to look |
|---|---|---|
| R4-01 | Release checks run on one commit, which must be the one GitHub reports. No skipping. Checking an older commit by hand is a separate workflow that cannot produce the Release gate. (§6) | `.github/workflows/quality.yml`, `.github/workflows/check-commit.yml`; run 48106597353 |
| R4-02 | One bounded copy helper on every path; verified cleanup. (§6) | `CleaningFilesystem.php`, `PictureCleaner.php`, `tests/Feature/Quality/PictureStructureTest.php` |
| R4-03 | Exact block shapes; no colour profiles; GIF frame and size limits. (§6) | `PictureInspector.php`, same test file |
| R4-04 | Forward-only clock; time checked before every operation; turns between held and new mail; writes only while still holding the folder, inside a row-locked transaction. (§6) | `MailboxSync.php`, `tests/Feature/MailCentre/MailSyncTest.php` |
| R4-05 | Sign-out owed is kept on disk; answers to an earlier sign-in are discarded; a sign-in that could not be saved is cancelled at the server. (§6) | Staff app `75d60d4` |
| R4-06 | Every return clears the guest's details; answers that arrive late are discarded. (§6) | TV app `b216869` |
| R4-07 | The staging seeder refuses any database but the one named for staging, and any real outside service. Isolation checked read-only. (§6, §7) | `database/seeders/StagingSeeder.php`, `tests/Feature/StagingEnvironmentTest.php` |
| R4-08 | Accepted exceptions are pinned by content. The test guard also refuses unsafe read and write servers. (§6) | `.github/accepted-exceptions.txt`, `tests/TestCase.php` |

**Evidence offered:**

- Website `a0a72d1`, run 48106597353: all 8 jobs green, 1,098 tests on Linux with ImageMagick.
- Staff app `75d60d4`, run 48104295891: green, 69 unit tests.
- TV app `b216869`, run 48104307820: green, 53 unit tests.

**Functional tests on staging** (§8), with made-up records only:

- Covered: bookings, invoices, credit note, payment, check-in and check-out, attendance and corrections, staff tasks and messages, photographs (small, broken and 12-megapixel), TV pairing, guest requests and messages.
- Result: 52 scripted checks and 8 follow-ups. Five did not pass as written; each is explained in §8 as a test mistake or a correct refusal by the application.

**Backups and isolation** (§5, §7, read-only):

- 35 production archives, newest 8 December. None has been restored.
- One day of point-in-time recovery.
- Staging and production use different clusters, servers, passwords, buckets and keys. Staging's credentials were refused by production's database server.

## 4. Open items the implementer knows of

- No pull request into `main` has run, and `main` is not protected.
- No backup has been restored.
- No real phone or TV has been tested. Procedures are in `docs/DEVICE_TEST_PROCEDURES.md`.
- The Email Centre has not been run against a real mailbox. Its listener stays off.
- Task, guest-review and work-activity photos are stored on the instance's own disk on Cloud, so a deployment clears them. Found during the staging tests; not fixed.
- Production reports its environment name as `staging`.
- The review branch must merge `main` (`bf2801f`) before its own release. The hotfix and the review branch hold different versions of the same picture files, so that merge must keep the review branch's clean-before-storing design without weakening either.
- The release checklist sorts all of this into blockers, technical debt and future improvements: `docs/RELEASE_CHECKLIST.md`.

## 5. Questions for you

1. Is `bf2801f` sound as a production fix for N-1, and is anything in it a regression risk that should be corrected forwards now?
2. Are R4-01 to R4-08 closed, partly closed or open?
3. Is the blocker list in `RELEASE_CHECKLIST.md` §6.1 complete and correctly sorted?
4. Is anything else needed before the review branch is merged, beyond what §4 lists?
