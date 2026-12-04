<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\User;
use RuntimeException;
use Throwable;

/**
 * NOTIF-02, MP-04: one staff alert to every way a person can get it: browser push and the phone app. It counts as
 * delivered when any live channel took it; channels still on their log driver are skipped. With nothing live, every channel just logs it.
 */
final class CombinedPushNotifier implements PushNotifier
{
    /**
     * @param  list<PushNotifier>  $channels
     */
    public function __construct(private readonly array $channels) {}

    public function isLive(): bool
    {
        foreach ($this->channels as $channel) {
            if ($channel->isLive()) {
                return true;
            }
        }

        return false;
    }

    public function send(User $user, string $title, string $body, string $url, array $options = []): void
    {
        if (! $this->isLive()) {
            $this->logOnly($user, $title, $body, $url, $options);

            return;
        }

        $delivered = false;
        $problems = [];

        foreach ($this->channels as $channel) {
            if (! $channel->isLive()) {
                continue;
            }

            try {
                $channel->send($user, $title, $body, $url, $options);
                $delivered = true;
            } catch (Throwable $exception) {
                $problems[] = $exception->getMessage();
            }
        }

        if (! $delivered) {
            throw new RuntimeException($problems === [] ? 'No push channel is live.' : implode(' ', $problems));
        }
    }

    /**
     * Nothing is live yet: every channel's log driver notes the alert, as the browser log driver always did. A channel
     * with nobody to send to is not a problem here.
     *
     * @param  array<string, mixed>  $options
     */
    private function logOnly(User $user, string $title, string $body, string $url, array $options): void
    {
        foreach ($this->channels as $channel) {
            try {
                $channel->send($user, $title, $body, $url, $options);
            } catch (Throwable) {
            }
        }
    }
}
