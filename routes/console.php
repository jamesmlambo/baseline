<?php

declare(strict_types=1);

use App\Actions\Bookings\ReleaseExpiredHolds;
use App\Actions\Housekeeping\GenerateDeepCleans;
use App\Actions\Housekeeping\RunMaintenanceSchedules;
use App\Actions\Messaging\RunMessageAutomations;
use App\Actions\Portal\EscalateGuestRequests;
use App\Models\ApiIdempotencyKey;
use App\Models\Mailbox;
use App\Models\StaffSyncRemoval;
use App\Services\Channels\ChannelSync;
use App\Services\Housekeeping\RoomInspections;
use App\Services\MailCentre\MailboxSync;
use App\Services\MailCentre\MailListener;
use App\Services\Notifications\PushAlerts;
use App\Services\Operations\MemoryWatch;
use App\Services\Operations\ProductionReadiness;
use App\Services\Privacy\RetentionReview;
use App\Services\Reports\DailyReports;
use App\Services\Staff\Attendance\AttendanceCalculator;
use App\Services\Workforce\DutyScheduler;
use App\Services\Workforce\WorkActivities;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Sleep;
use Minishlink\WebPush\VAPID;

/*
 * OPS-MEM: runs a scheduled command inside the scheduler's own process. Schedule::command() starts a second copy
 * of the whole application for every task (about 65 MB each on top of the scheduler's own 65 MB), every minute,
 * which is what filled the 512 MB server. The task name stays the command name, so overlap and one-server locks
 * work as before. Backups keep their own process: they are rare and are better kept apart.
 */
$inProcess = fn (string $command): CallbackEvent => Schedule::call(
    fn (MemoryWatch $watch): mixed => $watch->measure($command, fn (): int => Artisan::call($command)),
)->name($command);

Artisan::command('bookings:release-expired-holds', function (ReleaseExpiredHolds $action): void {
    $count = $action->handle();
    $this->info("Released {$count} expired hold(s).");
})->purpose('Expire booking holds past their expiry time and free their rooms (BOOK-04)');

Artisan::command('messages:run-automations', function (RunMessageAutomations $action): void {
    foreach ($action->handle() as $type => $count) {
        $this->line(str_pad($type, 24).$count);
    }
})->purpose('Send time-based guest messages: hold reminders, pre-arrival, departure day, follow-ups (MSG-03)');

Artisan::command('portal:escalate', function (EscalateGuestRequests $action): void {
    $counts = $action->handle();
    $this->info("Escalated to managers: {$counts['managers']}, to owner: {$counts['owner']}.");
})->purpose('Escalate unanswered guest requests and messages (GST-08)');

// NOTIF-02: alerts to staff phones and computers while the app is closed.
Artisan::command('alerts:push', function (PushAlerts $alerts): void {
    $this->info($alerts->run().' push alert(s) sent.');
})->purpose('Send new staff alerts as web push to devices with alerts switched on');

$inProcess('alerts:push')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

// NOTIF-02: makes the VAPID key pair once and writes it to .env (never committed). Only the public key is shown.
Artisan::command('push:keys {--force : Replace keys that are already set (every device must switch alerts on again)}', function (): int {
    $path = base_path('.env');
    $env = is_file($path) ? (string) file_get_contents($path) : '';

    if (preg_match('/^VAPID_PUBLIC_KEY=.+$/m', $env) === 1 && ! $this->option('force')) {
        $this->warn('Push keys are already set. Use --force to replace them.');

        return 1;
    }

    $keys = VAPID::createVapidKeys();
    $env = (string) preg_replace('/^VAPID_(PUBLIC|PRIVATE)_KEY=.*\R?/m', '', $env);
    file_put_contents($path, rtrim($env)."\n\nVAPID_PUBLIC_KEY={$keys['publicKey']}\nVAPID_PRIVATE_KEY={$keys['privateKey']}\n");
    $this->info('Push keys written to .env. Public key: '.$keys['publicKey']);

    return 0;
})->purpose('Create the web push (VAPID) keys and write them to .env');

$inProcess('portal:escalate')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

$inProcess('bookings:release-expired-holds')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

$inProcess('messages:run-automations')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('housekeeping:deep-cleans', function (GenerateDeepCleans $action): void {
    $this->info("Created {$action->handle()} Monday deep-clean task(s).");
})->purpose('Create the Monday deep-clean task for every active room (HK-04)');

Artisan::command('maintenance:run-schedules', function (RunMaintenanceSchedules $action): void {
    $this->info("Created {$action->handle()} preventive maintenance task(s).");
})->purpose('Create tasks for preventive maintenance that is due (HK-08)');

Artisan::command('rooms:warn-unfixed', function (RoomInspections $inspections): void {
    $this->info("Warned about {$inspections->warnAboutUnfixed()} room problem(s) not fixed in time.");
})->purpose('Warn the owner and managers about room inspection problems not fixed in time (RIC-07)');

Artisan::command('attendance:derive {--date= : Work date (YYYY-MM-DD); default yesterday and today}', function (AttendanceCalculator $calculator): void {
    $dates = $this->option('date')
        ? [CarbonImmutable::parse((string) $this->option('date'), 'Africa/Johannesburg')]
        : [CarbonImmutable::yesterday('Africa/Johannesburg'), CarbonImmutable::today('Africa/Johannesburg')];

    foreach ($dates as $date) {
        $this->line($date->toDateString().': '.$calculator->deriveDate($date).' day(s) updated');
    }
})->purpose('Work out attendance from rosters and punches (ATT-03)');

// PRIV-05 backups: database every 4 hours (RPO 4 h), database + uploads nightly, then clean-up and a health check.
Schedule::command('backup:run --only-db')->cron('0 */4 * * *')->timezone('Africa/Johannesburg')->withoutOverlapping()->onOneServer();
Schedule::command('backup:run')->dailyAt('01:30')->timezone('Africa/Johannesburg')->withoutOverlapping()->onOneServer();
Schedule::command('backup:clean')->dailyAt('03:00')->timezone('Africa/Johannesburg')->onOneServer();
Schedule::command('backup:monitor')->dailyAt('07:00')->timezone('Africa/Johannesburg')->onOneServer();

// MP-05: staff app retry answers (48 h) and sync tombstones (30 days).
Schedule::command('model:prune', ['--model' => [ApiIdempotencyKey::class, StaffSyncRemoval::class]])->dailyAt('03:30')->timezone('Africa/Johannesburg')->onOneServer();

Artisan::command('app:production-check', function (ProductionReadiness $readiness): int {
    $results = $readiness->check();

    $this->table(['', 'Check', 'Result'], array_map(fn (array $row): array => [
        match ($row['status']) {
            'ok' => 'OK',
            'warn' => 'CHECK',
            default => 'FAIL',
        },
        $row['area'],
        $row['message'],
    ], $results));

    $failures = count(array_filter($results, fn (array $row): bool => $row['status'] === 'fail'));
    $failures > 0 ? $this->error("{$failures} item(s) block go-live. See docs/PRODUCTION_CHECKLIST.md.") : $this->info('No blocking items.');

    return $failures > 0 ? 1 : 0;
})->purpose('List what still blocks going live: demo data and accounts, fake drivers, pending decisions, backups');

Artisan::command('privacy:retention {--apply : Apply the rules (only works when retention.enforcement_enabled is yes)}', function (RetentionReview $retention): void {
    $this->table(['Data', 'Keep (months)', 'Would be affected', 'Action'], collect($retention->review())->map(fn (array $rule, string $name): array => [
        $name, $rule['months'] ?? 'keep (not decided)', $rule['affected'], $rule['action'],
    ])->values()->all());

    if (! $this->option('apply')) {
        $this->info('Review only. Nothing was changed.');

        return;
    }

    if (! RetentionReview::enforcementEnabled()) {
        $this->warn('Retention enforcement is switched off (PEND-11). Nothing was changed.');

        return;
    }

    $this->info('Applied: '.json_encode($retention->enforce()));
})->purpose('Show (and, once approved, apply) data retention rules (PRIV-03)');

// Runs daily but changes nothing until the client approves the periods (PEND-11).
Schedule::call(fn () => app(RetentionReview::class)->enforce())
    ->name('privacy:retention-enforce')
    ->dailyAt('02:30')
    ->timezone('Africa/Johannesburg')
    ->onOneServer();

Artisan::command('channels:sync', function (ChannelSync $sync): void {
    $this->info("Checked {$sync->syncAll()} enabled channel(s). See Channels for each run's result.");
})->purpose('Sync enabled channels and record each attempt (CHN-01/04)');

// Scheduled reconciliation (CHN-04). With no channel manager connected each run is logged as "not connected".
$inProcess('channels:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('reports:daily', function (DailyReports $reports): void {
    $report = $reports->run();
    $retried = $reports->retryFailed();
    $this->info(($report ? "Daily report for {$report->report_date->toDateString()} sent." : 'No report due.')." Retried {$retried} failed delivery(ies).");
})->purpose('Generate and deliver the daily owner report after the configured time, and retry failed deliveries (REP-03)');

// Checked every minute so a missed 17:00 run catches up; it generates and sends once per day.
$inProcess('reports:daily')
    ->everyMinute()
    ->withoutOverlapping()
    ->onOneServer();

$inProcess('attendance:derive')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

$inProcess('housekeeping:deep-cleans')
    ->mondays()
    ->at('06:00')
    ->timezone('Africa/Johannesburg')
    ->withoutOverlapping()
    ->onOneServer();

$inProcess('maintenance:run-schedules')
    ->dailyAt('06:05')
    ->timezone('Africa/Johannesburg')
    ->withoutOverlapping()
    ->onOneServer();

$inProcess('rooms:warn-unfixed')
    ->dailyAt('08:00')
    ->timezone('Africa/Johannesburg')
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('workforce:generate-duties {--date= : Date (YYYY-MM-DD); default today}', function (DutyScheduler $scheduler): void {
    $date = CarbonImmutable::parse((string) ($this->option('date') ?: 'today'), 'Africa/Johannesburg');
    $this->info('Created '.count($scheduler->generateFor($date))." duty task(s) for {$date->toDateString()}.");
})->purpose('Turn recurring duties into the day\'s tasks (WFM-11); safe to run more than once');

$inProcess('workforce:generate-duties')
    ->dailyAt('05:00')
    ->timezone('Africa/Johannesburg')
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('workforce:flag-long-activities', function (WorkActivities $activities): void {
    $this->info("Flagged {$activities->flagLongRunning()} long-running activit(ies) for review.");
})->purpose('Tell managers about What I Am Doing activities left running too long (WFM-15)');

$inProcess('workforce:flag-long-activities')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();

Artisan::command('mail:sync {--mailbox= : Only this mailbox (ID)}', function (MailboxSync $sync): void {
    $mailboxes = $this->option('mailbox') !== null
        ? Mailbox::query()->whereKey((int) $this->option('mailbox'))->where('is_active', true)->get()->all()
        : $sync->due();

    foreach ($mailboxes as $mailbox) {
        $run = $sync->run($mailbox, MailboxSync::TRIGGER_SCHEDULE);
        $this->line("{$mailbox->address}: {$run->status}, {$run->new_messages} new".($run->error !== null ? " ({$run->error})" : ''));
    }
})->purpose('Bring new email into the Email Centre (MAIL-01)');

Artisan::command('mail:listen {--mailbox= : The mailbox (ID); needed when more than one is switched on} {--max-time=0 : Stop after this many seconds (0 = keep running)}', function (MailListener $listener): int {
    $stopAt = (int) $this->option('max-time') > 0 ? now()->addSeconds((int) $this->option('max-time')) : null;
    $stop = false;

    if (extension_loaded('pcntl')) {
        pcntl_async_signals(true);
        pcntl_signal(SIGTERM, function () use (&$stop): void {
            $stop = true;
        });
        pcntl_signal(SIGINT, function () use (&$stop): void {
            $stop = true;
        });
    }

    // OPS-MEM: if the listener ever grows too big it stops cleanly and is started fresh by the server.
    $watch = app(MemoryWatch::class);
    $shouldStop = fn (): bool => $stop || ($stopAt !== null && now()->greaterThanOrEqualTo($stopAt)) || $watch->longRunningShouldRecycle('mail:listen');
    $find = fn () => Mailbox::query()->where('is_active', true)
        ->when($this->option('mailbox') !== null, fn ($query) => $query->whereKey((int) $this->option('mailbox')))
        ->get();

    // As a Cloud background process it may start before any mailbox is set up: wait for one instead of exiting.
    $waiting = false;

    while (($active = $find())->isEmpty()) {
        if ($shouldStop()) {
            return 0;
        }

        if (! $waiting) {
            $this->line('No switched-on mailbox yet; checking again every minute.');
            $waiting = true;
        }

        Sleep::for(60)->seconds();
    }

    if ($active->count() > 1) {
        $this->error('More than one mailbox is switched on: run one mail:listen per mailbox with --mailbox=ID.');

        return 1;
    }

    $mailbox = $active->first();

    $this->info("Listening for new email in {$mailbox->address} (Ctrl+C to stop).");
    $listener->listen($mailbox, $shouldStop, fn (string $line) => $this->line(now('Africa/Johannesburg')->format('H:i:s').' '.$line));

    return 0;
})->purpose('Deliver new email to the Email Centre the moment it arrives (MAIL-05, IMAP IDLE)');

$inProcess('mail:sync')
    ->everyTwoMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();
