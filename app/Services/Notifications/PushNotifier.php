<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\User;

/**
 * Web push to staff browsers (REP-03, DEC-10, NOTIF-02). The live driver (`WebPushNotifier`) is used once
 * VAPID keys are set (`php artisan push:keys`); without keys pushes go to the log.
 */
interface PushNotifier
{
    /**
     * Whether pushes really leave the server. The log driver returns false.
     */
    public function isLive(): bool;

    /**
     * @param  array{urgent?: bool, tag?: string}  $options
     *
     * @throws \RuntimeException when no device of the user accepted the push
     */
    public function send(User $user, string $title, string $body, string $url, array $options = []): void;
}
