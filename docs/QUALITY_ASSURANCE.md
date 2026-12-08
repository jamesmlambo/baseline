# Quality assurance: automated checks

Set up on 8 December 2026 across the three Lodge@Nyala repositories. Everything stated as a result below was
run; where something was not run or does not pass, it says so. Statuses here are the implementer's claims and
are meant to be checked by the independent reviewer.

| Repository | Visibility | Branch with this work | `main` |
|---|---|---|---|
| Website `jamesmlambo/baseline` | public | `review/code-review-fixes` | untouched (`08e2cc1`) |
| Staff app `jamesmlambo/lodge-nyala-staff` | private | `review/quality-checks` (new) | untouched (`59d91aa`) |
| TV app `jamesmlambo/lodge-nyala-tv` | private | `review/quality-checks` (new) | untouched (`9b3db05`) |

Nothing was merged, no repository setting or branch protection was changed, and nothing was deployed to
production. Pushing to the website's review branch redeploys the staging site, as before.

## 1. Where things stand

> **Updated 8 December 2026 after the fourth independent verification** (`CODE_REVIEW_RESPONSE_5.md`). This comes
> before, and where it differs replaces, the earlier update below and sections 5, 6 and 9:
>
> - **Nothing is skipped any more (R4-01).** The rule that skipped code checks for document-only pushes is removed
>   from all three repositories: it could count an earlier green run that had not checked that commit. Every push
>   and every pull request runs every job.
> - **A run can only speak for the commit it checked out (R4-01).** On the website a first job, **Commit checked**,
>   reads the commit really checked out, prints it beside the one GitHub reports for the run, and fails if they
>   differ. Every other job checks out that exact commit. The **Release gate** needs every job to have succeeded,
>   none skipped. The Android workflows make the same comparison in their security job.
> - **Checking an older commit is a separate workflow** (`.github/workflows/check-commit.yml`, "Check a named
>   commit (not a release check)"), started by hand with a `ref`. Its jobs appear under the name "Named commit",
>   so they cannot be mistaken for, or required as, the release check. The main workflow no longer takes a `ref`.
> - **Accepted exceptions are pinned by content (R4-08).** `.github/accepted-exceptions.txt` now holds the
>   checksum of the static-analysis baseline, of the secret-scan ignore file and of the scanner's rules, beside the
>   counts. Replacing one entry with another, same count, fails. A missing file fails, except when a named older
>   commit is being checked. Both Android apps have the same file for their lint baseline, the list of switched-off
>   lint rules and the scanner's rules.
> - **Test isolation (R4-08):** separate read and write database servers in a connection's settings are each
>   checked as the connection they would open.
> - **Still not done:** branch protection is not switched on, so the release gate is not yet *required* by GitHub
>   (owner's approval needed), and no real pull request into `main` has been run.

> **Updated 8 December 2026 after the third independent verification** (`CODE_REVIEW_RESPONSE_4.md`). What changed
> since this document was written:
>
> - **Workflows redesigned (R3-01).** A pull request is always checked as the merge it would produce. Code checks are
>   skipped only on a push to a branch other than `main` or `release/*` when nothing but documents changed since the
>   nearest earlier commit whose code checks all passed (found from GitHub's own check records). A last job, **Release
>   gate**, always runs and fails on any failed, cancelled or unexplained skipped job. Any commit can be checked by a
>   manual run with a `ref`; a manual run has its own queue slot. This replaces the "not run twice" rule in section 6.
> - **Website jobs: 8** (the seven before, plus the release gate). On commit `276a99b`: all pass; tests 1036 passed,
>   0 skipped, on Linux with ImageMagick.
> - **The production commit `8c45ef4` checked on the same runner:** audit, style, static analysis and build pass; two
>   photo-data tests fail (finding N-1 in the response); the secret scan shows the three known placeholders.
> - **D-03 is fixed:** an empty backup address falls back to the sender address, and the workflow no longer supplies a
>   placeholder on the branch.
> - **Test isolation extended (section 5):** every database connection is checked when opened, and tests refuse saved
>   settings, a non-testing environment and any real mail, message, push, payment, mailbox or AI setting.
> - **Accepted exceptions pinned (R3-08):** `.github/accepted-exceptions.txt` holds the accepted number of
>   static-analysis baseline entries (131), ignored secret-scan findings (3) and the checksum of the scanner's rules.
>   The secret-scan job fails when the real figures differ. To accept a change, edit that file in the same commit.
> - **Android:** explicit no-backup and no-transfer rules; the `DataExtractionRules` baseline entries are gone.

| Repository | Result on GitHub Actions | What is not green |
|---|---|---|
| Staff app | All 5 jobs pass | Nothing |
| TV app | All 5 jobs pass | Nothing |
| Website | All 7 jobs pass (since the package update, commit `bb2e640`) | Nothing. Before the update, 4 jobs failed (D-01, D-02). |

The owner approved the package update on 8 December 2026; it resolved both website failures. The update, the
advisories it closed and the checks made on it are in `docs/DEPENDENCY_UPGRADE_REPORT.md`.

## 2. Tools configured

### Website

| Tool | What it does here | Result |
|---|---|---|
| **Larastan 3.16 / PHPStan 2.4** | Static analysis of `app`, `bootstrap/app.php`, `config`, `database`, `routes` at **level 5 of 10** | Passes on GitHub and the laptop, against a baseline of 168 existing findings that are technical debt still to be worked off (section 7, D-05). |
| **Laravel Pint 1.x** (already installed) | Formatting check only (`pint --test`); never rewrites | Passes on GitHub and the laptop |
| **Composer audit** (built in) | Known vulnerabilities and abandoned packages, read from `composer.lock` | Passes: 0 advisories (40 before the update, D-01). One development-only package is abandoned and is a written exception (D-07). |
| **npm audit** (built in) | Same for JavaScript packages | Passes: 0 vulnerabilities |
| **Pest 4** (already installed) | The existing suite, on PostgreSQL | GitHub (Linux, ImageMagick on): 996 passed, 0 failed, 0 skipped, 5,059 assertions. Laptop: 994 of 994 before two picture tests were added. |
| **Gitleaks 8.30.1** | Secrets in any commit | Passes: 116 commits, 3 findings, all three read and confirmed to be test values |
| **Production build** | `composer install --no-dev`, `npm ci`, `npm run build`, route and view caches | Passes on GitHub (32 s) |

### Staff app and TV app

| Tool | What it does here | Staff | TV |
|---|---|---|---|
| **Android Lint** (AGP 9.5.3, built in) | Debug and release; fails on any error or warning not already in `app/lint-baseline.xml`; 38 security, privacy and leak checks forced to error | Passes; 15 recorded | Passes; 6 recorded |
| **Kotlin compiler warnings** | Every warning must be in `quality/kotlin-warnings-baseline.txt`; a new one fails | Passes; 12 recorded | Passes; 13 recorded |
| **Unit tests** (existing) | `testDebugUnitTest` | 58 passed | 49 passed |
| **Debug build** | `assembleDebug` | Passes | Passes |
| **Dependency check** | Every locked library looked up in the public OSV database | 181 libraries, 0 vulnerable | 148 libraries, 0 vulnerable |
| **Manifest check** | The merged release manifest may hold only the permissions and exported components in `quality/manifest-allowlist.txt`; backups off, no cleartext, not debuggable | Passes; 6 permissions, 3 exported | Passes; 4 permissions, 5 exported |
| **Source rules** | Plain `http://`, weakened certificate checks, logging, network body logging, plain preference files, world-readable or shared storage, hard-coded credentials, secret files tracked in git, server address not https | Passes; 1 reviewed exception | Passes; 1 reviewed exception |
| **Gitleaks 8.30.1** | Secrets in any commit | Passes: 24 commits, 0 findings | Passes: 20 commits, 0 findings |

No formatter is configured for the Android apps (section 10).

### How the Android checks map to the areas named in the brief

| Area | What guards it automatically | What does not |
|---|---|---|
| Staff account isolation | Existing unit tests (`StaffControllerTest`, `HttpStaffRepositoryTest`: sign-out, token hand-over, no token overwrite); source rules stop tokens going to plain preferences or logs | Two real phones signing in and out were never run |
| Notification privacy | Source rules (no logging); lint `LogConditional`; manifest allowlist keeps the messaging service unexported | The wording of push alerts is a server and owner decision (neutral push text is still open) |
| Guest turnover (TV) | Existing unit tests (`TvControllerTest`: a TV taken off its room drops the guest, late answers not shown) | A real TV box changing guests was never run |
| Offline behaviour | Existing unit tests with a fake server (time-outs, kept copy, waiting sign-outs) | Real poor-network conditions |
| Memory consumption | Lint `StaticFieldLeak` and `Recycle` forced to error; `ImageBudgetTest` and `BoundedReadTest` | No on-device memory measurement: that needs a device or emulator, which these free runners do not provide cheaply |

## 3. Dependencies added and why

| Package | Where | Licence | Why |
|---|---|---|---|
| `larastan/larastan` ^3.16 | Website, development only | MIT | Named in the brief. PHPStan with knowledge of Laravel models, casts and facades. |
| `phpstan/phpstan` 2.4.0 | Website, development only (brought in by Larastan) | MIT | The analyser itself. |
| `iamcal/sql-parser` 0.7 | Website, development only (brought in by Larastan) | MIT | Lets Larastan read squashed schema files. |

Nothing was added to the production website, to npm, or to either app's Gradle dependencies. The Android checks
use what the Android Gradle Plugin, Gradle, Bash and Node already provide. No package was upgraded.

Downloaded tools that are not dependencies: Gitleaks (MIT), fetched by the workflow from its official releases
page and verified against a pinned SHA-256 before it runs. A copy was downloaded to a temporary folder on the
laptop for the first scans.

## 4. Configuration files created or changed

### Website

| File | Purpose |
|---|---|
| `phpstan.neon` | Level, paths, and `parseModelCastsMethod: true` (without it, every cast date, enum and money field reads as text: 898 findings instead of 168) |
| `phpstan-baseline.neon` | The 168 findings that existed on 8 Dec 2026. Generated, never hand-edited. |
| `.gitleaks.toml` | Gitleaks' own rules plus project rules: Laravel `APP_KEY`, values in environment files, committed `.env` files, Android signing files and keystore passwords, Firebase and service-account files, database exports, private-key files, mail sign-ins in addresses |
| `.gitleaksignore` | Three reviewed test values, each with a comment |
| `.github/workflows/quality.yml` | The workflow (section 6) |
| `composer.json` | Larastan added; scripts `composer analyse` and `composer format:check` |
| `tests/TestCase.php` | Safety guard (section 5) |

### Each Android app

| File | Purpose |
|---|---|
| `app/build.gradle.kts` | Lint settings; dependency locking for runtime and compile classpaths; the `verifyReleaseManifest` task |
| `app/lint-baseline.xml` | Lint findings that existed on 8 Dec 2026 |
| `app/gradle.lockfile` | Exact library versions (Gradle's own locking; no plugin) |
| `quality/check-source-rules.sh`, `quality/source-rules-allow.txt` | Source rules and their one written-out exception |
| `quality/check-kotlin-warnings.sh`, `quality/kotlin-warnings-baseline.txt` | Compiler-warning gate |
| `quality/check-dependencies.mjs` | OSV lookup of the lockfile |
| `quality/manifest-allowlist.txt` | Allowed permissions and exported components, each with its reason |
| `.gitleaks.toml`, `.gitattributes`, `QUALITY.md`, `.github/workflows/quality.yml` | Scanning rules, line endings for scripts, the short guide, the workflow |

Two lint checks are switched off in the apps, both with a comment in the build file: `PropertyEscape` (it
inspects each machine's untracked `local.properties`) and, in the TV app only, `IconMissingDensityFolder`
(cosmetic, and its message contains an operating-system path, so a baseline entry cannot match on both Windows
and Linux). No security check is switched off anywhere.

## 5. Test isolation

- `phpunit.xml` already forces `APP_ENV=testing`, database `baselineCL_testing`, an empty `DB_URL`, array mail,
  a fake AI driver, fake mail servers, empty push and Firebase credentials, a sync queue and no broadcasting.
- **New (`tests/TestCase.php`):** every feature test now refuses to start unless the database name ends in
  `_testing`, the host is this machine (or the runner's own service) and no database URL is set. Tests wipe
  their database, so this is the guard against a wrong `.env`.
- **New:** `Http::preventStrayRequests()` is on for every feature test, so a web request a test did not fake
  (a payment, SMS or webhook call) throws instead of being sent. The suite passes with it: 994 of 994.
- On GitHub the test job starts its own PostgreSQL 18 container, used for that run only, and a workflow step
  refuses any other host. The workflow has no secrets, so it has nothing with which to reach production or
  staging.

Not covered: unit tests that do not boot the application are outside this guard (they do not touch a database).

## 6. GitHub Actions workflows

One workflow per repository, `.github/workflows/quality.yml`, triggered by every push, by pull requests and by
hand. A pull request from a branch of the same repository is not run twice: the push already checked that commit.

| Job | Website | Android apps | Runs when |
|---|---|---|---|
| Security scanning | Secret scan; dependency audit (2 jobs) | Secrets, source rules, dependencies (1 job) | **Always** |
| Formatting | Pint | none (section 10) | Code changed |
| Static analysis | Larastan | Lint, Kotlin warnings, manifest | Code changed |
| Automated tests | Pest on PostgreSQL | Unit tests | Code changed |
| Build verification | Production packages and assets | Debug APK | Code changed |

- "Code changed" is false only when a push touches nothing but documentation. On `main`, on a new branch, on a
  manual run, or when the earlier commit is unknown, everything runs. Security jobs are never skipped.
- A newer push to a branch cancels the run still going for the older one.
- Composer, npm and Gradle downloads are cached, keyed on the lock files.
- Every third-party action is pinned to a full commit, not a tag. Permissions are `contents: read`.
  Checkouts do not keep credentials.
- There is no deploy step and no secret. The workflows cannot deploy anywhere. Note that Laravel Cloud deploys
  production when `main` changes, whatever these checks say; only branch protection (section 9) makes a green
  run a condition of reaching `main`.

Measured job times from the first full runs (cold caches):

| Repository | Security | Static analysis | Tests | Build | Billed minutes (each job rounds up) |
|---|---|---|---|---|---|
| Staff app | 7 s | 4 min 40 s | 3 min 25 s | 5 min 44 s | 17 |
| TV app | 7 s | 3 min 46 s | 3 min 5 s | 3 min 39 s | 14 |
| TV app, second run (warm cache) | 7 s | 3 min 34 s | 2 min 27 s | 2 min 58 s | 12 |
| Website | 7 s + 20 s | 19 s (formatting 43 s) | 5 min 38 s | 21 s | free (public repository) |

## 7. Existing defects found

Severity is the implementer's judgement. "Genuine" means the tool is right; "false positive" means the code is
correct and the tool cannot see why.

### D-01. High. Genuine. 40 published security advisories in the website's PHP packages. **Fixed on the review branch (`bb2e640`) and released to production on its own on 8 December 2026 (`8c45ef4` on `main`).**

`composer audit` on `composer.lock`. Production runs these versions. No package is abandoned.

| Package (installed) | Advisories | Examples |
|---|---|---|
| `filament/*` 5.11.4 (7 packages) | 18 | Mounted action authorization can be bypassed; RichEditor stored XSS; RichEditor attachments may expose private files; malformed login input can disclose registered email addresses |
| `laravel/framework` 13.43.0 | 1 (rated high) | CVE-2026-142610: numeric validation can exhaust resources |
| `symfony/mailer` 8.1.10 | 2 | `require_tls` can be bypassed by a man in the middle |
| `symfony/routing`, `http-kernel`, `html-sanitizer` 8.1.11 | 4 | Generated URLs can be sent to another host |
| `spomky-labs/pki-framework` 1.6.3 | 12 | Certificate parsing denial of service (used by web push) |
| `web-token/jwt-library` 4.3.0 | 2 | Token forgery in one key-agreement mode; denial of service |
| `league/csv` 9.29.0 | 1 | Denial of service on invalid multibyte input |

Which of these are reachable in this application was not assessed one by one. The Filament authorization
bypass and the login email disclosure concern the admin panel directly.

**Smallest correction:** `composer update` within the existing version constraints (every direct package has a
"semver-safe" update available; about 144 packages move, for example Filament 5.11.4 to 5.12.5 and Laravel
13.43 to 13.45), on the review branch, then the full suite, staging, review, and only then `main`. Not done:
upgrades need the owner's approval.

### D-02. Medium. Genuine. `composer.lock` points at a download address that no longer exists. **Fixed on the review branch (`bb2e640`).**

`laravel/cloud-cli` v0.7.9 (development only) is locked to `github.com/laravel/cloud-cli` at commit `4a99065`.
That project's source has moved to `laravel/cloud-cli-php`; the old address now answers 404. Effect: a fresh
`composer install` with development packages fails on any machine that has no cached copy, including GitHub
Actions, so three website jobs cannot start. Production builds use `--no-dev` and are not affected; the build
job proves that.

**Smallest correction:** `composer update laravel/cloud-cli` (0.7.9 to 0.7.10, a patch release of a
command-line tool the application never loads). Attempted and stopped, because it is a dependency change
without owner approval. D-01's update would also fix it.

### D-03. Low. Genuine. `.env.example` cannot start the application as it stands

`BACKUP_NOTIFY_EMAIL=` is present but empty, and the backup package refuses to boot with an empty address
(`config/backup.php:245` only falls back when the variable is absent). Found when the build job failed.
**Smallest correction:** delete that line from `.env.example` or comment it out. Not changed; the workflow
supplies a placeholder address instead.

**Fixed on 8 December 2026** (`818ae4e`): `config/backup.php` falls back to the sender address when the variable is
empty as well as when it is absent. Test: `TestIsolationTest`.

### D-04. Low. Genuine. Old AndroidX Fragment library on the staff app's classpath

Lint `InvalidFragmentVersionForActivityResult` at `MainActivity.kt:61`. Firebase brings in
`androidx.fragment` 1.1.0, older than the 1.3.0 the activity-result API expects. The app uses no fragments, so
no fault is known. **Smallest correction:** a version constraint for `androidx.fragment:fragment` (Apache 2.0);
that is a Gradle dependency line, so it needs approval. Recorded in the lint baseline.

### D-05. Low. The 168 Larastan findings in the baseline

Every one was read. None changes what the application does today. By kind:

| Count | Kind | Verdict | Example |
|---|---|---|---|
| 53 | Null-safe `?->` where the value cannot be null | Genuine, harmless redundancy | many list screens |
| 15 | "Undefined property" for discount and office-code columns | False positive: those columns are added by migrations that loop over tables, which Larastan cannot read | `app/Models/Concerns/HasDiscount.php:17` |
| 8 | `withResponsiveImages()` "undefined" | False positive: the media library forwards the call | `app/Models/Concerns/HasWebImages.php:25` |
| 19 | Method or property "undefined" on a general `Model`, interface or query type | False positive: the object is always the specific class | `app/Filament/Resources/Invoices/EmailHistory.php:26`, `app/Services/MailCentre/Server/ImapMailServer.php:80` |
| 4 | Filament page `$form` "undefined" | False positive: provided by Filament at run time | `app/Filament/Pages/SmartTvSettings.php:64` |
| 32 | Declared return or parameter type is looser or tighter than the value | Genuine, documentation only | `app/Http/Controllers/Site/SitemapController.php:28` |
| 10 | `array_values()` on something already a list | Genuine, harmless | `app/Services/Staff/Screens/StaffScreen.php:32` |
| 21 | Comparison or check that is always true or always false | Mostly defensive code; 5 are false positives where a model field is empty before first save | `app/Models/MaintenanceSchedule.php:40` |
| 6 | Other single items | See below | |

Worth a small tidy-up, none urgent:

| File and line | Finding | Smallest correction |
|---|---|---|
| `app/Services/Payments/PaymentLedger.php:35` | `$settings` is injected and never used | Remove the constructor parameter |
| `app/Services/SmartTv/TvStay.php:51` | A `@var` note names a variable that is not in that loop | Correct or delete the note |
| `app/Http/Controllers/Site/DocumentController.php:22` | `match` has no default arm | None needed: the route only accepts the three handled values (`routes/web.php:68`). A `default => abort(404)` would make that visible in the file. |
| `app/Services/MailCentre/Server/ImapMailServer.php:200` | A `catch` for an exception type the analyser believes cannot be thrown | Leave: the mail library does throw it; its code lacks the annotations |
| `config/media-library.php:122` | Names a class from a paid add-on that is not installed | Leave: it is the package's published default and is never loaded |
| `database/seeders/StagingSeeder.php:167` | `??` on a variable that always exists | Remove the `??` |

### D-07. Low. Genuine. The Laravel Cloud command-line package is marked abandoned

Found after the update. Packagist marks `laravel/cloud-cli` (development only) as abandoned in favour of an npm
package. It still works at 0.7.10 and is never installed on a server. It is a written exception in
`composer.json` (`config.audit.ignore-abandoned`) so the audit still fails on any other abandoned package.
**Smallest correction:** move to the npm tool when convenient; that adds an npm development dependency and
needs approval.

### A note on the baselines: they are technical debt, not resolved findings

The 168 PHPStan findings, the 21 Android Lint findings (15 staff, 6 TV) and the 25 Kotlin compiler warnings
(12 staff, 13 TV) that sit in baseline files are **still there in the code**. The baselines only stop them from
hiding new findings. A green check means "nothing new", not "nothing wrong". They should be worked off in
small batches (section 8, "Raising the bar over time"), starting with the genuine ones in D-05 and D-06, and
the independent reviewer should treat each baseline file as an open list.

### D-06. Low. Android lint and compiler findings recorded in baselines

| App | Finding | Verdict |
|---|---|---|
| Both | `OldTargetApi`: targets API 36, newest is 37 | Genuine; raise the target after testing on API 37 |
| Both | `DataExtractionRules`: `allowBackup="false"` alone is the pre-Android 12 way | Genuine, low: add a `dataExtractionRules` file that excludes everything, so device-to-device transfer is also refused |
| Both | `IconLauncherShape` | Cosmetic |
| Staff | `ModifierParameter` ×3, `ObsoleteSdkInt`, `UseKtx` ×2, `AutoboxingStateCreation` ×4 | Style and tiny efficiency |
| TV | `DiscouragedApi` (fixed landscape), `ChromeOsAbiSupport` | Intended for a TV box |
| Staff | 12 compiler warnings: deprecated Compose and Firebase APIs, ignored `runCatching` results | Genuine, low; the deprecated `FirebaseMessaging.token` call at `StaffPush.kt:78` is the one to plan for |
| TV | 13 compiler warnings: ignored `runCatching` results, deprecated `BasicTextField` | Genuine, low |

### Checked and found clean

- Secrets: no real secret in any of the 160 commits across the three repositories. The three website findings
  are a made-up `Idempotency-Key` in a test and the sample browser-push keys from the Web Push documentation.
- Tracked files: no `.env`, keystore, signing file, Firebase file, key file or database export is tracked
  anywhere. (`database/create-databases.sql` creates two empty local databases and holds no data.)
- Android libraries: no known vulnerability in any locked version.
- npm packages: no known vulnerability.

## 8. Running the checks locally

### Website (Git Bash or PowerShell, from the project folder)

| Check | Command |
|---|---|
| Static analysis | `composer analyse` |
| Formatting (report only) | `composer format:check` |
| PHP dependency audit | `composer audit --locked --abandoned=fail` |
| JavaScript dependency audit | `npm audit --package-lock-only` |
| Tests | `php artisan test --compact` |
| Secrets | `gitleaks git . --config .gitleaks.toml --redact=100` |
| Production build | `npm run build` |

When PHPStan is run by an AI coding agent, the installed `laravel/pao` package shortens its output; set
`PAO_DISABLE=1` to see the full list.

### Android apps

See `QUALITY.md` in each app repository. In short: `bash quality/check-source-rules.sh`,
`node quality/check-dependencies.mjs`, `bash quality/check-kotlin-warnings.sh`,
`./gradlew :app:lintDebug :app:lintRelease :app:verifyReleaseManifest :app:testDebugUnitTest :app:assembleDebug`.

### Raising the bar over time

1. Fix a group of baseline findings, then regenerate the baseline
   (`vendor/bin/phpstan analyse --memory-limit=2G --generate-baseline phpstan-baseline.neon`). PHPStan fails if
   an entry no longer matches anything, so the file can only shrink honestly.
2. When the baseline is empty or nearly so, raise `level` by one in `phpstan.neon` and repeat. Level 6 adds 12
   findings today.
3. The same rule holds for `app/lint-baseline.xml` and `quality/kotlin-warnings-baseline.txt`: entries are
   removed when fixed, never added to pass a check.

## 9. Release workflow and recommended branch protection

1. **Claude Code** implements on a review branch (`review/…`), never on `main`.
2. **GitHub Actions** runs the checks on every push to that branch.
3. **Laravel Cloud staging** deploys the website's review branch for hands-on testing. For the apps, a debug
   build pointed at staging.
4. **ChatGPT** reviews the branch independently and writes its report; findings are answered on the branch.
5. **The owner** approves and merges the pull request into `main`. For the website that merge is what deploys
   production.

**Nothing below has been switched on.** Recommended settings for `main`, to be applied by the owner:

| Setting | Website | Android apps |
|---|---|---|
| Require a pull request before merging | Yes | Yes |
| Required approvals | 0 while there is one human on the project (GitHub does not let an author approve their own pull request); 1 once there is a second person | Same |
| Require status checks to pass, and the branch to be up to date | `Security · secret scan`, `Security · dependency audit`, `Formatting · Pint`, `Static analysis · Larastan`, `Tests · Pest on PostgreSQL`, `Build · production packages and assets` | `Security · secrets, source rules, dependencies`, `Static analysis · Android Lint, Kotlin warnings, manifest`, `Tests · unit tests`, `Build · debug APK` |
| Require conversation resolution | Yes | Yes |
| Block force pushes and deletion | Yes | Yes |
| Apply to administrators too ("Do not allow bypassing") | Yes | Yes |
| Require linear history | Optional | Optional |

Things to know before switching it on:

- **The private app repositories cannot have branch protection on the GitHub Free plan.** GitHub's billing page
  lists protected branches and required status checks as not included in GitHub Free. The choices are GitHub Pro (a paid
  subscription, so the owner's decision), or keeping the rule by habit: merge only when the run is green.
- The website repository is public, so protection there is free.
- D-01 and D-02 are resolved on the review branch, so the website's checks can now be made required without
  blocking merges. That is still the owner's decision; nothing has been switched on.
- A job that is skipped because only documentation changed counts as passed for a required check.
- Also free and worth switching on in each repository's settings, with approval: GitHub secret scanning with
  push protection (public repository), and Dependabot alerts (all three).

## 10. Costs and limits

**Estimated monthly running cost: R0 / $0.** No paid service, subscription, Laravel Cloud resource or background
worker was added.

| Item | Allowance | Expected use |
|---|---|---|
| Website (public repository) | GitHub Actions is free and unmetered on standard runners | Not counted |
| Staff app + TV app (private, GitHub Free plan) | 2,000 minutes a month in total, 500 MB of stored artifacts | 14 to 17 billed minutes per code push (measured, cold cache); 2 minutes for a documentation-only push |

At 30 code pushes a month to each app: about 930 minutes, under half the allowance. At 60 each the allowance
would be reached. When it is used up, GitHub stops running jobs on private repositories until the next month;
it does not charge unless a spending limit above zero has been set on the account.

**Verified on GitHub's billing pages on 8 December 2026:** the account is on **GitHub Free** ($0.00 a month),
which includes **2,000 Actions minutes a month**. Actual use so far, all from today's set-up: 5 runs in the two
private repositories, **53 billed minutes** by job (22 staff app, 31 TV app), about 2.7% of the allowance.
GitHub's usage page showed $0.30 gross and **$0 billed** for 8 December, and noted that its figures lag. The
website repository used 34 job-minutes over its first 5 runs, which are free because it is public.

If minutes ever run short, the cheapest saving is to merge the Android tests and build into one job (each job
rounds up to a whole minute and pays its own Gradle start-up); that is roughly 4 billed minutes per push.

## 11. Remaining limitations

- The admin panel screens were not exercised on staging after the package update, because every admin account
  must first set up two-step sign-in (`docs/DEPENDENCY_UPGRADE_REPORT.md` section 8).
- Whether Laravel Cloud's servers have ImageMagick is still unknown; the ImageMagick route is now tested on
  GitHub's runner only.
- Tests are not analysed by PHPStan (`tests/` is outside its paths).
- Static analysis at level 5 does not check missing type declarations (level 6) or possibly-null access (level 8).
- No Kotlin formatter (ktlint or similar): it would be a new Gradle dependency, which needs approval.
- The Android dependency check covers libraries that ship in, or are compiled into, the app. Gradle plugins and
  the build tools themselves are not locked or checked.
- The dependency checks know only published advisories. They say nothing about whether an advisory is reachable
  in this application.
- The source rules are text patterns. They catch the obvious mistake, not a determined workaround, and they are
  no substitute for the independent review.
- No instrumented (on-device) Android tests, no memory profiling, no real phone, TV box, IMAP server or Firebase
  project is exercised by any of this.
- Gitleaks finds secrets that look like secrets. A password written as an ordinary word in a comment would pass.
- Laravel Cloud deploys production on any change to `main` regardless of these checks, until branch protection
  on the website repository is switched on.
- Pictures stored before the picture-cleaning change, and the other open owner decisions listed in
  `CODE_REVIEW_RESPONSE_3.md`, are unchanged by this work.

## 12. Commits

Each part is its own commit so it can be reviewed separately.

| Repository | Commit | What |
|---|---|---|
| Website | `e6de032` | Larastan, `phpstan.neon`, baseline, Composer scripts |
| Website | `8720ead` | Test safety guard |
| Website | `80a126b` | Gitleaks rules and reviewed exceptions |
| Website | `7d674a8`, `d7d2221` | Workflow; placeholder backup address |
| Website | `bb2e640` | Package update (see `DEPENDENCY_UPGRADE_REPORT.md`) |
| Website | `5d19c87`, `d0fa7c8` | Two picture tests for ImageMagick, and their correction |
| Staff app | `b3546b5`, `efe656e`, `2067ce3`, `2db3cba` | Checks and baselines; Gitleaks rules; workflow; executable wrapper and `QUALITY.md` |
| TV app | `4c6dafb`, `44c86fa`, `59f9b9f`, `5b73d01`, `ef7c818` | Same, plus the icon-folder lint check switched off |

The earlier review and verification documents in `docs/` are unchanged.
