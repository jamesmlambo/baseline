<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\StaffDevice;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Cache;

/**
 * NOTIF-01, MP-02: the same staff alerts as the web alert centre, for an app that asks now and then. Each device
 * keeps its own last snapshot, so a phone and a tablet each hear an alert once. The first check only remembers
 * what is there (nothing old sounds).
 */
final class DeviceAlerts
{
    public function __construct(private readonly StaffAlerts $alerts) {}

    /**
     * @return array{alerts: list<array{kind: string, sound: string, title: string, body: string, url: string|null, urgent: bool}>, waiting: array<string, int>, guests_waiting: bool}
     */
    public function check(StaffDevice $device): array
    {
        $user = $device->user;
        $key = "staff-device-alerts:{$device->id}";

        return Cache::lock("{$key}:lock", 10)->block(5, function () use ($user, $key): array {
            $before = Cache::get($key);
            $now = $this->alerts->snapshot($user);
            Cache::put($key, $now, now()->addDays(30));

            $panel = $user->canAccessPanel(Filament::getPanel('admin')) ? 'admin' : 'staff';

            return [
                'alerts' => is_array($before) ? $this->alerts->newAlerts($before, $now, $user, $panel) : [],
                'waiting' => array_map('count', $now),
                'guests_waiting' => $this->alerts->guestsWaiting($now),
            ];
        });
    }
}
