<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\StorePushSubscriptionRequest;
use App\Models\PushSubscription;
use App\Services\Notifications\PushAlerts;
use App\Services\Notifications\PushNotifier;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * NOTIF-02: switch alerts on or off for the device the request comes from. A device belongs to the person
 * who switched it on last; switching off only touches one's own devices.
 */
class PushSubscriptionController extends Controller
{
    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $endpoint = (string) $request->validated('endpoint');

        $subscription = PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => PushSubscription::hashEndpoint($endpoint)],
            [
                'user_id' => $request->user()->id,
                'endpoint' => $endpoint,
                'public_key' => (string) $request->validated('keys.p256dh'),
                'auth_token' => (string) $request->validated('keys.auth'),
                'device' => $request->validated('device'),
            ],
        );

        app(PushAlerts::class)->remember($request->user());

        activity('push')->performedOn($subscription)->causedBy($request->user())->withProperties(['device' => $subscription->device])->log('Alerts switched on for a device');

        return response()->json(['on' => true], $subscription->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Send a test alert to the devices of the signed-in person, to check alerts arrive.
     */
    public function test(Request $request, PushNotifier $push): JsonResponse
    {
        if (! $push->isLive()) {
            return response()->json(['message' => 'Alerts are not set up on this server yet.'], 422);
        }

        try {
            $push->send($request->user(), 'Test alert from Lodge@Nyala', 'Alerts reach this device. Tap to open the app.', url('/app'), ['tag' => 'test']);
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json(['message' => 'Sent. It should appear within a few seconds.']);
    }

    /**
     * What was last sent to this device, or went wrong, and what the alert check last did for this person.
     */
    public function status(Request $request): JsonResponse
    {
        $endpoint = $request->query('endpoint');
        $device = is_string($endpoint) && $endpoint !== ''
            ? PushSubscription::query()->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))->where('user_id', $request->user()->id)->first()
            : null;
        $when = fn (mixed $time): ?string => $time !== null ? CarbonImmutable::parse($time)->setTimezone('Africa/Johannesburg')->format('j M, H:i') : null;
        $note = PushAlerts::lastNote($request->user());

        return response()->json([
            'known' => $device !== null,
            'last_sent' => $device?->last_sent_at !== null ? $when($device->last_sent_at).' — '.$device->last_alert : null,
            'last_error' => $device?->last_error_at !== null && ($device->last_sent_at === null || $device->last_error_at->greaterThan($device->last_sent_at)) ? $when($device->last_error_at).' — '.$device->last_error : null,
            'last_check' => $note !== null ? $when($note['at']).' — '.$note['text'] : null,
        ]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $endpoint = $request->input('endpoint');

        if (! is_string($endpoint) || $endpoint === '') {
            throw ValidationException::withMessages(['endpoint' => 'Which device?']);
        }

        PushSubscription::query()
            ->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))
            ->where('user_id', $request->user()->id)
            ->delete();

        return response()->json(['on' => false]);
    }
}
