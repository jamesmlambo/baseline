<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\PushSubscription;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * NOTIF-02: every minute, the same alert rules as the sounds on open pages (StaffAlerts), sent as a push to
 * staff who switched on alerts on a phone or computer. Someone with the app open right now hears the sound
 * there instead, so they get no push. The first run for a person only remembers what is waiting.
 */
final class PushAlerts
{
    /** A page that checked for alerts this recently counts as open. */
    public const OPEN_SECONDS = 45;

    /** At most this many pushes per person per run; the rest are summed up in the last one. */
    private const MAX_PER_RUN = 3;

    public function __construct(
        private readonly StaffAlerts $alerts,
        private readonly PushNotifier $push,
    ) {}

    public static function markPageOpen(User $user): void
    {
        Cache::put(self::openKey($user), now()->getTimestamp(), self::OPEN_SECONDS);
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

        $sent = 0;
        $userIds = PushSubscription::query()->distinct()->pluck('user_id');

        foreach (User::query()->whereKey($userIds)->where('is_active', true)->get() as $user) {
            $sent += $this->runFor($user);
        }

        return $sent;
    }

    private function runFor(User $user): int
    {
        $key = "staff-alerts:push:{$user->id}";
        $before = Cache::get($key);
        $now = $this->alerts->snapshot($user);
        Cache::put($key, $now, now()->addDay());

        if (! is_array($before) || self::hasOpenPage($user)) {
            return 0;
        }

        $panel = $user->canAccessPanel(Filament::getPanel('admin')) ? 'admin' : 'staff';
        $new = $this->alerts->newAlerts($before, $now, $user, $panel);
        $sent = 0;

        foreach (array_slice($new, 0, self::MAX_PER_RUN) as $alert) {
            try {
                $this->push->send($user, $alert['title'], $alert['body'], $alert['url'] ?? url('/app'), ['urgent' => $alert['urgent'], 'tag' => $alert['kind']]);
                $sent++;
            } catch (Throwable $exception) {
                Log::warning("Push alert to user #{$user->id} not delivered: {$exception->getMessage()}");

                break;
            }
        }

        return $sent;
    }

    private static function openKey(User $user): string
    {
        return "staff-alerts:open:{$user->id}";
    }
}
