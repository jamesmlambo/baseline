<?php

declare(strict_types=1);

namespace App\Services\Notifications\AppPush;

use App\Models\StaffDevice;

/**
 * MP-04: push to the staff phone app (Android and iOS, e.g. through Firebase Cloud Messaging). Only the log
 * driver exists until a live provider is approved (no live integrations); see PENDING_DECISIONS.
 */
interface AppPushSender
{
    /**
     * Whether pushes really leave the server. The log driver returns false.
     */
    public function isLive(): bool;

    /**
     * @param  array<string, string>  $data  small key/value hints for the app (alert kind, link); no guest details
     * @return bool false when the provider says the device's push token is no longer valid
     *
     * @throws \RuntimeException when the provider could not be reached or refused the push for another reason
     */
    public function send(StaffDevice $device, string $title, string $body, array $data = []): bool;
}
