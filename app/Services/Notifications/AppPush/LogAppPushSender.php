<?php

declare(strict_types=1);

namespace App\Services\Notifications\AppPush;

use App\Models\StaffDevice;
use Illuminate\Support\Facades\Log;

/**
 * MP-04: writes app pushes to the log instead of sending them (the default until a provider is approved).
 */
final class LogAppPushSender implements AppPushSender
{
    public function isLive(): bool
    {
        return false;
    }

    public function send(StaffDevice $device, string $title, string $body, array $data = []): bool
    {
        Log::info("[App push NOT SENT — log driver] to staff device #{$device->id} ({$device->platform->value}): {$title} — {$body}");

        return true;
    }
}
