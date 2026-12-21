<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Staff\Attendance\HikvisionEventReader;
use App\Services\Staff\Attendance\PunchRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * ATT-01: receives events pushed by the Hikvision clock terminal ("HTTP Listening"). The secret
 * token in the link is the terminal's only credential, so a wrong token, or the receiver being
 * switched off, gives the same 404. Everything else gets 200, so the terminal does not resend
 * events that are not punches. Pictures sent with an event are never read or stored (DEC-07).
 */
class HikvisionEventController extends Controller
{
    public function __invoke(Request $request, string $token, HikvisionEventReader $reader, PunchRecorder $recorder): JsonResponse
    {
        $expected = (string) config('services.hikvision.token');
        $serial = (string) config('services.hikvision.device_serial');

        if (! config('services.hikvision.enabled') || strlen($expected) < 32 || $serial === '' || ! hash_equals($expected, $token)) {
            abort(404);
        }

        $recorded = 0;

        foreach ($this->events($request) as $event) {
            $punch = $reader->read($event, $serial);

            if ($punch !== null && $recorder->recordFromDevice($punch)) {
                $recorded++;
            }
        }

        return response()->json(['recorded' => $recorded]);
    }

    /**
     * The terminal sends JSON, either as the request body or as a text part of a multipart form
     * (named "AccessControllerEvent" on firmware V4.39). File parts (pictures) are skipped.
     *
     * @return list<array<string, mixed>>
     */
    private function events(Request $request): array
    {
        $candidates = $request->isJson() ? [$request->json()->all()] : [];

        foreach ($request->post() as $value) {
            if (is_string($value)) {
                $decoded = json_decode($value, true);
                $candidates[] = is_array($decoded) ? $decoded : null;
            }
        }

        if ($candidates === [] && ! str_contains((string) $request->header('Content-Type'), 'multipart/')) {
            $decoded = json_decode($request->getContent(), true);
            $candidates[] = is_array($decoded) ? $decoded : null;
        }

        return array_values(array_filter($candidates, fn (?array $event): bool => is_array($event) && isset($event['eventType'])));
    }
}
