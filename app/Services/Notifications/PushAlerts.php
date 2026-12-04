<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\PushSubscription;
use App\Models\User;
use App\Services\Notifications\AppPush\StaffAppPushNotifier;
use Filament\Facades\Filament;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * NOTIF-02: right after anything an alert could be about is saved (and every minute as a backup), the same
 * alert rules as the sounds on open pages (StaffAlerts), sent as a push to
 * staff who switched on alerts on a phone or computer. A page on screen hears the sound and marks what it
 * alerted as seen, so only what was not seen on screen is pushed (an app in the background does not count).
 * The first run for a person only remembers what is waiting.
 */
final class PushAlerts
{
    /** A page on screen checks every 15 seconds; one that checked this recently counts as being looked at. */
    public const ON_SCREEN_SECONDS = 25;

    /** At most this many pushes per person per run; the rest are summed up in the last one. */
    private const MAX_PER_RUN = 3;

    public function __construct(
        private readonly StaffAlerts $alerts,
        private readonly PushNotifier $push,
    ) {}

    /**
     * A page on screen alerted this person about everything in the snapshot.
     *
     * @param  array<string, list<string>>  $snapshot
     */
    public static function sawOnScreen(User $user, array $snapshot): void
    {
        Cache::put(self::openKey($user), now()->getTimestamp(), self::ON_SCREEN_SECONDS);
        Cache::put(self::snapshotKey($user), $snapshot, now()->addDays(30));
    }

    /**
     * Something an alert could be about was saved (a task, a guest request, a message …). The check runs once,
     * after the response has gone out, so a push leaves within seconds and does not wait for the scheduler.
     */
    public static function somethingChanged(): void
    {
        $app = app();

        if ($app->bound('push-alerts.after-response')) {
            return;
        }

        $app->instance('push-alerts.after-response', true);
        $app->terminating(function () use ($app): void {
            $app->forgetInstance('push-alerts.after-response');

            try {
                $app->make(self::class)->run();
            } catch (Throwable $exception) {
                Log::warning('Push alerts after a change failed: '.$exception->getMessage());
            }
        });
    }

    /**
     * Start from what is waiting now, so a newly switched-on device only gets what comes next.
     */
    public function remember(User $user): void
    {
        Cache::add(self::snapshotKey($user), $this->alerts->snapshot($user), now()->addDays(30));
    }

    public static function hasOpenPage(User $user): bool
    {
        return Cache::has(self::openKey($user));
    }

    /**
     * @return int the number of pushes sent
     */
    public function run(): int
    {
        if (! $this->push->isLive()) {
            return 0;
        }

        // One run at a time (a change and the minute job can meet), so nobody gets the same push twice.
        try {
            return Cache::lock('push-alerts:run', 60)->block(15, function (): int {
                $sent = 0;
                // Browser push subscriptions and staff phone apps with push switched on (MP-04).
                $userIds = PushSubscription::query()->distinct()->pluck('user_id')->merge(StaffAppPushNotifier::userIds())->unique();

                foreach (User::query()->whereKey($userIds)->where('is_active', true)->get() as $user) {
                    $sent += $this->runFor($user);
                }

                return $sent;
            });
        } catch (LockTimeoutException) {
            return 0;
        }
    }

    private function runFor(User $user): int
    {
        // The page on screen plays the sound and keeps the snapshot up to date itself.
        if (self::hasOpenPage($user)) {
            $before = Cache::get(self::snapshotKey($user));

            if (is_array($before) && $this->alerts->newAlerts($before, $this->alerts->snapshot($user), $user, 'staff') !== []) {
                self::note($user, 'Not sent to the phone: the app was open on a screen, so it sounded there.');
            }

            return 0;
        }

        $before = Cache::get(self::snapshotKey($user));
        $now = $this->alerts->snapshot($user);
        Cache::put(self::snapshotKey($user), $now, now()->addDays(30));

        if (! is_array($before)) {
            return 0;
        }

        $panel = $user->canAccessPanel(Filament::getPanel('admin')) ? 'admin' : 'staff';
        $new = $this->alerts->newAlerts($before, $now, $user, $panel);
        $sent = 0;

        foreach (array_slice($new, 0, self::MAX_PER_RUN) as $alert) {
            try {
                $this->push->send($user, $alert['title'], $alert['body'], $alert['url'] ?? url('/app'), ['urgent' => $alert['urgent'], 'tag' => $alert['kind']]);
                Log::info("Push alert sent to user #{$user->id}: {$alert['kind']}");
                self::note($user, 'Sent: '.$alert['title']);
                $sent++;
            } catch (Throwable $exception) {
                Log::warning("Push alert to user #{$user->id} not delivered: {$exception->getMessage()}");
                self::note($user, 'Not delivered: '.mb_substr($exception->getMessage(), 0, 200));

                break;
            }
        }

        return $sent;
    }

    /**
     * The last thing the alert check did for this person, shown in the speaker panel.
     *
     * @return array{at: string, text: string}|null
     */
    public static function lastNote(User $user): ?array
    {
        $note = Cache::get("staff-alerts:note:{$user->id}");

        return is_array($note) ? $note : null;
    }

    private static function note(User $user, string $text): void
    {
        Cache::put("staff-alerts:note:{$user->id}", ['at' => now()->toIso8601String(), 'text' => $text], now()->addDays(7));
    }

    private static function openKey(User $user): string
    {
        return "staff-alerts:open:{$user->id}";
    }

    private static function snapshotKey(User $user): string
    {
        return "staff-alerts:push:{$user->id}";
    }
}
