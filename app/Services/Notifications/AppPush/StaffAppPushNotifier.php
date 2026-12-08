<?php

declare(strict_types=1);

namespace App\Services\Notifications\AppPush;

use App\Models\StaffDevice;
use App\Models\User;
use App\Services\Notifications\PushNotifier;
use RuntimeException;
use Throwable;

/**
 * MP-04: sends a staff alert to every signed-in phone app of a person that has push switched on. A token the
 * provider rejects is forgotten, so the app registers a new one next time it starts.
 */
final class StaffAppPushNotifier implements PushNotifier
{
    public function __construct(private readonly AppPushSender $sender) {}

    public function isLive(): bool
    {
        return $this->sender->isLive();
    }

    public function send(User $user, string $title, string $body, string $url, array $options = []): void
    {
        $devices = self::devicesFor($user->id);

        if ($devices === []) {
            throw new RuntimeException('No staff app on a phone has push switched on for this person.');
        }

        $delivered = 0;
        $problems = [];
        $data = array_filter(['kind' => $options['tag'] ?? null, 'url' => $url, 'urgent' => ($options['urgent'] ?? false) ? '1' : '0'], fn (?string $value): bool => $value !== null);

        foreach ($devices as $device) {
            try {
                if ($this->sender->send($device, $title, $body, $data)) {
                    $delivered++;
                } else {
                    $device->forceFill(['push_token' => null])->save();
                    $problems[] = "{$device->name}: push token no longer valid";
                }
            } catch (Throwable $exception) {
                $problems[] = "{$device->name}: {$exception->getMessage()}";
            }
        }

        if ($delivered === 0) {
            throw new RuntimeException('The app push was not delivered: '.implode('; ', $problems));
        }
    }

    /**
     * @return list<StaffDevice>
     */
    public static function devicesFor(int $userId): array
    {
        // Only for someone who is still active staff: a deactivated account gets nothing, even before its phone is signed out.
        return StaffDevice::query()->where('user_id', $userId)->whereNull('revoked_at')->whereNotNull('push_token')
            ->whereHas('user', fn ($user) => $user->where('is_active', true))->get()->all();
    }

    /**
     * @return list<int>
     */
    public static function userIds(): array
    {
        return StaffDevice::query()->whereNull('revoked_at')->whereNotNull('push_token')->distinct()->pluck('user_id')->map(fn ($id): int => (int) $id)->all();
    }
}
