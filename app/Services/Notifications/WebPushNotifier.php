<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Models\PushSubscription;
use App\Models\User;
use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use RuntimeException;

/**
 * NOTIF-02: sends an encrypted push to every phone or computer where the user switched on alerts. The push
 * services (Google, Apple, Mozilla) only carry the encrypted message. A device that switched alerts off or
 * uninstalled the app is forgotten.
 */
final class WebPushNotifier implements PushNotifier
{
    public function __construct(
        private readonly string $publicKey,
        private readonly string $privateKey,
        private readonly string $subject,
    ) {}

    public function isLive(): bool
    {
        return true;
    }

    public function send(User $user, string $title, string $body, string $url, array $options = []): void
    {
        $devices = PushSubscription::query()->where('user_id', $user->id)->get();

        if ($devices->isEmpty()) {
            throw new RuntimeException('No phone or computer has alerts switched on for this person.');
        }

        $urgent = (bool) ($options['urgent'] ?? false);
        $webPush = new WebPush(
            ['VAPID' => ['subject' => $this->subject, 'publicKey' => $this->publicKey, 'privateKey' => $this->privateKey]],
            ['TTL' => $urgent ? 3600 : 900, 'urgency' => $urgent ? 'high' : 'normal'],
        );
        $payload = (string) json_encode([
            'title' => mb_substr($title, 0, 120),
            'body' => mb_substr($body, 0, 240),
            'url' => $url,
            'tag' => $options['tag'] ?? null,
            'urgent' => $urgent,
        ], JSON_THROW_ON_ERROR);

        foreach ($devices as $device) {
            $webPush->queueNotification(Subscription::create([
                'endpoint' => $device->endpoint,
                'publicKey' => $device->public_key,
                'authToken' => $device->auth_token,
                'contentEncoding' => ContentEncoding::aes128gcm,
            ]), $payload);
        }

        $byEndpoint = $devices->keyBy('endpoint_hash');
        $delivered = 0;
        $problems = [];

        foreach ($webPush->flush() as $report) {
            $device = $byEndpoint->get(PushSubscription::hashEndpoint($report->getEndpoint()));

            if ($report->isSuccess()) {
                $delivered++;
                $device?->forceFill(['last_sent_at' => now(), 'last_alert' => mb_substr($title, 0, 160)])->save();
            } elseif ($report->isSubscriptionExpired()) {
                $device?->delete();
            } else {
                $problems[] = mb_substr($report->getReason(), 0, 200);
                $device?->forceFill(['last_error' => mb_substr($report->getReason(), 0, 255), 'last_error_at' => now()])->save();
            }
        }

        if ($delivered === 0) {
            throw new RuntimeException('The push was not delivered: '.($problems === [] ? 'every device had switched alerts off.' : implode('; ', $problems)));
        }
    }
}
