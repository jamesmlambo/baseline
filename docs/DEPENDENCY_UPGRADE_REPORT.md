# Dependency upgrade report

Written 8 December 2026 for independent review. It covers the PHP package update made on the website's
`review/code-review-fixes` branch (commit `bb2e640`) and what was done to check it. Statements of result were
run and observed; anything not run says so. Statuses are the implementer's claims, not verification.

- Approved by the owner on 8 December 2026 ("Update all packages").
- Nothing was merged into `main`. Production was only read (metrics and the `/up` health page). No paid service
  was added.
- Production ran `main` at `08e2cc1` with the old package versions while this report was written. **Update, later on 8 December 2026:** the package update alone was released to production as `8c45ef4` (section on urgent mitigation). The rest of the review branch is not released.

## 1. Summary

| Question | Answer |
|---|---|
| What changed | `composer update` within the version limits already in `composer.json`. 70 packages moved (61 production, 9 development), 1 was added and 1 removed by those moves. No major version changed. No constraint in `composer.json` was loosened. |
| Advisories before | 40, in 15 packages |
| Advisories after | 0 (`composer audit --locked`), 0 in npm (`npm audit`) |
| Abandoned packages | 1, development only: `laravel/cloud-cli` (section 5). None at run time. |
| Tests | 996 pass on GitHub's Linux runner with ImageMagick. On the Windows laptop (no ImageMagick) the full suite passed 994 of 994 on the upgraded packages before the two picture tests were added; those two were then run on their own there (1 passes, 1 is skipped). |
| GitHub Actions | All 7 jobs pass on Linux |
| Staging | Deployed and answering; staff panel, Android API and TV API checked. **Admin panel screens were not exercised on staging** (section 8) |
| Urgent action on production | Recommended: release this update soon rather than wait for unrelated review work (section 4). No evidence of exploitation was looked for or found. |

## 2. Packages upgraded

Direct dependencies are marked. Everything else came with them.

### Production packages

| Package | Before | After |
|---|---|---|
| `aws/aws-sdk-php` | 3.407.2 | 3.412.1 |
| `directorytree/imapengine` (direct) | v1.27.0 | v1.27.1 |
| `egulias/email-validator` | 4.0.4 | 4.0.5 |
| `filament/actions` | v5.11.4 | v5.12.5 |
| `filament/filament` (direct) | v5.11.4 | v5.12.5 |
| `filament/forms` | v5.11.4 | v5.12.5 |
| `filament/infolists` | v5.11.4 | v5.12.5 |
| `filament/notifications` | v5.11.4 | v5.12.5 |
| `filament/query-builder` | v5.11.4 | v5.12.5 |
| `filament/schemas` | v5.11.4 | v5.12.5 |
| `filament/spatie-laravel-media-library-plugin` (direct) | v5.11.4 | v5.12.5 |
| `filament/support` | v5.11.4 | v5.12.5 |
| `filament/tables` | v5.11.4 | v5.12.5 |
| `filament/widgets` | v5.11.4 | v5.12.5 |
| `giggsey/libphonenumber-for-php-lite` (direct) | 9.0.44 | 9.0.45 |
| `guzzlehttp/guzzle` | 8.6.0 | 8.6.4 |
| `guzzlehttp/psr7` | 3.6.0 | 3.6.1 |
| `laravel/framework` (direct) | v13.43.0 | v13.45.0 |
| `laravel/prompts` | v0.3.27 | v0.3.28 |
| `league/commonmark` | 2.10.7 | 2.10.11 |
| `league/csv` | 9.29.0 | 9.31.0 |
| `league/uri` | 7.10.0 | 7.10.1 |
| `league/uri-components` | 7.10.0 | 7.10.1 |
| `league/uri-interfaces` | 7.10.0 | 7.10.1 |
| `livewire/livewire` | v4.4.8 | v4.4.12 |
| `minishlink/web-push` (direct) | v11.0.0 | v11.0.1 |
| `mtdowling/jmespath.php` | 2.10.0 | 2.11.0 |
| `nesbot/carbon` | 3.15.1 | 3.15.2 |
| `nikic/php-parser` | v5.9.0 | v5.10.0 |
| `spatie/db-dumper` | 4.1.1 | 4.2.0 |
| `spatie/laravel-activitylog` (direct) | 5.1.5 | 5.1.7 |
| `spatie/laravel-backup` (direct) | 10.5.0 | 10.5.1 |
| `spatie/laravel-medialibrary` (direct) | 11.23.13 | 11.23.16 |
| `spatie/laravel-permission` (direct) | 8.5.0 | 8.6.0 |
| `spomky-labs/pki-framework` | 1.6.3 | 1.6.4 |
| `symfony/clock` | v8.1.9 | v8.2.0 |
| `symfony/console` | v8.1.11 | v8.2.0 |
| `symfony/css-selector` | v8.1.10 | v8.2.0 |
| `symfony/error-handler` | v8.1.10 | v8.2.0 |
| `symfony/event-dispatcher` | v8.1.5 | v8.2.0 |
| `symfony/filesystem` | v8.1.11 | v8.2.0 |
| `symfony/finder` | v8.1.11 | v8.2.0 |
| `symfony/html-sanitizer` | v8.1.11 | v8.2.0 |
| `symfony/http-foundation` | v8.1.11 | v8.2.0 |
| `symfony/http-kernel` | v8.1.11 | v8.2.0 |
| `symfony/mailer` | v8.1.10 | v8.2.0 |
| `symfony/mime` | v8.1.10 | v8.2.0 |
| `symfony/polyfill-deepclone` | (not installed) | v1.44.1 |
| `symfony/polyfill-intl-grapheme` | v1.43.3 | v1.44.1 |
| `symfony/polyfill-mbstring` | v1.43.3 | v1.44.1 |
| `symfony/polyfill-php83` | v1.43.0 | v1.44.1 |
| `symfony/polyfill-php86` | v1.43.0 | v1.44.1 |
| `symfony/polyfill-uuid` | v1.43.0 | (removed) |
| `symfony/process` | v8.1.10 | v8.2.0 |
| `symfony/routing` | v8.1.11 | v8.2.0 |
| `symfony/string` | v8.1.10 | v8.2.0 |
| `symfony/translation` | v8.1.11 | v8.2.0 |
| `symfony/uid` | v8.1.9 | v8.2.0 |
| `symfony/var-dumper` | v8.1.10 | v8.2.0 |
| `vlucas/phpdotenv` | v5.8.0 | v5.8.1 |
| `web-token/jwt-library` | 4.3.0 | 4.3.1 |
| `web-token/jwt-rsa15` | 4.3.0 | 4.3.1 |
| `web-token/jwt-unsecured` | 4.3.0 | 4.3.1 |

### Development-only packages

| Package | Before | After |
|---|---|---|
| `composer/xdebug-handler` | 3.0.5 | 3.1.0 |
| `fidry/cpu-core-counter` | 1.4.1 | 1.5.0 |
| `filp/whoops` | 2.19.3 | 2.19.4 |
| `iamcal/sql-parser` | (not installed) | v0.7 |
| `larastan/larastan` (direct) | (not installed) | v3.16.0 |
| `laravel/boost` (direct) | v2.10.4 | v2.11.1 |
| `laravel/cloud-cli` (direct) | v0.7.9 | v0.7.10 |
| `laravel/mcp` | v1.2.1 | v1.3.0 |
| `laravel/roster` | v1.0.0 | v1.1.0 |
| `orchestra/sidekick` | (not installed) | v1.2.23 |
| `phpstan/phpdoc-parser` | 2.4.1 | 2.6.1 |
| `phpstan/phpstan` | (not installed) | 2.4.0 |
| `symfony/yaml` | v8.1.11 | v8.2.0 |

Also changed by these moves:

| Package | Change | Why |
|---|---|---|
| `symfony/polyfill-deepclone` v1.44.1 | added (production) | New requirement of Symfony 8.2 components. MIT. |
| `symfony/polyfill-uuid` v1.43.0 | removed (production) | No longer required by anything. |
| `orchestra/sidekick` v1.2.23 | added (development) | New requirement of the updated test tooling. MIT. |
| `larastan/larastan` v3.16.0, `phpstan/phpstan` 2.4.0, `iamcal/sql-parser` v0.7 | added (development) | The static-analysis tool approved earlier; not part of this upgrade. MIT. |

Not upgraded, on purpose:

- `league/flysystem-aws-s3-v3` stays at 3.0.0 because `composer.json` pins it to exactly `3.0`
  (3.35.3 exists). It has no open advisory. Loosening the pin is a separate decision.
- `pestphp/pest` 4 to 5, `pestphp/pest-plugin-laravel` 4 to 5 and `phpunit/phpunit` 12 to 13 are major
  versions outside the current limits.

Files that changed: `composer.lock`, `composer.json` (one audit exception, section 5), and Filament's published
browser assets under `public/css/filament`, `public/js/filament` and `public/fonts/filament`, refreshed with
`php artisan filament:upgrade` so they match the new Filament version.

## 3. Security advisories resolved

All 40 were reported by `composer audit` against the old lock file and none is reported against the new one.

"Reachable in production" below is a judgement from reading how this application uses each package. No advisory
was reproduced against the application, and the advisories' own write-ups were read by title and package only.
Treat "not reachable" as "no path found", not as proof.

> **Corrected on 8 December 2026 after the third independent verification** (`CODE_REVIEW_VERIFICATION_3.md`, section 2.2;
> answered in `CODE_REVIEW_RESPONSE_4.md`, section 9). Row 1 below overstated the case: the two public request classes
> it cites use plain whole-number limits, and an inventory found no arbitrary-precision validation rule outside the
> signed-in panels, so a path without sign-in is **not shown**. The Filament notifications advisory, listed further down
> under "no path found", is **possibly reachable without sign-in**, because the notifications component is on the
> panels' sign-in pages. The application's three own CSV files were checked for spreadsheet formula injection: all
> three guard against it and all three now have a test. Neither advisory was reproduced. The upgrade is unaffected.

### Potentially exploitable in production

| # | Package (old version) | Advisory | Who could use it | Why it applies here |
|---|---|---|---|---|
| 1 | `laravel/framework` 13.43.0 | CVE-2026-142610 (rated high): numeric validation can exhaust resources with an extreme exponent | Anyone on the internet, no sign-in | Public forms validate whole numbers with size limits (`app/Http/Requests/Site/ReservationFormRequest.php`, `AvailabilitySearchRequest.php`), as do the TV and staff APIs. A denial of service matters more here because production runs on 512 MB and already peaks at 92% (section 9). |
| 2 | `filament/filament` 5.11.4 | PKSA-75ty-vbr6-frrn: malformed login input can disclose registered email addresses | Anyone on the internet, no sign-in | Both panels use Filament's own sign-in page (`AdminPanelProvider.php:43`, `StaffPanelProvider.php:42`). Staff email addresses could be confirmed, which helps password guessing and phishing. |
| 3 | `filament/actions`, `filament/schemas`, `filament/tables` 5.11.4 | PKSA-tpx2-95gx-cb2w and its twins: mounted action authorization can be bypassed | A signed-in panel user | The panels are built from Filament actions throughout, and the staff panel is used by low-privilege workers. Which action, if any, a worker could reach was not established. |
| 4 | `filament/actions` 5.11.4 | PKSA-1pqh-tc6v-njnt: CreateAction relationship data can be applied to an existing record; PKSA-r75t-g5cb-68p7: disabled action schemas can still persist submitted state | A signed-in panel user | Create actions are used on about 40 screens. |
| 5 | `filament/forms` 5.11.4 | PKSA-7wxf-hrmk-xkm8: RichEditor input handling may allow JavaScript execution | A signed-in user who can edit pages, posts or compose email | The rich-text editor is used for website pages, posts and the Email Centre composer. A content editor's script would run in an administrator's browser. |
| 6 | `filament/forms` 5.11.4 | PKSA-x99b-t2jn-wjv2: RichEditor attachment authorization bypass may expose private files | A signed-in panel user | The same three editors. The page and post editors do not switch attachments off. Not established whether any private file is reachable that way. |
| 7 | `filament/forms` 5.11.4 | PKSA-td9n-qp6m-qm98: crafted repeated item keys can affect validation and disabled fields | A signed-in administrator | Repeaters are used only in Smart TV settings. Low. |
| 8 | `symfony/mailer` 8.1.10 | CVE-2026-133751 and CVE-2026-133755: the TLS requirement can be bypassed, and injected replies trusted, by someone in the middle | Someone able to intercept traffic between Laravel Cloud and the mail server | The Email Centre and system mail send over SMTP. Needs a network position that is unlikely on that path; the consequence would be mail and mailbox sign-in exposed. |

### No path found in this application

| Package (old version) | Advisories | Why no path was found |
|---|---|---|
| `filament/filament` | Queued email verification; bundled requests mixing tenancy context | Email verification and tenancy are not used. |
| `filament/actions`, `forms`, `tables` | Hidden pivot attributes exposed (3 entries) | No relation manager or form here edits pivot data. |
| `filament/actions` | Formula injection in generated exports | Filament's export action is not used; the application writes its own CSV. |
| `filament/forms` | RichEditor mention attributes used for stored XSS | Mentions are not configured. |
| `filament/notifications` | Notification payload processing can exhaust resources | Notifications are created by the server from its own text. The exact trigger was not established, so this one is the least certain in this table. |
| `filament/support` | Registered colour shades can inject CSS | Panel colours are fixed in code. |
| `league/csv` 9.29.0 | Denial of service in `CharsetConverter` | Only Filament's unused import and export features load it. |
| `symfony/html-sanitizer` 8.1.11 | Meta refresh URLs not checked | Inbound email HTML is sanitised with this package, but `meta` elements are dropped outright (`app/Services/MailCentre/EmailHtml.php`). |
| `symfony/http-kernel` 8.1.11 | Inline fragments let forwarded headers change generated URLs | Fragments are not used. |
| `symfony/routing` 8.1.11 | Generated URLs can point at another host (2 entries) | No route has a host placeholder. |
| `spomky-labs/pki-framework` 1.6.3 | 12 entries: certificate, ASN.1 and PEM parsing | Arrives through browser push. The application signs its own short tokens with its own key and never parses a certificate from outside. |
| `web-token/jwt-library` 4.3.0 | Token forgery in one key-agreement mode; denial of service on multi-recipient tokens | Same route. The application only creates tokens; it does not accept or decrypt them. |

Count: 18 Filament, 1 Laravel, 1 CSV, 12 PKI, 2 JWT, 1 sanitizer, 1 HTTP kernel, 2 mailer, 2 routing = 40.

## 4. Does production need urgent mitigation?

**Assessment: yes, it deserves a decision now, but it is not an emergency requiring out-of-hours action.**

- Two issues need no sign-in at all: a denial of service through number validation (rated high by Laravel), and
  disclosure of which email addresses are registered. Neither gives access to data by itself. No check was made
  of production logs for attempts.
- The more serious Filament issues (authorization bypass, script execution, private file exposure) need a
  signed-in account. Today every account belongs to staff, and the admin panel also requires two-step sign-in.
- The fix is the same for all of them: the package update.

**The difficulty:** the update sits on a branch that is 36 commits ahead of `main` and whose last independent
verdict was "do not merge". Waiting for that whole branch to be release-ready leaves production on the
vulnerable versions for as long as the review takes.

**Recommended option:** release the dependency update on its own, as a small change reviewed separately.

**Prepared on 8 December 2026, with the owner's approval of the branch only. Not merged, not deployed.**
Branch `release/dependency-security-update`, one commit (`8c45ef4`) on top of `main` (`08e2cc1`):

| What | Result |
|---|---|
| Files changed against `main` | `composer.json` (the audit exception only), `composer.lock`, and Filament's published assets under `public/`. No application code. |
| Package versions | Identical to the tested lock file on the review branch, less the three development-only packages that static analysis brought in (`larastan/larastan`, `phpstan/phpstan`, `iamcal/sql-parser`), which `main` does not use. |
| Composer audit, npm audit | 0 advisories each |
| Full test suite, `main`'s code on the updated packages (Windows laptop, PostgreSQL test database, no ImageMagick) | 945 passed, 0 failed, 4,838 assertions. `main` has fewer tests than the review branch. |
| Migrations | None |

**Released to production on 8 December 2026, at the owner's request.** `main` was fast-forwarded from `08e2cc1`
to `8c45ef4` (one commit, no force push). Laravel Cloud deployed it by push and the deployment succeeded at
11:43 UTC. Checked straight afterwards, without signing in to production: `/up`, the home page, `/rooms`,
`/sitemap.xml`, and the admin and staff sign-in pages answer 200; the admin panel, the staff API and the TV API
refuse a request without sign-in (401); the sign-in page loads Filament's 5.12.5 assets. No signed-in production
screen was exercised. To undo: revert commit `8c45ef4` on `main` and push; there is no migration to reverse.

The points below were open when it was merged; the owner released with them known:

- **GitHub Actions did not run on it.** The workflow exists only on the review branch, so the Linux and
  ImageMagick result (section 5) covers the review branch's code, not this exact combination.
- **Staging ran it once, with the staging gate added (8 December 2026, owner approved).** The release branch has
  no staging password gate, because that code is only on the review branch, and Laravel Cloud's own password
  protection is not available on the current plan. So a temporary branch, `staging-check/dependency-release`
  (`d576b11`), was made: the release branch plus the two staging commits (gate, no-index, banner, made-up
  accounts). Staging was pointed at it, deployed successfully, checked, then put back on
  `review/code-review-fixes` and redeployed. Result: **23 of 24 checks passed**: the access refusal, public
  pages, staff sign-in and 12 staff pages, the worker refused the admin user list, the Android API (12 of 12)
  and the TV API. The one failure is the administrator sign-in, which stops at two-step sign-in set-up exactly
  as it does on the review branch; the admin panel screens were therefore not exercised here either. What ran
  on staging is not byte-for-byte the release branch: it carried the extra gate code. The temporary branch was
  deleted from GitHub afterwards, with the owner's approval.
- Merging it into `main` deploys production at once (push-to-deploy).
- When the review branch is merged later, `composer.lock` will conflict; take the review branch's file.

Interim measures that need no deployment, if the owner prefers to wait:

- Keep the number of panel accounts small and remove any that are unused.
- Do not give content-editing rights to anyone not fully trusted until the update is live.
- Watch Laravel Cloud's memory graph for production; a validation denial of service would show there first.

## 5. The Laravel Cloud command-line tool

- **What happened:** `laravel/cloud-cli` moved from 0.7.9 to 0.7.10. Version 0.7.9 was locked to a download
  address that no longer exists (the project's source moved), which stopped any fresh install with development
  packages. 0.7.10 points at the new address.
- **It was not replaced.** Packagist now marks the package as abandoned and names an npm package,
  `@laravel/cloud-cli`, as its successor. Nothing was installed from npm.
- **It is development only.** It is listed under `require-dev`. Production and staging builds run
  `composer install --no-dev`, so it is never installed there. The "Build" job on GitHub installs exactly that
  way and passes.
- **It does not affect deployments.** Laravel Cloud deploys when a branch is pushed. The tool is only used from
  the laptop to read status and logs. Every staging deployment today happened by push alone.
- **Audit exception:** `composer.json` now has `config.audit.ignore-abandoned` for this one package, with the
  reason written beside it, so that the audit can still fail on any other abandoned package. Security advisories
  for it are not ignored.
- **Decision for the owner:** move to the npm tool at some point, or keep 0.7.10. Moving adds an npm development
  dependency and needs approval. There is no urgency: the tool works.

## 6. New vulnerabilities and abandoned run-time packages

| Check | Result |
|---|---|
| `composer audit --locked --abandoned=fail` (laptop and GitHub) | No advisories. Passes. |
| Abandoned packages among production dependencies | None |
| Abandoned packages among development dependencies | `laravel/cloud-cli` only |
| `npm audit --package-lock-only` | 0 vulnerabilities (npm packages were not changed) |
| Gitleaks over every commit | No secrets |
| New packages' licences | All MIT |

The audit only knows advisories published up to the moment it ran.

## 7. GitHub Actions on Linux

Run on commit `d0fa7c8`, Ubuntu runner, PHP 8.5.13, PostgreSQL 18, with the ImageMagick extension enabled.

| Job | Result | Time |
|---|---|---|
| Security · secret scan | pass | 7 s |
| Security · dependency audit | pass | 20 s |
| Formatting · Pint | pass | 43 s |
| Static analysis · Larastan | pass | 19 s |
| Tests · Pest on PostgreSQL | pass: 996 passed, 0 failed, 0 skipped, 5,059 assertions | 5 min 38 s |
| Build · production packages and assets | pass | 21 s |

Before the update the same workflow failed in four jobs: the audit (40 advisories) and three jobs that could not
install packages. The first run after the update (`bb2e640`) passed all jobs with 994 tests; the run above adds the two picture tests.

### Picture processing with ImageMagick

The laptop has no ImageMagick, so until today that route had never been run anywhere.

- On the runner, the media library uses ImageMagick for every generated picture size, and the whole existing
  picture suite passed that way.
- Two tests were added (`tests/Feature/Quality/PictureCleaningTest.php`):
  - **ImageMagick only:** a picture over the pixel budget that carries a real GPS block, an XMP packet and an
    IPTC block goes through the ImageMagick shrink route and comes out with none of them, still readable, and
    no wider or taller than 2,560 pixels. This test is skipped where ImageMagick is absent.
  - **Either tool:** every generated web size of a stored picture is read back and contains no GPS data.
- My first version of both tests failed on the runner. The metadata checks passed; what was wrong was the tests'
  own expectations (I expected the result to fit a tiny test budget, when the routine always resizes to a
  2,560-pixel side; and the web sizes were not being generated inside the test). The tests were corrected; the
  application code was not changed.
- One thing the review may want to look at: the shrink route resizes to a 2,560-pixel side even if the picture
  is smaller than that, so with a pixel budget set below about 4.9 megapixels a picture would be enlarged. With
  the shipped budget of 12 megapixels this cannot happen.

**Not established:** whether the Laravel Cloud servers themselves have ImageMagick. That needs a command run on
the server, which was declined earlier and was not worked around.

## 8. Staging

Staging (`https://baseline-staging-mcnl1t.laravel.cloud`) deployed commit `bb2e640` by push at 10:51 UTC, and
each later commit after it. Checked with a script using the made-up staging accounts; 6 roles were tried.

| Area | What was checked | Result |
|---|---|---|
| Access | A page without the staging password is refused | pass |
| Public site | Home, rooms, sitemap and health pages | pass |
| Authentication | Staff panel sign-in for receptionist, housekeeping, maintenance, inspector, kitchen and manager accounts | pass |
| Authentication | Admin panel without sign-in redirects to sign-in; a worker is refused the admin user list | pass |
| Authentication | The administrator is sent to two-step sign-in set-up before any admin page | pass (this is the rule working) |
| Staff management, guest services (staff side) | All 12 staff panel pages for each role: tasks, shifts, attendance, leave, messages, inspections, kitchen, stock | pass, with one note below |
| Android API compatibility | Wrong password refused; sign-in returns a device token; `me`, `my-day`, `tasks`, `alerts`, `messages`, `messages/people`, `devices` answer; no token refused; sign-out; the token is dead afterwards | pass (12 of 12) |
| TV functionality | A request without a device token is refused; a new TV can start pairing | pass |

Note: `/staff/my-profile` answers "not found" for the kitchen and manager demo accounts. Staging has only four
demo employee records and those two accounts have none. Not confirmed against the code as intended behaviour.

### Not verified on staging

- **Every admin panel screen: bookings, invoices and quotations, payments, employees and rosters, the Email
  Centre, guest requests, Smart TV settings.** The admin panel requires two-step sign-in for every account, and
  none of the staging accounts has it set up. Enrolling one means holding an authenticator secret for that
  account; that was left for the owner (about five minutes: sign in as the staging administrator and scan the
  code). Until then, the evidence for these screens is the automated suite, which opens every admin list and
  many forms (`tests/Feature/ListScreensTest.php`, `PanelAccessTest.php` and the feature folders) and passes on
  the upgraded packages on both Windows and Linux.
- Making a booking, issuing an invoice, sending an email, a TV showing a guest's stay: nothing was created on
  staging beyond one staff device sign-in (signed out again) and one pending TV pairing request.
- Real phones and a real TV box against staging.
- Staging's mail is a simulated mailbox; no real email was sent or received.

## 9. Memory on Laravel Cloud

Both environments run one 512 MB instance. Figures are the fraction of that in use, from Laravel Cloud's own
metrics, in two-minute samples.

| Environment | Period | Samples | Average | Highest |
|---|---|---|---|---|
| Staging, old packages | 8 Dec, 07:00 to 10:51 UTC | 38 | 19% | 26% |
| Staging, upgraded packages | 8 Dec, 10:55 to 11:10 UTC | 8 | 29% | 30% |
| Production, old packages (for reference) | last 24 hours | 698 | 53% | 92% |

- Staging uses more after the upgrade in these samples, but the two periods are not alike: the later one
  includes the scripted crawl of every panel page, and staging sleeps after two minutes idle, so there are few
  samples. This is not a clean before-and-after measurement. It shows no sign of a problem and cannot rule out
  a modest increase.
- **Separate from the upgrade:** production already reaches 92% of its memory on the current code, with the
  scheduler and mail listener running. That leaves little room for any increase. Before the upgraded
  application is released, production memory should be watched for a day after deploying, and a larger instance
  considered. A larger instance is a paid change and needs approval.

## 10. Rolling production back

Not rehearsed; this is the plan and the reasons it should work.

- **Code:** production deploys from `main`. Reverting the merge commit on `main` and pushing redeploys the
  previous code and the previous `composer.lock`. Laravel Cloud builds each release fresh from the lock file, so
  the old package versions come back exactly. Laravel Cloud also lists earlier deployments, which can be
  redeployed from its dashboard.
- **Database, for the dependency update alone:** it contains no migration. Nothing to undo.
- **Database, for the whole review branch:** it adds one migration over `main`, which creates one new table
  (`mail_held_messages`). The old code never reads that table, so the old code runs correctly with it in place.
  It does not need to be rolled back, and should not be, since rolling back would delete whatever it held.
- **Sessions and caches:** package updates can change how cached views, routes and compiled files look. They
  are rebuilt on every deployment, in both directions. Signed-in staff may be asked to sign in again.
- **Published Filament assets:** they are files in the repository, so they roll back with the code.
- **Backups:** production's database is on a Neon cluster that reports point-in-time recovery as supported. It
  was not confirmed that a recovery window is configured, and no restore was tried.

What would make a rollback harder later: any future migration that changes or removes existing columns. The
review branch has none today.

## 11. What remains open

- Admin screens on staging (section 8).
- Whether Laravel Cloud has ImageMagick (section 7).
- A clean memory comparison (section 9), and production's existing 92% peak.
- Whether each "potentially exploitable" advisory is in fact exploitable; none was reproduced.
- The owner's decision on releasing the update separately (section 4) and on the command-line tool (section 5).
- The baselines of existing static-analysis, lint and compiler findings are technical debt, listed in
  `docs/QUALITY_ASSURANCE.md` section 7. The upgrade neither added to them nor reduced them.

## 12. Commits

| Commit | What |
|---|---|
| `bb2e640` | The package update, refreshed Filament assets, the audit exception |
| `5d19c87`, `d0fa7c8` | The two picture tests, then their correction |
| (this report) | `docs/DEPENDENCY_UPGRADE_REPORT.md` and the updated `docs/QUALITY_ASSURANCE.md` |
