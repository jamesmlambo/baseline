# Backups and restore (PRIV-05, acceptance criterion 9)

Package: `spatie/laravel-backup` (v10). Config: `config/backup.php`. Targets (PEND-13): **RPO 4 hours** for the database, **RTO 8 hours**, a daily off-site copy.

## What is backed up

| What | When | How |
|---|---|---|
| Database (`pgsql`) | Every 4 hours (`backup:run --only-db`) | `pg_dump`, inside an encrypted zip |
| Database + uploaded files (`storage/app/private`, `storage/app/public`) | Nightly 01:30 | Same zip |
| Clean-up of old backups | Daily 03:00 | `backup:clean` (default strategy; oldest removed above 5 GB) |
| Health check | Daily 07:00 | `backup:monitor` — warns by email if the newest backup is over a day old or storage is too big |

The code is **not** in the backup: it lives in git. `.env` is **not** in the backup either — keep a copy of it (especially `APP_KEY` and `BACKUP_ARCHIVE_PASSWORD`) in a password manager. **Without `APP_KEY`, encrypted guest/staff fields can't be read; without `BACKUP_ARCHIVE_PASSWORD`, the backup can't be opened.**

## Settings (`.env`)

```
BACKUP_NAME=baseline-lodge
BACKUP_DISKS=backups,s3            # production: always add an off-site disk
BACKUP_ARCHIVE_PASSWORD=...         # AES-256 encryption of every zip
BACKUP_NOTIFY_EMAIL=owner@...       # failures and health warnings
DB_DUMP_BINARY_PATH=                # folder with pg_dump/psql if not on the PATH
```

`backups` is a local disk (`storage/app/backups`, never served). The off-site disk (e.g. an S3 bucket in another region, or the hosting provider's object storage) is added in `config/filesystems.php` when hosting is chosen; it needs the AWS/S3 Flysystem adapter package at that point.

## Restore test (do this monthly and after any server change)

```
php artisan backup:run --only-db
php artisan backup:restore-test
```

`backup:restore-test` unzips the newest backup with the archive password, loads the dump into a **separate scratch database** (`<DB_DATABASE>_restore_test`), compares every table's row count with the live database, then drops the scratch database. It refuses any name that doesn't end in `_restore_test`, so it can't touch a real database. `--keep` leaves the scratch database for inspection.

### Results log

| Date | Backup | Result | By |
|---|---|---|---|
| 21 Nov 2026 | `2026-11-21` database backup (local dev, PostgreSQL 18) | **Passed** — 90 tables restored, all row counts identical; scratch database removed | Development (Claude Code) |

## Full restore after a disaster

1. Provision the server (README "Production"), deploy the code from git, restore `.env` from the password manager.
2. Copy the newest zip from the off-site disk to the server.
3. Unzip it with the archive password (any AES-capable unzip tool, e.g. 7-Zip: `7z x backup.zip`). Inside: `db-dumps/postgresql-<database>.sql` and the `private/` and `public/` upload folders.
4. Create an empty database and load the dump:
   `createdb -U <user> <database>` then `psql -v ON_ERROR_STOP=1 -U <user> -d <database> -f db-dumps/postgresql-<database>.sql`
5. Copy the upload folders back to `storage/app/private` and `storage/app/public`; run `php artisan storage:link`.
6. `php artisan migrate --force` (applies anything newer than the backup), `php artisan optimize`, start the queue worker and scheduler.
7. Check: sign in to `/admin`, open today's bookings, open a guest's PDF invoice, run `php artisan app:production-check`.
8. Write the restore in the results log above.

Expected time from a backup on hand: well under the 8-hour RTO; most of it is provisioning.

## On Laravel Cloud, as found on 8 December 2026

- The production database is on the Neon cluster named `baseline-staging`, in its own schema (`production`). Point-in-time recovery is on, with **one day** of history. Anything noticed later than that cannot be recovered this way. Longer history is a plan setting and may cost money: owner's decision (PEND).
- The scheduler is on, and the backup name, disks and archive password are set on production. Whether the scheduled `backup:run` completes on the Cloud image (it needs `pg_dump`) has **not** been confirmed. Confirm from the 07:00 health email or by looking in the backup bucket.
- No restore drill has been run on Cloud. A drill restores into a **separate** database, which is a new resource and needs approval first.

## Rolling back a release

A code rollback never restores data. Use it only for a demonstrated serious regression, with the owner's approval.

**The release live now:** `8c45ef4` on `main` (PHP packages updated, 8 December 2026). **The one before:** `08e2cc1`.
The release changed 35 files: `composer.lock` and the published Filament assets. It has **no migration**, so the database is the same shape before and after and nothing needs undoing there.

1. Confirm what is live: `php vendor/bin/cloud deployment:list production --json -n` (the newest successful row should say `8c45ef4`).
2. On a clean checkout of `main`: `git revert 8c45ef4` and push. The result has exactly the files of `08e2cc1`. Do not force-push or reset `main`.
3. Cloud deploys the push by itself. Watch it: `php vendor/bin/cloud deploy:monitor -n`. The deploy command runs `migrate --force` (nothing to run) and the site set-up seeder (safe to repeat).
4. Check: `/up` answers 200, sign in to `/admin`, open today's bookings and one invoice PDF, and look at the application log for errors.
5. Anyone with a panel page open across the deployment must reload it (the page script and the server must match).
6. Going back brings back the 40 published advisories (`DEPENDENCY_UPGRADE_REPORT.md`). Treat it as temporary and plan the forward fix.

**If data is wrong,** that is a separate matter from the code. Restore the database to a point in time into a **new, separate** database (Neon point-in-time recovery, within its one day), compare, and copy across only what is needed. Never restore over production: that would discard every booking and payment made since.

**Review branch releases** (`review/code-review-fixes`) add migrations. Before any such release, write its own rollback note here listing each migration and whether it can be reversed.
